<?php

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\OnchainTransfer;
use App\Models\Payment;
use App\Models\User;
use App\Services\OnchainGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

const USDC_SOL_MINT = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';

function onchainConfig(): void
{
    config([
        'services.onchain.pay_currencies.usdcsol.address' => 'SOLADDR123',
        'services.onchain.pay_currencies.usdcsol.token' => USDC_SOL_MINT,
        'services.onchain.rpc.solana' => ['https://solana.rpc.test'],
        'services.onchain.rpc.arbitrum' => ['https://arbitrum.rpc.test'],
    ]);
}

function onchainPayment(string $amount = '1.00', ?string $createdAt = null): Payment
{
    return Payment::factory()->crypto()->create([
        'user_id' => User::factory(),
        'amount' => $amount,
        'status' => 'pending',
        'provider_data' => [
            'pay_currency' => 'usdcsol',
            'currency' => 'USDC',
            'network' => 'solana',
            'address' => 'SOLADDR123',
        ],
        'created_at' => $createdAt ?? now(),
    ]);
}

test('an incoming solana transfer of at least the amount marks the payment paid', function () {
    $this->freezeTime();
    onchainConfig();

    $payment = onchainPayment();

    Http::fake(fn (Request $request) => match ($request->data()['method']) {
        'getSignaturesForAddress' => Http::response(['result' => [[
            'signature' => 'sig1',
            'blockTime' => now()->timestamp,
        ]]]),
        'getTransaction' => Http::response(['result' => [
            'blockTime' => now()->timestamp,
            'meta' => [
                'err' => null,
                'preTokenBalances' => [],
                'postTokenBalances' => [[
                    'accountIndex' => 1,
                    'mint' => USDC_SOL_MINT,
                    'owner' => 'SOLADDR123',
                    'uiTokenAmount' => ['uiAmountString' => '1.0', 'decimals' => 6],
                ]],
            ],
            'transaction' => ['message' => ['accountKeys' => [
                ['pubkey' => 'PAYER123'],
                ['pubkey' => 'SOLADDR123'],
            ]]],
        ]]),
        default => Http::response([], 500),
    });

    $result = app(OnchainGateway::class)->checkPayment($payment);

    expect($result['status'])->toBe('paid');
    expect($result['txid'])->toBe('sig1');
    expect(OnchainTransfer::where('txid', 'sig1')->exists())->toBeTrue();
});

test('a transfer below the payment amount does not mark the payment paid', function () {
    $this->freezeTime();
    onchainConfig();

    $payment = onchainPayment('5.00');

    Http::fake(fn (Request $request) => match ($request->data()['method']) {
        'getSignaturesForAddress' => Http::response(['result' => [[
            'signature' => 'sig1',
            'blockTime' => now()->timestamp,
        ]]]),
        'getTransaction' => Http::response(['result' => [
            'blockTime' => now()->timestamp,
            'meta' => [
                'err' => null,
                'preTokenBalances' => [],
                'postTokenBalances' => [[
                    'accountIndex' => 1,
                    'mint' => USDC_SOL_MINT,
                    'owner' => 'SOLADDR123',
                    'uiTokenAmount' => ['uiAmountString' => '1.0', 'decimals' => 6],
                ]],
            ],
            'transaction' => ['message' => ['accountKeys' => [
                ['pubkey' => 'PAYER123'],
                ['pubkey' => 'SOLADDR123'],
            ]]],
        ]]),
        default => Http::response([], 500),
    });

    $result = app(OnchainGateway::class)->checkPayment($payment);

    expect($result['status'])->toBe('pending');
    expect(OnchainTransfer::count())->toBe(0);
});

test('a transfer is credited to the oldest pending payment it covers, only once', function () {
    $this->freezeTime();
    onchainConfig();

    $oldest = onchainPayment();
    $newest = onchainPayment();

    Http::fake(fn (Request $request) => match ($request->data()['method']) {
        'getSignaturesForAddress' => Http::response(['result' => [[
            'signature' => 'sig1',
            'blockTime' => now()->timestamp,
        ]]]),
        'getTransaction' => Http::response(['result' => [
            'blockTime' => now()->timestamp,
            'meta' => [
                'err' => null,
                'preTokenBalances' => [],
                'postTokenBalances' => [[
                    'accountIndex' => 1,
                    'mint' => USDC_SOL_MINT,
                    'owner' => 'SOLADDR123',
                    'uiTokenAmount' => ['uiAmountString' => '1.0', 'decimals' => 6],
                ]],
            ],
            'transaction' => ['message' => ['accountKeys' => [
                ['pubkey' => 'PAYER123'],
                ['pubkey' => 'SOLADDR123'],
            ]]],
        ]]),
        default => Http::response([], 500),
    });

    $gateway = app(OnchainGateway::class);

    expect($gateway->checkPayment($newest)['status'])->toBe('pending'); // the older payment wins the claim
    expect($newest->fresh()->status)->toBe(PaymentStatus::Pending);
    expect(OnchainTransfer::count())->toBe(1);
    expect(OnchainTransfer::first()->payment_id)->toBe($oldest->id);
    expect($gateway->checkPayment($oldest)['status'])->toBe('paid'); // its claimed transfer is now visible to it
});

test('an incoming arbitrum transfer of at least the amount marks the payment paid', function () {
    $this->freezeTime();
    onchainConfig();
    config(['services.onchain.pay_currencies.usdcarb.address' => '0xStoreWallet11111111111111111111111111111111']);

    $payment = Payment::factory()->crypto()->create([
        'user_id' => User::factory(),
        'amount' => '1.00',
        'status' => 'pending',
        'provider_data' => [
            'pay_currency' => 'usdcarb',
            'currency' => 'USDC',
            'network' => 'arbitrum',
            'address' => '0xStoreWallet11111111111111111111111111111111',
        ],
        'created_at' => now(),
    ]);

    Http::fake(fn (Request $request) => match ($request->data()['method']) {
        'eth_blockNumber' => Http::response(['result' => '0x10']),
        'eth_getLogs' => Http::response(['result' => [[
            'transactionHash' => '0xtx1',
            'blockNumber' => '0x5',
            'data' => '0x00000000000000000000000000000000000000000000000000000000000f4240',
        ]]]),
        'eth_getBlockByNumber' => Http::response(['result' => ['timestamp' => '0x'.dechex(now()->timestamp)]]),
        default => Http::response([], 500),
    });

    $result = app(OnchainGateway::class)->checkPayment($payment);

    expect($result['status'])->toBe('paid');
    expect(OnchainTransfer::where('txid', '0xtx1')->exists())->toBeTrue();
});

test('an rpc failure leaves the payment pending', function () {
    $this->freezeTime();
    onchainConfig();

    $payment = onchainPayment();

    Http::fake(fn () => Http::response('gateway down', 500));

    expect(app(OnchainGateway::class)->checkPayment($payment)['status'])->toBe('pending');
});

test('a balance increase covers the payment when the signature index missed the transfer', function () {
    $this->freezeTime();
    onchainConfig();

    $payment = onchainPayment();
    $payment->update(['provider_data' => array_merge($payment->provider_data, [
        'balance_start' => '0.613438',
    ])]);

    Http::fake(fn (Request $request) => match ($request->data()['method']) {
        'getSignaturesForAddress' => Http::response(['result' => []]), // index gap — the transfer is missing
        'getTokenAccountsByOwner' => Http::response(['result' => ['value' => [['pubkey' => 'ATA123']]]]),
        'getTokenAccountBalance' => Http::response(['result' => ['value' => ['uiAmountString' => '1.613438']]]),
        default => Http::response([], 500),
    });

    $result = app(OnchainGateway::class)->checkPayment($payment);

    expect($result['status'])->toBe('paid');
    expect(OnchainTransfer::where('txid', 'like', 'balance:%')->count())->toBe(1);
});

test('a single deposit only credits as many payments as it covers', function () {
    $this->freezeTime();
    onchainConfig();

    $first = onchainPayment();
    $first->update(['provider_data' => array_merge($first->provider_data, ['balance_start' => '0.613438'])]);
    $second = onchainPayment();
    $second->update(['provider_data' => array_merge($second->provider_data, ['balance_start' => '0.613438'])]);

    Http::fake(fn (Request $request) => match ($request->data()['method']) {
        'getSignaturesForAddress' => Http::response(['result' => []]),
        'getTokenAccountsByOwner' => Http::response(['result' => ['value' => [['pubkey' => 'ATA123']]]]),
        'getTokenAccountBalance' => Http::response(['result' => ['value' => ['uiAmountString' => '1.613438']]]),
        default => Http::response([], 500),
    });

    $gateway = app(OnchainGateway::class);

    expect($gateway->checkPayment($first)['status'])->toBe('paid');
    expect($gateway->checkPayment($second)['status'])->toBe('pending');
    expect(OnchainTransfer::where('txid', 'like', 'balance:%')->count())->toBe(1);
});

test('a pending payment without a balance snapshot adopts the current balance as its baseline', function () {
    $this->freezeTime();
    onchainConfig();

    $payment = onchainPayment();

    Http::fake(fn (Request $request) => match ($request->data()['method']) {
        'getSignaturesForAddress' => Http::response(['result' => []]),
        'getTokenAccountsByOwner' => Http::response(['result' => ['value' => [['pubkey' => 'ATA123']]]]),
        'getTokenAccountBalance' => Http::response(['result' => ['value' => ['uiAmountString' => '1.613438']]]),
        default => Http::response([], 500),
    });

    $result = app(OnchainGateway::class)->checkPayment($payment);

    expect($result['status'])->toBe('pending');
    expect($payment->fresh()->provider_data['balance_start'])->toBe('1.613438');
});

test('the sweep command confirms paid payments and expires stale ones', function () {
    Notification::fake();
    $this->freezeTime();
    onchainConfig();

    $user = User::factory()->create();
    $paid = Payment::factory()->crypto()->create([
        'user_id' => $user->id,
        'amount' => '1.00',
        'status' => 'pending',
        'provider_data' => [
            'pay_currency' => 'usdcsol',
            'currency' => 'USDC',
            'network' => 'solana',
            'address' => 'SOLADDR123',
        ],
    ]);
    $stale = Payment::factory()->crypto()->create([
        'user_id' => $user->id,
        'amount' => '1.00',
        'status' => 'pending',
        'provider_data' => [
            'pay_currency' => 'usdcsol',
            'currency' => 'USDC',
            'network' => 'solana',
            'address' => 'SOLADDR123',
        ],
        'created_at' => now()->subHours(25),
    ]);

    $this->mock(OnchainGateway::class, function ($mock) {
        $mock->shouldReceive('checkPayment')
            ->once()
            ->andReturn(['status' => 'paid', 'txid' => 'sig1']);
    });

    $this->artisan('payments:check-onchain')->assertSuccessful();

    expect($paid->fresh()->status)->toBe(PaymentStatus::Paid);
    expect($user->fresh()->hasActivePaidPeriod())->toBeTrue();
    expect($stale->fresh()->status)->toBe(PaymentStatus::Expired);
    expect(Payment::where('provider', PaymentProvider::Onchain)->where('status', PaymentStatus::Pending)->count())->toBe(0);
});
