<?php
declare(strict_types=1);

/**
 * KSR GURU JI B2C Consumer Marketplace - MySQL 8+ PDO Configuration
 */

$env = static function (string $key, mixed $default = null): mixed {
    $val = getenv($key);
    return $val !== false ? $val : $default;
};

return [
    'driver' => 'mysql',
    'host' => (string) $env('DB_HOST', '127.0.0.1'),
    'port' => (int) $env('DB_PORT', 3306),
    'database' => (string) $env('B2C_DB_DATABASE', $env('DB_DATABASE', 'ksr_b2c')),
    'username' => (string) $env('DB_USERNAME', 'root'),
    'password' => (string) $env('DB_PASSWORD', ''),
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ],
];
