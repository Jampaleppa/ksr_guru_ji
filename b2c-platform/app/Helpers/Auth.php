<?php
declare(strict_types=1);

namespace B2C\Helpers;

use RuntimeException;

/**
 * B2C Customer Session, HMAC Bearer Token, Password & OTP Auth Helper
 */
final class Auth
{
    private static ?array $cachedCustomer = null;

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $config = self::getAppConfig();
        $sec = $config['security'] ?? [];
        $sessionName = (string) ($sec['session_name'] ?? 'KSR_B2C_SESSID');
        $lifetime = (int) ($sec['session_lifetime'] ?? 604800);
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

    public static function generateOtp(int $length = 6): string
    {
        $min = (int) pow(10, $length - 1);
        $max = (int) pow(10, $length) - 1;
        return (string) random_int($min, $max);
    }

    public static function storeOtpChallenge(string $identifier, string $otp, string $purpose = 'login'): string
    {
        self::startSession();
        $config = self::getAppConfig();
        $ttl = (int) ($config['security']['otp_ttl'] ?? 600);
        $expiresAt = time() + $ttl;

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['b2c_otp'][$identifier . ':' . $purpose] = [
                'hash' => password_hash($otp, PASSWORD_BCRYPT),
                'expires_at' => $expiresAt,
                'attempts' => 0,
            ];
        }

        return self::signPayload([
            'sub' => $identifier,
            'purpose' => $purpose,
            'hash' => hash_hmac('sha256', $identifier . '|' . $purpose . '|' . $otp, self::getAppKey()),
            'exp' => $expiresAt,
        ]);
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
        $entry = $_SESSION['b2c_otp'][$key] ?? null;
        if (!is_array($entry) || (int) ($entry['expires_at'] ?? 0) < time() || (int) ($entry['attempts'] ?? 0) >= 5) {
            unset($_SESSION['b2c_otp'][$key]);
            return false;
        }

        $_SESSION['b2c_otp'][$key]['attempts'] = (int) ($entry['attempts'] ?? 0) + 1;
        if (password_verify($otp, (string) ($entry['hash'] ?? ''))) {
            unset($_SESSION['b2c_otp'][$key]);
            return true;
        }

        return false;
    }

    public static function loginCustomer(array $customer): string
    {
        self::startSession();
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }

        $authCustomer = [
            'id' => (int) $customer['id'],
            'name' => (string) ($customer['full_name'] ?? ''),
            'email' => (string) ($customer['email'] ?? ''),
            'phone' => (string) ($customer['phone'] ?? ''),
            'status' => (string) ($customer['status'] ?? 'active'),
        ];

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['b2c_customer'] = $authCustomer;
        }

        self::$cachedCustomer = $authCustomer;
        return self::issueApiToken($authCustomer);
    }

    public static function issueApiToken(array $customer): string
    {
        $config = self::getAppConfig();
        $ttl = (int) ($config['security']['token_ttl'] ?? 1209600);

        return self::signPayload([
            'cid' => (int) $customer['id'],
            'email' => (string) ($customer['email'] ?? ''),
            'phone' => (string) ($customer['phone'] ?? ''),
            'iat' => time(),
            'exp' => time() + $ttl,
            'jti' => bin2hex(random_bytes(8)),
        ]);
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

    public static function customer(): ?array
    {
        if (self::$cachedCustomer !== null) {
            return self::$cachedCustomer;
        }

        $bearer = self::getBearerToken();
        if ($bearer !== null) {
            $payload = self::verifySignedPayload($bearer);
            if ($payload !== null && (int) ($payload['exp'] ?? 0) >= time()) {
                self::$cachedCustomer = [
                    'id' => (int) $payload['cid'],
                    'email' => (string) ($payload['email'] ?? ''),
                    'phone' => (string) ($payload['phone'] ?? ''),
                    'auth_via' => 'bearer',
                ];
                return self::$cachedCustomer;
            }
        }

        self::startSession();
        if (isset($_SESSION['b2c_customer']) && is_array($_SESSION['b2c_customer'])) {
            self::$cachedCustomer = $_SESSION['b2c_customer'];
            self::$cachedCustomer['auth_via'] = 'session';
            return self::$cachedCustomer;
        }

        return null;
    }

    public static function id(): ?int
    {
        $c = self::customer();
        return $c !== null ? (int) $c['id'] : null;
    }

    public static function check(): bool
    {
        return self::customer() !== null;
    }

    public static function logout(): void
    {
        self::$cachedCustomer = null;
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
            throw new RuntimeException('Failed to encode B2C auth payload.');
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
        $rem = strlen($data) % 4;
        if ($rem > 0) {
            $data .= str_repeat('=', 4 - $rem);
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
        return (string) ($config['security']['app_key'] ?? 'ksr-guru-ji-b2c-default-key');
    }
}
