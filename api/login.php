<?php
declare(strict_types=1);

// ============================================================
// api/login.php - Delivery Boy Login API (JSON)
// ============================================================
require_once __DIR__ . '/../payment-core/SecurityManager.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$sec = new \KsrPay\SecurityManager();
$sec->sendCORSHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
} elseif (file_exists(__DIR__ . '/../config.php')) {
    require_once __DIR__ . '/../config.php';
}

try {
    $pdo = getDBConnection();
} catch (Throwable $e) {
    error_log('api/login DB connect error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Service temporarily unavailable.',
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.']);
    exit;
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
if (!$sec->rateLimitCheck('api_delivery_login_' . md5((string) $ip), 5, 900)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many failed attempts. Please wait 15 minutes.',
    ]);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $email    = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
} else {
    $email    = trim((string) ($input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');
}

if ($email === '' || $password === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Email and password are required.']);
    exit;
}

try {
    $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
    $cols = $isSqlite
        ? $pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_COLUMN, 1)
        : $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN, 0);

    $passCol = in_array('password_hash', $cols, true) ? 'password_hash' : 'password';
    $zoneSel = in_array('delivery_zone', $cols, true) ? 'delivery_zone' : "'' AS delivery_zone";

    $stmt = $pdo->prepare(
        "SELECT id, name, email, {$passCol} AS pw_hash, {$zoneSel}, role
         FROM users
         WHERE email = ? AND role IN ('delivery', 'delivery_boy')
         LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || empty($user['pw_hash']) || !password_verify($password, (string) $user['pw_hash'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Invalid credentials.']);
        exit;
    }

    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();
    }
    if (!headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['delivery_boy_id']    = (int) $user['id'];
    $_SESSION['delivery_boy_name']  = (string) $user['name'];
    $_SESSION['delivery_boy_email'] = (string) $user['email'];
    $_SESSION['delivery_boy_zone']  = (string) ($user['delivery_zone'] ?? '');
    $_SESSION['user_id']            = (int) $user['id'];
    $_SESSION['user_role']          = (string) $user['role'];
    $_SESSION['role']               = (string) $user['role'];
    $_SESSION['user_name']          = (string) $user['name'];

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Login successful.',
        'user'    => [
            'id'            => (int) $user['id'],
            'name'          => $user['name'],
            'email'         => $user['email'],
            'delivery_zone' => $user['delivery_zone'] ?? '',
        ],
    ]);
} catch (Throwable $e) {
    error_log('api/login query error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Authentication service error.']);
}
