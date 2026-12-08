<?php

namespace App\Services;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\OnchainTransfer;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class OnchainGateway
{
    private const ERC20_TRANSFER_TOPIC = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    /**
     * Arbitrum blocks are ~0.25 s, so this covers roughly the last 7 hours.
     */
    private const EVM_SCAN_BLOCKS = 100000;

    /**
     * Check whether a pending payment has been received on-chain. A transfer
     * covers a payment when it was sent to the configured wallet address in
     * the payment's coin, within the payment window, for at least the payment
     * amount. Each transfer credits exactly one payment (the oldest pending
     * one it covers), tracked in onchain_transfers for idempotency.
     *
     * @return array{status: string, txid: string|null}
     */
    public function checkPayment(Payment $payment): array
    {
        $option = config('services.onchain.pay_currencies.'.($payment->provider_data['pay_currency'] ?? ''));

        if (! is_array($option) || ! filled($option['address'] ?? null)) {
            return ['status' => 'pending', 'txid' => null];
        }

        $claimed = OnchainTransfer::query()
            ->where('payment_id', $payment->id)
            ->value('txid');

        if (is_string($claimed)) {
            // A transfer covering this payment was already claimed (possibly by
            // another payment's check) — report paid so the caller marks it.
            return ['status' => 'paid', 'txid' => $claimed];
        }

        $windowStart = $payment->created_at->subMinutes(config('services.onchain.grace_minutes', 5))->timestamp;

        try {
            $fetched = $this->fetchTransfers($option, $windowStart);
        } catch (Throwable $e) {
            Log::warning('Onchain payment check failed', [
                'payment' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            return ['status' => 'pending', 'txid' => null];
        }

        foreach ($fetched['transfers'] as $transfer) {
            if ((float) $transfer['amount'] < (float) $payment->amount) {
                continue;
            }

            $claim = $this->claimTransfer($payment, $transfer, $option);

            if ($claim !== null) {
                return $claim;
            }
        }

        // Only advance the scan cursor after every examined signature has been
        // claimed (or found unclaimable) — a failure above leaves it untouched,
        // so the next poll re-examines the same signatures.
        if (is_string($fetched['cursor'])) {
            Cache::put('onchain:solana:cursor:'.(string) $option['address'], $fetched['cursor'], now()->addDays(2));
        }

        if ($option['network'] === 'solana') {
            return $this->checkSolanaBalance($payment, $option);
        }

        return ['status' => 'pending', 'txid' => null];
    }

    /**
     * Fallback detection for Solana: signature indexes on public RPCs are
     * known to lag or omit transactions, so watch the wallet's token balance
     * directly. The balance delta since checkout (minus amounts already
     * credited to other payments) covering the payment confirms it even when
     * the signature list never showed the transfer.
     *
     * @param  array<string, mixed>  $option
     * @return array{status: string, txid: string|null}
     */
    private function checkSolanaBalance(Payment $payment, array $option): array
    {
        try {
            $balance = $this->solanaBalance((string) $option['address'], (string) $option['token']);
        } catch (Throwable) {
            return ['status' => 'pending', 'txid' => null];
        }

        $start = $payment->provider_data['balance_start'] ?? null;

        if (! is_string($start)) {
            // Existing pending payments have no snapshot — take the current
            // balance as the baseline so later deposits are detected.
            $payment->update(['provider_data' => array_merge($payment->provider_data ?? [], [
                'balance_start' => $balance,
            ])]);

            return ['status' => 'pending', 'txid' => null];
        }

        // Compare in integer token units — float subtraction at the exact
        // price boundary yields 0.9999999999999999 and silently under-matches.
        $toUnits = fn (string|float|int $value): int => (int) round((float) $value * (10 ** $option['decimals']));

        $creditedUnits = $toUnits((float) OnchainTransfer::query()
            ->where('currency', $option['currency'])
            ->where('network', $option['network'])
            ->where('txid', 'like', 'balance:%')
            ->sum('amount'));

        $availableUnits = $toUnits($balance) - $toUnits($start) - $creditedUnits;

        if ($availableUnits < $toUnits((string) $payment->amount)) {
            return ['status' => 'pending', 'txid' => null];
        }

        try {
            OnchainTransfer::create([
                'payment_id' => $payment->id,
                'txid' => 'balance:'.$balance.':'.(OnchainTransfer::query()->where('txid', 'like', 'balance:'.$balance.':%')->count() + 1),
                'currency' => $option['currency'],
                'network' => $option['network'],
                'amount' => number_format((float) $payment->amount, $option['decimals'], '.', ''),
            ]);
        } catch (QueryException) {
            return ['status' => 'pending', 'txid' => null];
        }

        return ['status' => 'paid', 'txid' => 'balance:'.$balance];
    }

    /**
     * @return array{transfers: array<int, array{txid: string, amount: string, timestamp: int|null}>, cursor: string|null}
     */
    private function fetchTransfers(array $option, int $windowStart): array
    {
        return $option['network'] === 'solana'
            ? $this->fetchSolanaTransfers($option, $windowStart)
            : ['transfers' => $this->fetchEvmTransfers($option), 'cursor' => null];
    }

    /**
     * Fetch incoming transfers from the newest signatures, stopping at the
     * first signature older than the payment window (signatures are listed
     * newest-first) or the first already processed on a previous check (kept
     * as a cache cursor). This avoids re-fetching every historical
     * transaction on each poll — public RPCs rate-limit aggressively.
     *
     * @return array{transfers: array<int, array{txid: string, amount: string, timestamp: int|null}>, cursor: string|null}
     */
    private function fetchSolanaTransfers(array $option, int $windowStart): array
    {
        $address = (string) $option['address'];
        $cacheKey = 'onchain:solana:cursor:'.$address;

        $signatures = $this->rpc('solana', 'getSignaturesForAddress', [
            $address,
            ['limit' => 50],
        ]);

        $signatures = $signatures['result'] ?? [];
        $cursor = Cache::get($cacheKey);
        $transfers = [];

        foreach ($signatures as $signature) {
            if ($signature['signature'] === $cursor) {
                break;
            }

            if (($signature['blockTime'] ?? null) !== null && $signature['blockTime'] < $windowStart) {
                break;
            }

            try {
                $transaction = $this->rpc('solana', 'getTransaction', [
                    $signature['signature'],
                    ['encoding' => 'jsonParsed', 'maxSupportedTransactionVersion' => 0],
                ]);
            } catch (Throwable) {
                break; // retry on the next poll without advancing the cursor
            }

            $transfer = $this->parseSolanaTransfer($transaction['result'] ?? null, $option);

            if ($transfer !== null) {
                $transfer['txid'] = (string) $signature['signature'];
                $transfer['timestamp'] = $signature['blockTime'] ?? null;
                $transfers[] = $transfer;
            }

            $cursor = $signature['signature'];
        }

        return ['transfers' => $transfers, 'cursor' => is_string($cursor) ? $cursor : null];
    }

    /**
     * @param  array<string, mixed>|null  $transaction
     * @return array{amount: string}|null
     */
    private function parseSolanaTransfer(?array $transaction, array $option): ?array
    {
        if ($transaction === null || ($transaction['meta']['err'] ?? null) !== null) {
            return null;
        }

        $accounts = $transaction['transaction']['message']['accountKeys'] ?? [];
        $delta = 0.0;

        foreach ($transaction['meta']['postTokenBalances'] ?? [] as $balance) {
            if (($balance['mint'] ?? null) !== $option['token']) {
                continue;
            }

            $owner = $balance['owner']
                ?? $accounts[$balance['accountIndex']]['pubkey']
                ?? $accounts[$balance['accountIndex']]
                ?? null;

            if ($owner !== $option['address']) {
                continue;
            }

            $pre = 0.0;

            foreach ($transaction['meta']['preTokenBalances'] ?? [] as $preBalance) {
                if ($preBalance['accountIndex'] === $balance['accountIndex'] && ($preBalance['mint'] ?? null) === $option['token']) {
                    $pre = (float) ($preBalance['uiTokenAmount']['uiAmountString'] ?? 0);

                    break;
                }
            }

            $post = (float) ($balance['uiTokenAmount']['uiAmountString'] ?? 0);
            $delta += $post - $pre;
        }

        if ($delta <= 0) {
            return null;
        }

        return ['amount' => number_format($delta, $option['decimals'], '.', '')];
    }

    /**
     * @return array<int, array{txid: string, amount: string, timestamp: int|null}>
     */
    private function fetchEvmTransfers(array $option): array
    {
        $latest = $this->rpc('arbitrum', 'eth_blockNumber', []);

        $latestBlock = hexdec((string) ($latest['result'] ?? '0x0'));
        $fromBlock = '0x'.dechex(max(0, $latestBlock - self::EVM_SCAN_BLOCKS));

        $logs = $this->rpc('arbitrum', 'eth_getLogs', [[
            'address' => strtolower($option['token']),
            'fromBlock' => $fromBlock,
            'toBlock' => 'latest',
            'topics' => [self::ERC20_TRANSFER_TOPIC, null, $this->padAddress((string) $option['address'])],
        ]]);

        $transfers = [];

        foreach ($logs['result'] ?? [] as $log) {
            $amount = number_format(hexdec((string) ($log['data'] ?? '0x0')) / (10 ** $option['decimals']), $option['decimals'], '.', '');

            $transfers[] = [
                'txid' => (string) $log['transactionHash'],
                'amount' => $amount,
                'timestamp' => $this->blockTimestamp((string) ($log['blockNumber'] ?? '')),
            ];
        }

        return $transfers;
    }

    private function blockTimestamp(string $blockNumber): ?int
    {
        if ($blockNumber === '') {
            return null;
        }

        try {
            $block = $this->rpc('arbitrum', 'eth_getBlockByNumber', [$blockNumber, false]);

            return isset($block['result']['timestamp']) ? hexdec((string) $block['result']['timestamp']) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function padAddress(string $address): string
    {
        return '0x'.str_pad(substr(strtolower($address), 2), 64, '0', STR_PAD_LEFT);
    }

    /**
     * Claim an unclaimed transfer for the oldest pending payment it covers.
     * Returns the paid result when it was claimed for the checked payment.
     *
     * @param  array{txid: string, amount: string, timestamp: int|null}  $transfer
     * @param  array<string, mixed>  $option
     * @return array{status: string, txid: string}|null
     */
    private function claimTransfer(Payment $payment, array $transfer, array $option): ?array
    {
        $alreadyClaimed = OnchainTransfer::query()
            ->where('txid', $transfer['txid'])
            ->where('currency', $option['currency'])
            ->where('network', $option['network'])
            ->exists();

        if ($alreadyClaimed) {
            return null;
        }

        $oldestPending = Payment::query()
            ->where('provider', PaymentProvider::Onchain)
            ->where('status', PaymentStatus::Pending)
            ->where('provider_data->pay_currency', $payment->provider_data['pay_currency'])
            ->where('amount', '<=', (float) $transfer['amount'])
            ->oldest()
            ->first();

        if ($oldestPending === null) {
            return null;
        }

        try {
            OnchainTransfer::create([
                'payment_id' => $oldestPending->id,
                'txid' => $transfer['txid'],
                'currency' => $option['currency'],
                'network' => $option['network'],
                'amount' => $transfer['amount'],
            ]);
        } catch (QueryException) {
            // Another process claimed the transfer first.
            return null;
        }

        if (! $oldestPending->is($payment)) {
            return null;
        }

        return ['status' => 'paid', 'txid' => $transfer['txid']];
    }

    /**
     * @param  array<int, mixed>  $params
     * @return array<string, mixed>
     */
    private function rpc(string $network, string $method, array $params): array
    {
        $lastException = null;

        foreach (config('services.onchain.rpc.'.$network) as $endpoint) {
            if (str_contains($endpoint, 'devnet') || str_contains($endpoint, 'testnet')) {
                Log::warning('Onchain RPC endpoint points at a test network — real payments will not be detected', [
                    'network' => $network,
                    'endpoint' => $endpoint,
                ]);
            }

            try {
                $response = Http::timeout(10)
                    ->retry(2, 250, function (Throwable $exception) {
                        return $exception instanceof ConnectionException
                            || ($exception instanceof RequestException
                                && ($exception->response->status() === 429 || $exception->response->serverError()));
                    })
                    ->asJson()
                    ->post($endpoint, [
                        'jsonrpc' => '2.0',
                        'id' => 1,
                        'method' => $method,
                        'params' => $params,
                    ])
                    ->throw();

                return $response->json();
            } catch (Throwable $e) {
                $lastException = $e;
            }
        }

        throw $lastException ?? new RuntimeException('No RPC endpoint configured for '.$network);
    }

    /**
     * Snapshot the wallet's Solana token balance (null on failure or for
     * non-Solana networks). Stored on the payment at checkout as the baseline
     * for balance-based detection.
     */
    public function snapshotSolanaBalance(string $address, string $mint): ?string
    {
        try {
            return $this->solanaBalance($address, $mint);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Find the wallet's token account (ATA) for the given mint.
     */
    private function solanaTokenAccount(string $address, string $mint): ?string
    {
        $accounts = $this->rpc('solana', 'getTokenAccountsByOwner', [
            $address,
            ['mint' => $mint],
            ['encoding' => 'jsonParsed'],
        ]);

        return $accounts['result']['value'][0]['pubkey'] ?? null;
    }

    /**
     * Fetch the wallet's token balance as a decimal string, or null when the
     * account does not exist yet.
     */
    private function solanaBalance(string $address, string $mint): ?string
    {
        $tokenAccount = $this->solanaTokenAccount($address, $mint);

        if ($tokenAccount === null) {
            return '0';
        }

        $balance = $this->rpc('solana', 'getTokenAccountBalance', [$tokenAccount]);

        return (string) ($balance['result']['value']['uiAmountString'] ?? '0');
    }
}
