<?php
// ============================================================================
// marketplace/config/config.php
// Standalone Marketplace Configuration (completely isolated from existing site)
// ============================================================================
declare(strict_types=1);

if (!defined('MKT_BASE_PATH')) {
    define('MKT_BASE_PATH', realpath(__DIR__ . '/../') . DIRECTORY_SEPARATOR);
}

// Determine base URL dynamically so it works on php -S, Apache, Nginx, or subpath
if (!defined('MKT_BASE_URL')) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (strpos($scriptName, '/marketplace/') !== false) {
        $prefix = substr($scriptName, 0, strpos($scriptName, '/marketplace/') + strlen('/marketplace'));
    } else {
        $prefix = '';
    }
    define('MKT_BASE_URL', rtrim($prefix, '/'));
}

// Brand & Contact Constants (from KSR GURU JI official info)
define('MKT_BRAND_NAME', 'KSR GURU JI');
define('MKT_BRAND_TAGLINE', 'Everything Your Family Needs, Every Day');
define('MKT_BRAND_CITY', 'Gajendragad');
define('MKT_BRAND_PINCODE', '582114');
define('MKT_SUPPORT_EMAIL', 'support@ksrguru.com');
define('MKT_SUPPORT_PHONE', '+91 8088584421');
define('MKT_SUPPORT_PHONE2', '+91 8762474406');
define('MKT_WHATSAPP_NUMBER', '918088584421');
define('MKT_UPI_ID', getenv('MKT_UPI_ID') ?: 'ksrguruji@upi');
define('MKT_LOGO_PATH', MKT_BASE_URL . '/assets/images/logo-ksr-guru-ji.jpeg');

// Database Configuration (separate DB: ksr_marketplace; SQLite fallback for local testing)
define('MKT_DB_DRIVER', getenv('MKT_DB_DRIVER') ?: 'sqlite'); // 'mysql' in production, 'sqlite' for local zero-config
define('MKT_DB_HOST', getenv('MKT_DB_HOST') ?: '127.0.0.1');
define('MKT_DB_PORT', getenv('MKT_DB_PORT') ?: '3306');
define('MKT_DB_NAME', getenv('MKT_DB_NAME') ?: 'ksr_marketplace');
define('MKT_DB_USER', getenv('MKT_DB_USER') ?: 'root');
define('MKT_DB_PASS', getenv('MKT_DB_PASS') !== false ? getenv('MKT_DB_PASS') : '');
define('MKT_SQLITE_PATH', MKT_BASE_PATH . 'database' . DIRECTORY_SEPARATOR . 'ksr_marketplace.sqlite');

// Security & Session
define('MKT_SESSION_NAME', 'KSR_MKT_SESS');
define('MKT_LOCKOUT_ATTEMPTS', 5);
define('MKT_LOCKOUT_MINUTES', 15);
define('MKT_PASSWORD_MIN_LEN', 6);

// Pricing Defaults (Single Source of Truth — R40, R41, R42, R45)
// R45: Only ₹5 per product platform charge is applied; proposed ₹2 is superseded.
define('MKT_PLATFORM_CHARGE_PER_PRODUCT', 5.00);
define('MKT_GAJENDRAGAD_DELIVERY_FEE', 15.00);
define('MKT_OUTSIDE_DELIVERY_BASE_FEE', 45.00);
define('MKT_GAJENDRAGAD_PINCODES', ['582114', '582115', '582116']);

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_name(MKT_SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
