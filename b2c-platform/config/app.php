<?php
declare(strict_types=1);

/**
 * KSR GURU JI B2C Consumer Marketplace - Application Configuration
 */

$env = static function (string $key, mixed $default = null): mixed {
    $val = getenv($key);
    return $val !== false ? $val : $default;
};

return [
    'name' => 'KSR GURU JI B2C',
    'env' => $env('APP_ENV', 'development'),
    'debug' => filter_var($env('APP_DEBUG', 'true'), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) $env('APP_URL', 'http://localhost:8001'), '/'),
    'timezone' => 'Asia/Kolkata',
    'currency' => 'INR',
    'locale' => 'en_IN',

    'paths' => [
        'root' => dirname(__DIR__),
        'app' => dirname(__DIR__) . '/app',
        'config' => dirname(__DIR__) . '/config',
        'database' => dirname(__DIR__) . '/database',
        'public' => dirname(__DIR__) . '/public',
        'b2b_root' => dirname(__DIR__, 2) . '/b2b-platform',
    ],

    'security' => [
        'app_key' => (string) $env('B2C_APP_KEY', $env('APP_KEY', 'ksr-guru-ji-b2c-dev-secret-key-change-in-prod-32c')),
        'session_name' => 'KSR_B2C_SESSID',
        'session_lifetime' => 86400 * 7,
        'token_ttl' => 86400 * 14,
        'otp_ttl' => 600,
        'otp_length' => 6,
    ],

    'commerce' => [
        'platform_fee_percent' => 2.0,
        'default_delivery_fee' => 25.00,
        'free_delivery_threshold' => 499.00,
        'default_city' => 'Gajendragad',
        'default_pincode' => '582114',
    ],

    'pagination' => [
        'default_per_page' => 20,
        'max_per_page' => 100,
    ],
];
