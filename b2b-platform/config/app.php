<?php
declare(strict_types=1);

/**
 * KSR GURU JI B2B Marketplace - Application Configuration
 */

$env = static function (string $key, mixed $default = null): mixed {
    $val = getenv($key);
    return $val !== false ? $val : $default;
};

return [
    'name' => 'KSR GURU JI B2B',
    'env' => $env('APP_ENV', 'development'),
    'debug' => filter_var($env('APP_DEBUG', 'true'), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) $env('APP_URL', 'http://localhost:8000'), '/'),
    'timezone' => 'Asia/Kolkata',
    'currency' => 'INR',
    'locale' => 'en_IN',

    'paths' => [
        'root' => dirname(__DIR__),
        'app' => dirname(__DIR__) . '/app',
        'config' => dirname(__DIR__) . '/config',
        'database' => dirname(__DIR__) . '/database',
        'public' => dirname(__DIR__) . '/public',
        'storage' => dirname(__DIR__) . '/storage',
        'documents' => dirname(__DIR__) . '/storage/documents',
        'invoices' => dirname(__DIR__) . '/storage/invoices',
        'exports' => dirname(__DIR__) . '/storage/exports',
        'logs' => dirname(__DIR__) . '/storage/logs',
    ],

    'security' => [
        'app_key' => (string) $env('APP_KEY', 'ksr-guru-ji-b2b-dev-secret-key-change-in-prod-32c'),
        'session_name' => 'KSR_B2B_SESSID',
        'session_lifetime' => 86400, // 24 hours
        'token_ttl' => 86400 * 7,    // 7 days
        'otp_ttl' => 600,            // 10 minutes
        'otp_length' => 6,
        'password_algo' => PASSWORD_BCRYPT,
    ],

    'uploads' => [
        'max_size_bytes' => 10 * 1024 * 1024, // 10 MB
        'allowed_doc_mimes' => [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
        ],
        'allowed_doc_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
    ],

    'pagination' => [
        'default_per_page' => 20,
        'max_per_page' => 100,
    ],
];
