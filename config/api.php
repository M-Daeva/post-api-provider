<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public API Configuration
    |--------------------------------------------------------------------------
    |
    | Rate limits are applied per API key, not per IP address.
    |
    */

    'rate_limits' => [
        'free' => env('API_RATE_LIMIT_FREE', 5),
        'paid' => env('API_RATE_LIMIT_PAID', 20),
    ],

];
