<?php

namespace App\Console\Commands;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\OnchainGateway;
use App\Services\PaymentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:check-onchain')]
#[Description('Confirm received on-chain crypto payments and expire stale ones')]
class CheckOnchainPayments extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(OnchainGateway $gateway, PaymentService $payments): int
    {
        $pending = Payment::query()
            ->where('provider', PaymentProvider::Onchain)
            ->where('status', PaymentStatus::Pending)
            ->oldest()
            ->get();

        foreach ($pending as $payment) {
            if ($payment->created_at->lt(now()->subMinutes(config('services.onchain.expires_after_minutes', 1440)))) {
                $payments->markUnpaid($payment, PaymentStatus::Expired);

                continue;
            }

            $result = $gateway->checkPayment($payment);

            if ($result['status'] === 'paid') {
                $payments->markPaid($payment);
            }
        }

        return self::SUCCESS;
    }
}
