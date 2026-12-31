<?php
declare(strict_types=1);

namespace B2C\Middleware;

use B2C\Helpers\Auth;
use B2C\Helpers\Response;

/**
 * B2C CSRF Protection Middleware for session-authenticated state-changing requests.
 */
final class CsrfMiddleware
{
    private const SESSION_KEY = '_b2c_csrf_token';

    public static function generateToken(): string
    {
        Auth::startSession();
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION[self::SESSION_KEY];
    }

    public static function verifyToken(?string $token = null): bool
    {
        Auth::startSession();
        $sessionToken = $_SESSION[self::SESSION_KEY] ?? '';
        if ($sessionToken === '') {
            return false;
        }

        $provided = $token
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? $_POST['_csrf_token']
            ?? '';

        if ($provided === '') {
            return false;
        }

        return hash_equals((string) $sessionToken, (string) $provided);
    }

    public static function handle(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        if (Auth::getBearerToken() !== null) {
            return;
        }

        if (!self::verifyToken()) {
            Response::error('Invalid or missing CSRF token.', 419, [], 'CSRF_MISMATCH');
        }
    }
}
