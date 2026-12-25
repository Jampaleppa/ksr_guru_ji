<?php
// ============================================================
// session.php - Unified Session & CSRF Management (KSR_SESSION)
// ============================================================

if (!function_exists('ksrConfigureSessionCookieParams')) {
    /**
     * Configure consistent session cookie and save path parameters before starting.
     */
    function ksrConfigureSessionCookieParams(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        // On Vercel / serverless, ensure session files can be written to writable /tmp
        $tmpDir = sys_get_temp_dir();
        if (is_writable($tmpDir) && (string)session_save_path() === '') {
            @session_save_path($tmpDir);
        }

        if (PHP_SAPI !== 'cli' && (string)ini_get('session.use_cookies') !== '0') {
            @ini_set('session.cookie_httponly', '1');
            @ini_set('session.use_only_cookies', '1');
            $isSecure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
            @ini_set('session.cookie_secure', $isSecure ? '1' : '0');
            @ini_set('session.cookie_samesite', 'Lax');
        }

        if (session_name() !== 'KSR_SESSION') {
            @session_name('KSR_SESSION');
        }
    }
}

if (!function_exists('ksrEnsureSessionStarted')) {
    /**
     * Start the unified KSR_SESSION if not already active.
     */
    function ksrEnsureSessionStarted(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            ksrConfigureSessionCookieParams();
            @session_start();
        }
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
    }
}

// Configure session name early. Auto-start for HTTP requests (and CLI scripts
// simulating HTTP requests with REQUEST_METHOD), while allowing standalone CLI
// tests to configure session_id()/ini_set() before calling session_start().
ksrConfigureSessionCookieParams();
if (PHP_SAPI !== 'cli' || !empty($_SERVER['REQUEST_METHOD'])) {
    ksrEnsureSessionStarted();
}

if (!function_exists('ksrRegenerateSessionSafe')) {
    /**
     * Safely regenerate the session ID on authentication or privilege transitions.
     * Avoids periodic AJAX/browsing regeneration races that drop session state.
     */
    function ksrRegenerateSessionSafe(bool $deleteOldSession = true): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        if (headers_sent() || (PHP_SAPI === 'cli' && (string)ini_get('session.use_cookies') === '0')) {
            return false;
        }
        return @session_regenerate_id($deleteOldSession);
    }
}

if (!function_exists('regenerateSessionIfNeeded')) {
    /**
     * Legacy no-op retained for backwards compatibility.
     * Periodic every-5-request rotation caused AJAX cart races; rotation now occurs
     * only on login / privilege escalation via ksrRegenerateSessionSafe().
     */
    function regenerateSessionIfNeeded(): void
    {
        // Intentionally a no-op to prevent concurrent AJAX cart session loss.
    }
}

// --- CSRF Token helpers (shared across storefront, cart & checkout) ---
if (!function_exists('ksrCsrfToken')) {
    /**
     * Get or create the canonical session CSRF token ($_SESSION['csrf_token']).
     */
    function ksrCsrfToken(): string
    {
        ksrEnsureSessionStarted();
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('ksrVerifyCsrfToken')) {
    /**
     * Verify a submitted CSRF token against $_SESSION['csrf_token'] in constant time.
     */
    function ksrVerifyCsrfToken(?string $token): bool
    {
        ksrEnsureSessionStarted();
        if ($token === null || $token === '' || empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('generateCsrfToken')) {
    function generateCsrfToken(): string
    {
        return ksrCsrfToken();
    }
}

if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(?string $token): bool
    {
        return ksrVerifyCsrfToken($token);
    }
}

if (!function_exists('ksrSyncLoggedInCartHook')) {
    /**
     * Non-breaking hook to hydrate a logged-in customer's persistent cart once per session.
     * Safely no-ops if DB or cart service is not yet loaded/reachable.
     */
    function ksrSyncLoggedInCartHook(?PDO $pdo = null): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
        if ($uid <= 0) {
            return;
        }
        if ((int)($_SESSION['_ksr_cart_hydrated_uid'] ?? 0) === $uid) {
            return;
        }
        if (!function_exists('ksrCartSyncUserStorage')) {
            return;
        }
        try {
            $connPdo = $pdo;
            if (!$connPdo && function_exists('getDBConnection')) {
                $connPdo = getDBConnection();
            }
            if ($connPdo instanceof PDO) {
                ksrCartSyncUserStorage($connPdo, $uid, true);
            }
        } catch (Throwable $e) {
            error_log('ksrSyncLoggedInCartHook warning: ' . $e->getMessage());
        }
    }
}

// --- Flash message system ---
if (!function_exists('setFlash')) {
    function setFlash(string $key, $value, string $type = 'success'): void
    {
        ksrEnsureSessionStarted();
        $_SESSION['_flash'][$key] = $value;
    }
}

if (!function_exists('getFlash')) {
    function getFlash(string $key, $default = null)
    {
        ksrEnsureSessionStarted();
        if (isset($_SESSION['_flash'][$key])) {
            $value = $_SESSION['_flash'][$key];
            unset($_SESSION['_flash'][$key]);
            return $value;
        }
        return $default;
    }
}

if (!function_exists('hasFlash')) {
    function hasFlash(string $key): bool
    {
        return isset($_SESSION['_flash'][$key]);
    }
}

if (!function_exists('flashMessage')) {
    function flashMessage(string $key, $value = null)
    {
        if ($value !== null) {
            setFlash($key, $value);
            return null;
        }
        return getFlash($key);
    }
}

// --- Session role/user helpers ---
if (!function_exists('isLoggedIn')) {
    function isLoggedIn(): bool
    {
        return isset($_SESSION['user_id']);
    }
}

if (!function_exists('isAdmin')) {
    function isAdmin(): bool
    {
        $role = $_SESSION['role'] ?? ($_SESSION['user_role'] ?? '');
        return in_array($role, ['admin', 'super_admin'], true);
    }
}

if (!function_exists('isSuperAdmin')) {
    function isSuperAdmin(): bool
    {
        $role = $_SESSION['role'] ?? ($_SESSION['user_role'] ?? '');
        return $role === 'super_admin';
    }
}

if (!function_exists('isDeliveryBoy')) {
    function isDeliveryBoy(): bool
    {
        $role = $_SESSION['role'] ?? ($_SESSION['user_role'] ?? '');
        return in_array($role, ['delivery', 'delivery_boy'], true);
    }
}

if (!function_exists('getCurrentUser')) {
    function getCurrentUser(): ?array
    {
        if (isLoggedIn()) {
            return [
                'id'    => $_SESSION['user_id'],
                'name'  => $_SESSION['user_name'] ?? '',
                'email' => $_SESSION['user_email'] ?? '',
                'role'  => $_SESSION['role'] ?? ($_SESSION['user_role'] ?? 'customer'),
            ];
        }
        return null;
    }
}

// --- Login / Logout ---
if (!function_exists('loginUser')) {
    function loginUser($userId, string $name, string $email, string $role = 'customer'): void
    {
        ksrEnsureSessionStarted();
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $email;
        $_SESSION['role'] = $role;
        $_SESSION['user_role'] = $role;
        $_SESSION['login_time'] = time();
        unset($_SESSION['_ksr_cart_hydrated_uid']);
        ksrRegenerateSessionSafe(true);
        ksrSyncLoggedInCartHook();
    }
}

if (!function_exists('logoutUser')) {
    function logoutUser(): void
    {
        $_SESSION = [];

        if (PHP_SAPI !== 'cli' && !headers_sent() && ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_destroy();
        }
    }
}

// --- Cart session helpers ---
if (!function_exists('getCartCount')) {
    function getCartCount(): int
    {
        return isset($_SESSION['cart']) && is_array($_SESSION['cart'])
            ? (int)array_sum(array_column($_SESSION['cart'], 'qty'))
            : 0;
    }
}

if (!function_exists('getCartTotal')) {
    function getCartTotal()
    {
        if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            return 0;
        }
        return array_sum(array_map(
            static fn($item) => (float)($item['price'] ?? 0) * (int)($item['qty'] ?? 0),
            $_SESSION['cart']
        ));
    }
}

if (!function_exists('addToCart')) {
    function addToCart($productId, int $qty = 1, ?string $variant = null, $price = null)
    {
        ksrEnsureSessionStarted();
        if (function_exists('ksrCartAddItem') && function_exists('getDBConnection')) {
            try {
                $res = ksrCartAddItem(getDBConnection(), [
                    'id'      => $productId,
                    'qty'     => $qty,
                    'variant' => $variant,
                    'price'   => $price,
                ]);
                return !empty($res['success']);
            } catch (Throwable $e) {
                error_log('session addToCart delegation error: ' . $e->getMessage());
                return false;
            }
        }

        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }

        $qty = max(1, min(999, $qty));
        $key = (string)$productId;
        if ($variant !== null && $variant !== '') {
            $key .= ':' . md5($variant);
        }

        foreach ($_SESSION['cart'] as &$item) {
            if ((string)($item['id'] ?? '') === $key) {
                $item['qty'] = min(999, (int)($item['qty'] ?? 0) + $qty);
                return true;
            }
        }
        unset($item);

        $_SESSION['cart'][] = [
            'id'         => $key,
            'product_id' => $productId,
            'qty'        => $qty,
            'variant'    => $variant,
            'price'      => $price ?? 0,
            'name'       => '',
        ];
        return true;
    }
}

if (!function_exists('removeFromCart')) {
    function removeFromCart($itemId)
    {
        ksrEnsureSessionStarted();
        if (function_exists('ksrCartUpdateItem') && function_exists('getDBConnection')) {
            try {
                $res = ksrCartUpdateItem(getDBConnection(), 'remove', (string)$itemId, 0);
                return !empty($res['success']);
            } catch (Throwable $e) {
            }
        }
        if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = array_values(array_filter(
                $_SESSION['cart'],
                static fn($item) => (string)($item['id'] ?? '') !== (string)$itemId
            ));
            return true;
        }
        return false;
    }
}

if (!function_exists('clearCart')) {
    function clearCart()
    {
        ksrEnsureSessionStarted();
        if (function_exists('ksrCartUpdateItem') && function_exists('getDBConnection')) {
            try {
                $res = ksrCartUpdateItem(getDBConnection(), 'clear', '', 0);
                return !empty($res['success']);
            } catch (Throwable $e) {
            }
        }
        $_SESSION['cart'] = [];
        return true;
    }
}

// --- Security: Check if session has expired ---
if (!function_exists('checkSessionTimeout')) {
    function checkSessionTimeout(): bool
    {
        if (isset($_SESSION['login_time'])) {
            $maxLifetime = defined('SESSION_LIFETIME') ? SESSION_LIFETIME : 3600;
            if (time() - (int)$_SESSION['login_time'] > $maxLifetime) {
                logoutUser();
                return false;
            }
        }
        return true;
    }
}

// --- Auto-check session on every active request ---
if (session_status() === PHP_SESSION_ACTIVE) {
    if (isset($_SESSION['user_id'])) {
        checkSessionTimeout();
    }
    if (isset($_SESSION['user_id'])) {
        ksrSyncLoggedInCartHook();
    }
}
