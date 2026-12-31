<?php
declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

/**
 * Session, HMAC Bearer Token, Password & OTP Authentication Helper
 */
final class Auth
{
    private static ?array $cachedUser = null;

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $config = self::getAppConfig();
        $sec = $config['security'] ?? [];
        $sessionName = (string) ($sec['session_name'] ?? 'KSR_B2B_SESSID');
        $lifetime = (int) ($sec['session_lifetime'] ?? 86400);
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

        if (!headers_sent()) {
            session_name($sessionName);
            session_set_cookie_params([
                'lifetime' => $lifetime,
                'path' => '/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function generateToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function generateOtp(int $length = 6): string
    {
        $min = (int) pow(10, $length - 1);
        $max = (int) pow(10, $length) - 1;
        return (string) random_int($min, $max);
    }

    /**
     * Store an OTP in session (or return signed OTP challenge token for stateless API clients).
     */
    public static function storeOtpChallenge(string $identifier, string $otp, string $purpose = 'login'): string
    {
        self::startSession();
        $config = self::getAppConfig();
        $ttl = (int) ($config['security']['otp_ttl'] ?? 600);
        $expiresAt = time() + $ttl;
        $otpHash = password_hash($otp, PASSWORD_BCRYPT);

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['otp_challenges'][$identifier . ':' . $purpose] = [
                'hash' => $otpHash,
                'expires_at' => $expiresAt,
                'attempts' => 0,
            ];
        }

        $payload = [
            'sub' => $identifier,
            'purpose' => $purpose,
            'hash' => hash_hmac('sha256', $identifier . '|' . $purpose . '|' . $otp, self::getAppKey()),
            'exp' => $expiresAt,
        ];

        return self::signPayload($payload);
    }

    public static function verifyOtp(
        string $identifier,
        string $otp,
        string $purpose = 'login',
        ?string $challengeToken = null
    ): bool {
        if ($challengeToken !== null && $challengeToken !== '') {
            $payload = self::verifySignedPayload($challengeToken);
            if (
                $payload !== null
                && ($payload['sub'] ?? '') === $identifier
                && ($payload['purpose'] ?? '') === $purpose
                && (int) ($payload['exp'] ?? 0) >= time()
            ) {
                $expected = hash_hmac('sha256', $identifier . '|' . $purpose . '|' . $otp, self::getAppKey());
                return hash_equals((string) ($payload['hash'] ?? ''), $expected);
            }
        }

        self::startSession();
        $key = $identifier . ':' . $purpose;
        $entry = $_SESSION['otp_challenges'][$key] ?? null;
        if (!is_array($entry)) {
            return false;
        }

        if ((int) ($entry['expires_at'] ?? 0) < time()) {
            unset($_SESSION['otp_challenges'][$key]);
            return false;
        }

        if ((int) ($entry['attempts'] ?? 0) >= 5) {
            unset($_SESSION['otp_challenges'][$key]);
            return false;
        }

        $_SESSION['otp_challenges'][$key]['attempts'] = (int) ($entry['attempts'] ?? 0) + 1;

        if (password_verify($otp, (string) ($entry['hash'] ?? ''))) {
            unset($_SESSION['otp_challenges'][$key]);
            return true;
        }

        return false;
    }

    public static function loginUser(array $user, array $roles = [], ?int $businessId = null): string
    {
        self::startSession();
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }

        $authUser = [
            'id' => (int) $user['id'],
            'name' => (string) ($user['full_name'] ?? $user['name'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'phone' => (string) ($user['phone'] ?? ''),
            'roles' => array_values(array_unique($roles)),
            'business_id' => $businessId,
            'status' => (string) ($user['status'] ?? 'active'),
        ];

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['auth_user'] = $authUser;
        }

        self::$cachedUser = $authUser;
        return self::issueApiToken($authUser);
    }

    public static function issueApiToken(array $authUser): string
    {
        $config = self::getAppConfig();
        $ttl = (int) ($config['security']['token_ttl'] ?? 604800);

        $payload = [
            'uid' => (int) $authUser['id'],
            'email' => (string) ($authUser['email'] ?? ''),
            'roles' => $authUser['roles'] ?? [],
            'bid' => $authUser['business_id'] ?? null,
            'iat' => time(),
            'exp' => time() + $ttl,
            'jti' => bin2hex(random_bytes(8)),
        ];

        return self::signPayload($payload);
    }

    public static function getBearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if ($header === '' && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }

        if (preg_match('/^Bearer\s+(\S+)$/i', trim((string) $header), $matches)) {
            return $matches[1];
        }

        return null;
    }

    public static function user(): ?array
    {
        if (self::$cachedUser !== null) {
            return self::$cachedUser;
        }

        $bearer = self::getBearerToken();
        if ($bearer !== null) {
            $payload = self::verifySignedPayload($bearer);
            if ($payload !== null && (int) ($payload['exp'] ?? 0) >= time()) {
                self::$cachedUser = [
                    'id' => (int) $payload['uid'],
                    'email' => (string) ($payload['email'] ?? ''),
                    'roles' => is_array($payload['roles'] ?? null) ? $payload['roles'] : [],
                    'business_id' => isset($payload['bid']) ? (int) $payload['bid'] : null,
                    'auth_via' => 'bearer',
                ];
                return self::$cachedUser;
            }
        }

        self::startSession();
        if (isset($_SESSION['auth_user']) && is_array($_SESSION['auth_user'])) {
            self::$cachedUser = $_SESSION['auth_user'];
            self::$cachedUser['auth_via'] = 'session';
            return self::$cachedUser;
        }

        return null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user !== null ? (int) $user['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function logout(): void
    {
        self::$cachedUser = null;
        self::startSession();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies') && !headers_sent()) {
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
            session_destroy();
        }
    }

    private static function signPayload(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Failed to encode auth payload.');
        }
        $b64 = self::base64UrlEncode($json);
        $sig = self::base64UrlEncode(hash_hmac('sha256', $b64, self::getAppKey(), true));
        return $b64 . '.' . $sig;
    }

    private static function verifySignedPayload(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }

        [$b64, $sig] = $parts;
        $expectedSig = self::base64UrlEncode(hash_hmac('sha256', $b64, self::getAppKey(), true));
        if (!hash_equals($expectedSig, $sig)) {
            return null;
        }

        $decoded = self::base64UrlDecode($b64);
        if ($decoded === null) {
            return null;
        }

        $data = json_decode($decoded, true);
        return is_array($data) ? $data : null;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }

    private static function getAppConfig(): array
    {
        static $config = null;
        if ($config === null) {
            $file = dirname(__DIR__, 2) . '/config/app.php';
            $config = file_exists($file) ? require $file : [];
        }
        return $config;
    }

    private static function getAppKey(): string
    {
        $config = self::getAppConfig();
        return (string) ($config['security']['app_key'] ?? 'ksr-guru-ji-b2b-default-key');
    }
}
