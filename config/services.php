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

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),

        /*
         * Payment methods offered on the Snap page: QRIS plus bank virtual
         * accounts (echannel = Mandiri Bill). Comma-separated Snap payment
         * type codes; each must also be active in the Midtrans dashboard.
         */
        'enabled_payments' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'MIDTRANS_ENABLED_PAYMENTS',
            'other_qris,bca_va,bni_va,bri_va,permata_va,cimb_va,echannel',
        ))))),

        /* How long a payment link / VA number / QR stays payable. */
        'expiry_hours' => (int) env('MIDTRANS_EXPIRY_HOURS', 24),
    ],

    'payment_gateway' => [
        'driver' => env('PAYMENT_GATEWAY_DRIVER', 'midtrans'),
    ],

    /*
     * GenieACS NBI (northbound REST API), used by the admin-only test page
     * under Developer > GenieACS. Basic auth is only sent when a username is set.
     */
    'genieacs' => [
        'url' => env('GENIEACS_URL', 'http://localhost:7557'),
        'username' => env('GENIEACS_USERNAME'),
        'password' => env('GENIEACS_PASSWORD'),
        'timeout' => (int) env('GENIEACS_TIMEOUT', 30),
    ],

];
