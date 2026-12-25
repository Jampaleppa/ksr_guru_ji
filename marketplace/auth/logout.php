<?php
// marketplace/auth/logout.php
declare(strict_types=1);

require_once __DIR__ . '/../init.php';

$user = getCurrentUser();
if ($user) {
    auditLog($user['id'], $user['role'], 'logout', 'users', $user['id'], 'User signed out');
    session_destroy();
}

header("Location: " . (MKT_BASE_URL . '/index.php'));
exit;
