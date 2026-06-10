<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */
    'mailgun'   => ['domain' => env('MAILGUN_DOMAIN'), 'secret' => env('MAILGUN_SECRET'), 'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net')],
    'postmark'  => ['token' => env('POSTMARK_TOKEN')],
    'ses'       => ['key' => env('AWS_ACCESS_KEY_ID'), 'secret' => env('AWS_SECRET_ACCESS_KEY'), 'region' => env('AWS_DEFAULT_REGION', 'us-east-1')],

    /*
    |--------------------------------------------------------------------------
    | Google Maps
    |--------------------------------------------------------------------------
    */
    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY', ''),
    ],

    'openroute' => [
        'key' => env('OPENROUTE_API_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Twilio (SMS)
    |--------------------------------------------------------------------------
    | Set SMS_PROVIDER=twilio in .env to activate. All three variables required.
    */
    'twilio' => [
        'sid'   => env('TWILIO_SID', ''),
        'token' => env('TWILIO_TOKEN', ''),
        'from'  => env('TWILIO_FROM', ''),
    ],
];
