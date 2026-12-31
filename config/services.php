<?php

declare(strict_types=1);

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

    /*
    |--------------------------------------------------------------------------
    | AI providers
    |--------------------------------------------------------------------------
    |
    | API keys are entered in the settings page and stored encrypted in
    | app_settings (see App\Settings\InstanceSettings), like the address of an
    | own server. An OpenAI key may also come from OPENAI_API_KEY – used while
    | none is stored in the settings.
    | Timeouts are in seconds.
    |
    */

    // The AI-Assistant and dictation (App\Services\Ai\AiClient) – the same for every service.
    'ai' => [
        'timeout' => 30,
        'chat_timeout' => 300,
        'transcribe_timeout' => 180,
    ],

    'openai' => [
        'url' => 'https://api.openai.com/v1',
        'key' => env('OPENAI_API_KEY'),
    ],

    // Keywords picked out of a note while it is written (App\Services\Notes\Keywords) – always by OpenAI.
    'keywords' => [
        'enabled' => (bool) env('NOTES_AUTO_KEYWORDS', true),
        'model' => env('NOTES_KEYWORDS_MODEL', 'gpt-5-mini'),
        // Shorter notes have nothing worth picking out yet.
        'min_length' => 80,
        // At most this much of a note's text is sent.
        'text_length' => 6000,
        'max' => 8,
        // Requests per account and minute – every one costs money.
        'per_minute' => 10,
    ],

    'mistral' => [
        'url' => 'https://api.mistral.ai/v1',
        'ocr_model' => 'mistral-ocr-latest',
        'upload_timeout' => 300,
        'ocr_timeout' => 240,
        'timeout' => 30,
    ],

];
