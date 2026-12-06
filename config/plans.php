<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Subscription Plans
    |--------------------------------------------------------------------------
    |
    | One-time payments granting a paid period. Prices are demo amounts and
    | work in Stripe test mode; production would need realistic values
    | (Stripe's live-mode minimum is $0.50 per charge).
    |
    */

    'monthly' => [
        'price' => env('PLAN_MONTHLY_PRICE', 0.01),
        'duration_days' => 30,
    ],

    'yearly' => [
        'price' => env('PLAN_YEARLY_PRICE', 0.10),
        'duration_days' => 365,
    ],

];
