<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'whatsapp' => [
        // Green API gateway (https://green-api.com). Delivery is enabled only
        // when both credentials are configured; users also need a WhatsApp
        // phone number on their profile for their notifications to route there.
        'enabled' => (bool) (env('WHATSAPP_ID_INSTANCE') && env('WHATSAPP_API_TOKEN')),
        'api_url' => env('WHATSAPP_API_URL', 'https://api.green-api.com'),
        'id_instance' => env('WHATSAPP_ID_INSTANCE'),
        'api_token' => env('WHATSAPP_API_TOKEN'),
    ],

    'onchain' => [
        // Self-custody crypto acceptance: payments are detected directly on the
        // blockchain (no processor, no KYC). Funds land in the store's own wallet.
        'pay_currencies' => [
            'usdcsol' => [
                'label' => 'USDC (Solana)',
                'currency' => 'USDC',
                'network' => 'solana',
                'decimals' => 6,
                'token' => 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v',
                'address' => env('ONCHAIN_USDC_SOL_ADDRESS'),
            ],
            'usdtsol' => [
                'label' => 'USDT (Solana)',
                'currency' => 'USDT',
                'network' => 'solana',
                'decimals' => 6,
                'token' => 'Es9vMFrzaCERmJfrF4H2FYD4KCoNkY11McCe8BenwNYB',
                'address' => env('ONCHAIN_USDT_SOL_ADDRESS'),
            ],
            'usdcarb' => [
                'label' => 'USDC (Arbitrum)',
                'currency' => 'USDC',
                'network' => 'arbitrum',
                'decimals' => 6,
                'token' => '0xaf88d065e77c8cC2239327C5EDb3A432268e5831',
                'address' => env('ONCHAIN_USDC_ARB_ADDRESS'),
            ],
            'usdtarb' => [
                'label' => 'USDT (Arbitrum)',
                'currency' => 'USDT',
                'network' => 'arbitrum',
                'decimals' => 6,
                'token' => '0xFd086bC7CD5C481DCC9C85ebE478A1C0b69FCbb9',
                'address' => env('ONCHAIN_USDT_ARB_ADDRESS'),
            ],
        ],
        'rpc' => [
            // Comma-separated endpoint lists; each request falls back to the
            // next endpoint on failure. The public defaults rate-limit hard and
            // api.mainnet-beta's signature index has been observed with gaps —
            // a free-tier Helius/QuickNode endpoint (email signup, no KYC) is
            // strongly recommended for production.
            'solana' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('ONCHAIN_SOLANA_RPC', 'https://api.mainnet-beta.solana.com')),
            ))),
            'arbitrum' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('ONCHAIN_ARBITRUM_RPC', 'https://arb1.arbitrum.io/rpc')),
            ))),
        ],
        'expires_after_minutes' => (int) env('ONCHAIN_EXPIRES_AFTER_MINUTES', 1440),
        'grace_minutes' => (int) env('ONCHAIN_GRACE_MINUTES', 5),
    ],

];
