<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('AI_CHAT_ENABLED', false),

    'daily_limit' => (int) env('AI_CHAT_DAILY_LIMIT', 50),
    'history_message_limit' => (int) env('AI_CHAT_HISTORY_MESSAGE_LIMIT', 20),
    'auto_title_enabled' => (bool) env('AI_CHAT_AUTO_TITLE_ENABLED', true),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/interactions'),
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
        'timeout_seconds' => (int) env('GEMINI_TIMEOUT_SECONDS', 30),
        'connect_timeout_seconds' => (int) env('GEMINI_CONNECT_TIMEOUT_SECONDS', 5),
        'max_retries' => (int) env('GEMINI_MAX_RETRIES', 2),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 2048),
        'title_max_output_tokens' => (int) env('GEMINI_TITLE_MAX_OUTPUT_TOKENS', 512),
    ],
];
