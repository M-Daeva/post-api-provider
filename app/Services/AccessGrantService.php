<?php

namespace App\Services;

use App\Models\AccessGrant;
use App\Models\Payment;

class AccessGrantService
{
    /**
     * Grant the paid period for a completed payment. When the user already
     * has an active period, the new period is appended to its expiry.
     */
    public function grant(Payment $payment): AccessGrant
    {
        $payment->loadMissing('user');

        $user = $payment->user;
        $startsAt = $user->activeGrant()?->expires_at ?? now();

        return AccessGrant::create([
            'user_id' => $user->id,
            'payment_id' => $payment->id,
            'plan' => $payment->plan,
            'starts_at' => $startsAt,
            'expires_at' => $startsAt->copy()->addDays($payment->plan->durationDays()),
        ]);
    }
}
