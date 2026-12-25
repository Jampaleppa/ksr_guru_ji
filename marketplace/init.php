<?php
// ============================================================================
// marketplace/init.php
// Single bootstrap: loads config, db, auth, error handler. Require once per request.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/error_handler.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';

// Make auditLog available globally (defined conditionally in auth.php)
if (!function_exists('auditLog')) {
    require_once __DIR__ . '/config/auth.php';
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');

return true;
