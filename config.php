<?php
// ============================================================
// config.php - Database configuration
// ============================================================

require_once __DIR__ . '/logger.php';
// Shared DB layer — provides _bootstrapSQLiteSchema() used by the SQLite fallback.
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/app_constants.php';

// ============================================================
// Database credentials
// For InfinityFree: Get these from VistaPanel -> MySQL Databases
// For Local WAMP: Configure DB_HOST, DB_USER, DB_PASS, DB_NAME in environment
// ============================================================
if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1'); // e.g. 'sql302.infinityfree.com'
}
if (!defined('DB_PORT')) {
    define('DB_PORT', (int)(getenv('DB_PORT') ?: 3306));
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: 'root');      // e.g. 'if0_38000000'
}
if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('DB_NAME') ?: 'ksr_guru');  // e.g. 'if0_38000000_ksr_guru'
}

// ============================================================
// Application-wide compatibility aliases (sourced from includes/app_constants.php)
// ============================================================
if (!defined('COD_DAILY_LIMIT')) {
    define('COD_DAILY_LIMIT', KSR_COD_DAILY_LIMIT);
}
if (!defined('OTP_EXPIRY_SECONDS')) {
    define('OTP_EXPIRY_SECONDS', KSR_OTP_EXPIRY_SECONDS);
}
if (!defined('PARCEL_CHARGE')) {
    define('PARCEL_CHARGE', KSR_PARCEL_CHARGE);
}

// ============================================================
// Define SSL constant fallback if not already defined
// ============================================================
if (!defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
    define('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT', 64);
}

// Disable automatic exception throwing so we can catch & display connection errors gracefully

// WhatsApp API credentials (set via environment variables)
if (!defined('WHATSAPP_ACCESS_TOKEN')) {
    define('WHATSAPP_ACCESS_TOKEN', getenv('WHATSAPP_ACCESS_TOKEN') ?: '');
}
if (!defined('WHATSAPP_PHONE_NUMBER_ID')) {
    define('WHATSAPP_PHONE_NUMBER_ID', getenv('WHATSAPP_PHONE_NUMBER_ID') ?: '');
}
mysqli_report(MYSQLI_REPORT_OFF);

// Create connection — supports both local MySQL and cloud (TiDB / Aiven) with SSL
$conn = mysqli_init();
if (!$conn) {
    http_response_code(500);
    echo "<div style='font-family:sans-serif;padding:20px;color:#721c24;background:#f8d7da;border-radius:8px;'>mysqli_init() failed. PHP mysqli extension may not be loaded.</div>";
    exit(0);
}

// Set connection timeout (5 seconds) so serverless functions don't hang and hit maxDuration
if (defined('MYSQLI_OPT_CONNECT_TIMEOUT')) {
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
}

$connected = false;
$connError = '';

try {
    if (DB_HOST !== '127.0.0.1' && DB_HOST !== 'localhost') {
        // Cloud MySQL (TiDB Cloud, Aiven, etc.) — enable SSL with optional CA cert verification
        $_dbSslCa = getenv('DB_SSL_CA') ?: '';
        if (!empty($_dbSslCa) && is_readable($_dbSslCa)) {
            // Verified TLS: CA cert provided — recommended for production
            $conn->ssl_set(NULL, NULL, $_dbSslCa, NULL, NULL);
            $flags = defined('MYSQLI_CLIENT_SSL') ? MYSQLI_CLIENT_SSL : 0;
        } else {
            // Unverified TLS: no CA cert configured — log warning in production
            if (getenv('KSR_ENV') === 'production' || getenv('APP_ENV') === 'production') {
                error_log('SECURITY WARNING: DB_SSL_CA not set; connecting to cloud MySQL without certificate verification.');
            }
            $conn->ssl_set(NULL, NULL, NULL, NULL, NULL);
            $flags = defined('MYSQLI_CLIENT_SSL') ? MYSQLI_CLIENT_SSL : 0;
            if (defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
                $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
            }
        }
        $connected = @$conn->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)DB_PORT, NULL, $flags);
    } else {
        $connected = @$conn->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)DB_PORT);
    }
} catch (Throwable $e) {
    $connected = false;
    $connError = $e->getMessage();
}

// Check connection — if not connected, set $conn = null so application can use graceful fallback
if (!$connected || $conn->connect_errno) {
    $dbErrMsg = $connError ?: ($conn->connect_error ?? 'Unable to connect to database');
    $conn = null;
    define('DB_CONNECTED', false);
    define('DB_ERROR_MESSAGE', $dbErrMsg);
} else {
    define('DB_CONNECTED', true);
    define('DB_ERROR_MESSAGE', '');
    // Set charset to utf8mb4 for Kannada text support
    $conn->set_charset("utf8mb4");
}

// getDBConnection() is provided cleanly by includes/db.php (loaded above)
// with production fail-closed behavior and cached PDO connection.
