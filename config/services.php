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

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'verify_tls' => env('GEMINI_VERIFY_TLS', true),
        // Mengirim foto siswa ke Google, jadi mati sampai sengaja dinyalakan.
        'photo_input' => (bool) env('CLARVO_PHOTO_INPUT', false),
        'daily_limit' => (int) env('GEMINI_DAILY_MAX_CALLS', 3000),
        // Satu jaringan tidak bisa menghabiskan jatah semua orang; lewat batas ini pesan tampil dengan kata-kata bawaan Clarvo.
        'daily_limit_per_ip' => (int) env('GEMINI_DAILY_MAX_CALLS_PER_IP', 1000),
    ],

    'sympy' => [
        'url' => env('SYMPY_API_URL', 'http://127.0.0.1:8001'),
        'secret' => env('SYMPY_API_SECRET'),
    ],

];
