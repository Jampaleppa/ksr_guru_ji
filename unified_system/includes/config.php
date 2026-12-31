<?php
/**
 * KSR GURU JI - Unified System Configuration
 * This file configures the unified suggestion and ordering system
 */

// Prevent direct access
if (!defined('UNIFIED_SYSTEM')) {
    define('UNIFIED_SYSTEM', true);
}

// Load main config if exists
$mainConfigPaths = [
    __DIR__ . '/../../config.php',
    __DIR__ . '/../../includes/config.php',
    __DIR__ . '/../config.php'
];

foreach ($mainConfigPaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        break;
    }
}

// Database configuration (falls back to main config)
if (!defined('DB_HOST')) {
    define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', $_ENV['DB_NAME'] ?? 'ksr_guru_ji');
}
if (!defined('DB_USER')) {
    define('DB_USER', $_ENV['DB_USER'] ?? 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', $_ENV['DB_PASS'] ?? '');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

// Application settings
define('APP_NAME', 'KSR GURU JI - Unified Ordering');
define('APP_VERSION', '2.0.0');
define('APP_URL', $_ENV['APP_URL'] ?? 'http://localhost/unified_system');

// Session settings
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
    ini_set('session.use_strict_mode', 1);
    session_start();
}

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', $_ENV['APP_DEBUG'] ?? false);

// Upload paths
define('UPLOAD_PATH', __DIR__ . '/../../uploads/');
define('UPLOAD_URL', '/uploads/');

// WhatsApp settings
define('WHATSAPP_ENABLED', true);
define('WHATSAPP_PROVIDER', $_ENV['WHATSAPP_PROVIDER'] ?? 'cloud_api');

// Pagination
define('DEFAULT_PAGE_SIZE', 20);
define('MAX_PAGE_SIZE', 100);

// Currency
define('CURRENCY_SYMBOL', '₹');
define('CURRENCY_CODE', 'INR');

// UPI Payment settings
define('UPI_ID', $_ENV['UPI_ID'] ?? 'ksrguruji@oksbi');
define('UPI_MERCHANT_NAME', 'KSR GURU JI');
define('UPI_MERCHANT_CODE', 'KSRGURU');

// Delivery settings
define('DEFAULT_DELIVERY_CHARGE', 15.00);
define('FREE_DELIVERY_THRESHOLD', 500.00);

// Tax
define('DEFAULT_TAX_PERCENT', 5.00);

// Order number prefix
define('ORDER_PREFIX', 'KSR');
define('SUGGESTION_PREFIX', 'SUG');

// Security
define('CSRF_TOKEN_NAME', 'csrf_token');
define('CSRF_TOKEN_LENGTH', 32);

return [
    'db' => [
        'host' => DB_HOST,
        'name' => DB_NAME,
        'user' => DB_USER,
        'pass' => DB_PASS,
        'charset' => DB_CHARSET
    ],
    'app' => [
        'name' => APP_NAME,
        'version' => APP_VERSION,
        'url' => APP_URL
    ]
];