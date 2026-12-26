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

    'ai_system' => [
        'enabled' => (bool) env('AI_CONNECTOR_ENABLED', true),
        'url' => env('AI_SYSTEM_URL') ?: env('AI_SERVICE_URL', 'http://127.0.0.1:8100'),
        'service_url' => env('AI_SERVICE_URL') ?: env('AI_SYSTEM_URL', 'http://127.0.0.1:8100'),
        'sso_secret' => env('AI_SYSTEM_SSO_SECRET', env('APP_ENV', 'production') === 'production' ? '' : env('AI_INTERNAL_SECRET', '')),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 180),
    ],

    'ai' => [
        'url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8100'),
        'secret' => env('AI_INTERNAL_SECRET', env('APP_ENV', 'production') === 'production' ? '' : env('AI_SYSTEM_SSO_SECRET', '')),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 180),
        'require_hmac' => filter_var(env('AI_REQUIRE_HMAC', true), FILTER_VALIDATE_BOOLEAN),
        'hmac_ttl' => (int) env('AI_HMAC_TTL', 120),
        'allowed_ips' => array_values(array_filter(array_map(
            static fn (string $ip): string => trim($ip),
            explode(',', (string) env('AI_INTERNAL_ALLOWED_IPS', ''))
        ))),
    ],

    'backup' => [
        'daily_at' => (string) env('BACKUP_DAILY_AT', '00:00'),
        'keep_count' => max(1, (int) env('BACKUP_KEEP_COUNT', 30)),
        'ai_root_path' => env('UAS_AI_ROOT_PATH'),
        'pg_dump_binary' => env('PG_DUMP_BINARY'),
        'psql_binary' => env('PSQL_BINARY'),
    ],

];
