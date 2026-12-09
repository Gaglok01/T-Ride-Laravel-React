<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'twilio' => [
        // T-RIDE V2-PM4B VOICE AUTH
        'auth_token' => env('TWILIO_AUTH_TOKEN'),

        'sid'   => env('TWILIO_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from'  => env('TWILIO_PHONE_NUMBER'),
    ],

    'backgroundchecks' => [
        'api_token' => env('BACKGROUNDCHECKS_API_TOKEN', ''),
        'sandbox'   => env('BACKGROUNDCHECKS_SANDBOX', true),
    ],


    'firebase' => [
        'server_key' => env('FCM_SERVER_KEY'),
    ],


    'stripe' => [
        /*
         * Ride/customer payments remain on the existing Stripe
         * configuration until their own production cutover.
         */
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),

        /*
         * Stripe Connect can be promoted independently.
         *
         * Existing stripe_* model fields contain TEST Connect state.
         * stripe_live_* fields contain LIVE Connect state.
         */
        'connect_mode' => env('STRIPE_CONNECT_MODE', 'test'),

        'connect_test_secret' => env(
            'STRIPE_CONNECT_TEST_SECRET',
            env('STRIPE_SECRET')
        ),

        'connect_live_publishable_key' => env('STRIPE_CONNECT_LIVE_PUBLISHABLE_KEY'),

        'connect_live_secret' => env(
            'STRIPE_CONNECT_LIVE_SECRET'
        ),
    ],


    /*
    |--------------------------------------------------------------------------
    | Google Maps Platform
    |--------------------------------------------------------------------------
    |
    | TEMPORARY: reuse existing browser Maps key for PO enrichment.
    | Replace later with GOOGLE_MAPS_SERVER_API_KEY.
    |
    */
    'google_maps' => [
        'server_api_key' =>
            env('GOOGLE_MAPS_SERVER_API_KEY')
            ?: env('VITE_GOOGLE_MAPS_API_KEY'),
    ],


    /*
    |--------------------------------------------------------------------------
    | T-Ride Partner Operations Workbook
    |--------------------------------------------------------------------------
    |
    | Existing partner-facing XLSX stored in Google Drive.
    | The Drive file ID must remain unchanged so existing partner links remain
    | valid when the workbook contents are replaced.
    |
    */

    'partner_workbook' => [
        'drive_file_id' => env('PARTNER_WORKBOOK_DRIVE_FILE_ID'),
        'credentials' => env('GOOGLE_APPLICATION_CREDENTIALS'),
    ],

];
