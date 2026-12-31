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

    'invoice_ocr' => ['endpoint' => env('INVOICE_OCR_ENDPOINT'), 'secret_arn' => env('INVOICE_OCR_SECRET_ARN')],
    'ledger_ocr' => ['endpoint' => env('LEDGER_OCR_ENDPOINT'), 'secret_arn' => env('LEDGER_OCR_SECRET_ARN')],
    'ewaybill_ocr' => ['endpoint' => env('EWAYBILL_OCR_ENDPOINT'), 'secret_arn' => env('EWAYBILL_OCR_SECRET_ARN')],
    'gstn' => ['endpoint' => env('GSTN_API_ENDPOINT'), 'secret_arn' => env('GSTN_API_SECRET_ARN')],
    'vahan' => ['endpoint' => env('VAHAN_API_ENDPOINT'), 'secret_arn' => env('VAHAN_API_SECRET_ARN')],
    'ewaybill_api' => ['endpoint' => env('EWAYBILL_API_ENDPOINT'), 'secret_arn' => env('EWAYBILL_API_SECRET_ARN')],
];
