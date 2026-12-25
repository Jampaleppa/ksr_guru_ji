<?php
// ============================================================================
// marketplace/config/auth.php
// Authentication, Session, CSRF, and Authorization Middleware
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

if (!function_exists('marketplace_conn')) {
    function marketplace_conn(): PDO
    {
        return getMarketplaceDB();
    }
}

if (!function_exists('auditLog')) {
    function auditLog(?int $userId, ?string $userRole, string $action, string $entityType, ?int $entityId, ?string $details = null): void
    {
        $db   = marketplace_conn();
        $ip   = $_SERVER['REMOTE_ADDR'] ?? null;
        $stmt = $db->prepare("INSERT INTO audit_logs (user_id, user_role, action, entity_type, entity_id, details, ip_address, created_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$userId, $userRole, $action, $entityType, $entityId, $details, $ip]);
    }
}

if (!function_exists('getCurrentUser')) {
    function getCurrentUser(): ?array
    {
        if (!isset($_SESSION['mkt_user_id'])) {
            return null;
        }
        $db = marketplace_conn();
        $stmt = $db->prepare("SELECT id, name, mobile, email, password_hash, role, status, preferred_lang FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['mkt_user_id']]);
        return $stmt->fetch() ?: null;
    }
}

if (!function_exists('requireAuth')) {
    /** Return the current user or terminate with 401 JSON/HTML */
    function requireAuth(?string $allowedRole = null): array
    {
        $user = getCurrentUser();
        if ($user === null) {
            header('Content-Type: application/json');
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            exit;
        }
        if ($allowedRole !== null && $user['role'] !== $allowedRole) {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['error' => 'Insufficient permissions']);
            exit;
        }
        if ($user['status'] === 'suspended') {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['error' => 'Account suspended']);
            exit;
        }
        return $user;
    }
}

if (!function_exists('requireRole')) {
    function requireRole(string ...$roles): array
    {
        $user = requireAuth();
        if (!in_array($user['role'], $roles, true)) {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['error' => 'Unauthorized for role: ' . implode(', ', $roles)]);
            exit;
        }
        return $user;
    }
}

if (!function_exists('generateCsrfToken')) {
    function generateCsrfToken(): string
    {
        if (empty($_SESSION['mkt_csrf_token'])) {
            $_SESSION['mkt_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['mkt_csrf_token'];
    }
}

if (!function_exists('validateCsrfToken')) {
    function validateCsrfToken(string $token): bool
    {
        $expected = $_SESSION['mkt_csrf_token'] ?? '';
        return $expected !== '' && hash_equals($expected, $token);
    }
}

if (!function_exists('regenerateSession')) {
    function regenerateSession(): void
    {
        if (function_exists('session_regenerate_id')) {
            session_regenerate_id(true);
        }
    }
}

/**
 * Rate-limited login attempt checker.
 * Locks account after MKT_LOCKOUT_ATTEMPTS failures for MKT_LOCKOUT_MINUTES.
 */
function loginRateLimitCheck(string $mobile): array
{
    $db   = marketplace_conn();
    $stmt = $db->prepare("SELECT failed_attempts, locked_until FROM users WHERE mobile = ? LIMIT 1");
    $stmt->execute([$mobile]);
    $row = $stmt->fetch();
    if ($row === false) {
        return ['allowed' => true, 'locked_until' => null, 'remaining' => 0];
    }

    $lockedUntil = $row['locked_until'];
    $now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
    if ($lockedUntil && new DateTime($lockedUntil, new DateTimeZone('Asia/Kolkata')) > $now) {
        return ['allowed' => false, 'locked_until' => $lockedUntil, 'remaining' => MKT_LOCKOUT_ATTEMPTS - (int)$row['failed_attempts']];
    }
    return ['allowed' => true, 'locked_until' => null, 'remaining' => MKT_LOCKOUT_ATTEMPTS - (int)$row['failed_attempts']];
}

function loginFailureRecord(string $mobile): void
{
    $db = marketplace_conn();
    $stmt = $db->prepare("UPDATE users SET failed_attempts = failed_attempts + 1 WHERE mobile = ?");
    $stmt->execute([$mobile]);
    $stmt2 = $db->prepare("SELECT failed_attempts FROM users WHERE mobile = ? LIMIT 1");
    $stmt2->execute([$mobile]);
    $row   = $stmt2->fetch();
    if ($row && (int)$row['failed_attempts'] >= MKT_LOCKOUT_ATTEMPTS) {
        $locked = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->modify("+".MKT_LOCKOUT_MINUTES." minutes")->format('Y-m-d H:i:s');
        $db->prepare("UPDATE users SET locked_until = ? WHERE mobile = ?")->execute([$locked, $mobile]);
        auditLog(null, null, 'account_locked', 'users', null, "Mobile: $mobile locked for $locked minutes");
    }
}

function loginSuccessReset(string $mobile): void
{
    $db = marketplace_conn();
    $db->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE mobile = ?")->execute([$mobile]);
}

/**
 * Verify password (supports bcrypt / argon2 via password_verify).
 */
function verifyPassword(string $password, string $hash): bool
{
    if (password_get_info($hash)['algo'] === PASSWORD_DEFAULT) {
        return password_verify($password, $hash);
    }
    return password_verify($password, $hash);
}

if (!function_exists('hashPassword')) {
    function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}

/**
 * Check authorization ownership: returns true if the user can access an entity
 * owned by the given seller_id (sellers see only their own; admins/delivery see all).
 */
function canAccessSellerEntity(array $user, int $sellerId): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    if ($user['role'] === 'seller') {
        $db = marketplace_conn();
        $stmt = $db->prepare("SELECT id FROM sellers WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$sellerId, $user['id']]);
        return $stmt->fetch() !== false;
    }
    return false;
}
