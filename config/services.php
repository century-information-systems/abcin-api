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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'base_url' => env('PAYSTACK_PAYMENT_URL', 'https://api.paystack.co'),
    ],

    /*
     * TruztCube — NIMC NIN lookup behind PlayerService::verify().
     *
     * `enabled` is off by default on purpose. Lookups are billed per call
     * (the response carries a `charged` figure), and a `sk_test_` key returns
     * a fixed mock identity ("JOHN JAMES DOE") for every NIN, which would
     * fail the name check for every real player. Turn it on only with a live
     * key; see TruztCubeClient.
     */
    'truztcube' => [
        'enabled' => (bool) env('TRUZTCUBE_ENABLED', false),
        // NIMC_* are accepted as aliases because that is how the credentials
        // are issued and how they are already set in some environments.
        // Without the fallback a deployment holding only NIMC_API_KEY would
        // read as "not configured" and silently skip the check entirely.
        // The credentials are issued with the full endpoint URL, but the
        // client appends `nin/raw/lookup` itself — pasted verbatim that
        // would request .../nin/raw/lookup/nin/raw/lookup. Trim the endpoint
        // back off so either the base or the full URL works here.
        'base_url' => rtrim((string) preg_replace(
            '#/nin/raw/lookup/?$#',
            '',
            (string) (env('TRUZTCUBE_BASE_URL') ?: env('NIMC_BASE_URL') ?: 'https://api.truztcube.com/v1'),
        ), '/'),
        'api_key' => env('TRUZTCUBE_API_KEY') ?: env('NIMC_API_KEY'),
        'enterprise_id' => env('TRUZTCUBE_ENTERPRISE_ID') ?: env('ENTERPRISE_ID'),
    ],

];
