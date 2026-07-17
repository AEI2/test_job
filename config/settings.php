<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$root = dirname(__DIR__);

if (is_readable($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

$env = static fn (string $key, ?string $default = null): ?string => $_ENV[$key] ?? $_SERVER[$key] ?? $default;

return [
    'app' => [
        'env' => $env('APP_ENV', 'production'),
        'url' => rtrim((string) $env('APP_URL', ''), '/'),
        'debug' => filter_var($env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
    ],
    'cors' => [
        'origins' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $env('CORS_ORIGINS', '*'))
        ))),
    ],
    'db' => [
        'host' => $env('DB_HOST', 'localhost'),
        'name' => $env('DB_NAME', 'andyizvs_job'),
        'user' => $env('DB_USER', ''),
        'password' => $env('DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
    ],
    'mail' => [
        'host' => $env('SMTP_HOST', ''),
        'port' => (int) $env('SMTP_PORT', '587'),
        'username' => $env('SMTP_USER', ''),
        'password' => $env('SMTP_PASSWORD', ''),
        'encryption' => $env('SMTP_ENCRYPTION', 'tls'),
        'from_email' => $env('MAIL_FROM', $env('SMTP_USER', 'noreply@example.com')),
        'from_name' => $env('MAIL_FROM_NAME', 'Dev Landing'),
        'to' => $env('MAIL_TO', ''),
    ],
    'ai' => [
        // local (free, default) | openai (cheap gpt-4o-mini) | cursor (Cloud Agents, expensive)
        'provider' => strtolower((string) $env('AI_PROVIDER', 'local')),
        'timeout' => (int) $env('AI_TIMEOUT', '12'),
        'cursor_api_key' => $env('CURSOR_API_KEY', ''),
        'cursor_base_url' => rtrim((string) $env('CURSOR_API_BASE', 'https://api.cursor.com'), '/'),
        'openai_api_key' => $env('OPENAI_API_KEY', ''),
        'openai_base_url' => rtrim((string) $env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
        'openai_model' => $env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],
    'rate_limit' => [
        'max' => (int) $env('RATE_LIMIT_MAX', '5'),
        'window' => (int) $env('RATE_LIMIT_WINDOW', '3600'),
    ],
];
