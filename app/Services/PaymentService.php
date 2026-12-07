<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\AccessGrant;
use App\Models\Payment;
use App\Notifications\PaymentReceivedNotification;

class PaymentService
{
    public function __construct(private AccessGrantService $grants)
    {
        //
    }

    /**
     * Mark a payment as paid and grant the paid period. Idempotent: repeated
     * calls for an already-paid payment return the existing grant without
     * sending duplicate emails.
     */
    public function markPaid(Payment $payment): AccessGrant
    {
        $wasAlreadyPaid = $payment->status === PaymentStatus::Paid;

        if (! $wasAlreadyPaid) {
            $payment->update(['status' => PaymentStatus::Paid]);
        }

        $payment->loadMissing('grant', 'user');
        $grant = $payment->grant ?? $this->grants->grant($payment);

        if (! $wasAlreadyPaid) {
            $payment->user->notify(new PaymentReceivedNotification($grant));
        }

        return $grant;
    }

    /**
     * Mark a pending payment as failed or expired.
     */
    public function markUnpaid(Payment $payment, PaymentStatus $status): void
    {
        if ($payment->status === PaymentStatus::Pending) {
            $payment->update(['status' => $status]);
        }
    }
}
