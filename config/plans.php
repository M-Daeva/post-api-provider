<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Subscription Plans
    |--------------------------------------------------------------------------
    |
    | One-time payments granting a paid period. Demo prices that clear
    | Stripe's per-currency minimum charges after card-currency conversion
    | (EUR min €0.50 ≈ $0.54, CHF min 0.50 ≈ $0.60 — so $0.50 USD fails
    | for non-USD cards); real production pricing is still undecided.
    |
    */

    'monthly' => [
        'price' => env('PLAN_MONTHLY_PRICE', 1),
        'duration_days' => 30,
    ],

    'yearly' => [
        'price' => env('PLAN_YEARLY_PRICE', 5),
        'duration_days' => 365,
    ],

];
