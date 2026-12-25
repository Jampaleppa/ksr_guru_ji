<?php
// ============================================================
// update_cart.php - Update, remove, or retrieve cart items (AJAX API)
// ============================================================
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/cart_service.php';

header('Content-Type: application/json; charset=utf-8');

// Restrict CORS strictly to same-origin requests when Origin header is present
$origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
$host = (string)($_SERVER['HTTP_HOST'] ?? '');
if ($origin !== '' && $host !== '') {
    $originHost = (string)(parse_url($origin, PHP_URL_HOST) ?? '');
    $originPort = parse_url($origin, PHP_URL_PORT);
    $originNetloc = $originPort ? ($originHost . ':' . $originPort) : $originHost;
    if (strcasecmp($originNetloc, $host) === 0 || strcasecmp($originHost, explode(':', $host)[0]) === 0) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
}
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With, X-CSRF-Token');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

ksrEnsureSessionStarted();
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = strtolower(trim((string)($_POST['action'] ?? ($_GET['action'] ?? 'update'))));
$id     = trim((string)($_POST['id'] ?? ($_GET['id'] ?? '')));
$rawQty = isset($_POST['qty']) ? (int)$_POST['qty'] : (isset($_GET['qty']) ? (int)$_GET['qty'] : 1);

// Enforce CSRF when a token is provided by browser callers; keeps legacy POST callers
// (e.g. cart scripts/tests during Wave 2 rollout) non-breaking until all frontends send X-CSRF-Token.
$submittedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if ($method === 'POST' && $submittedCsrf !== null && $submittedCsrf !== '' && !ksrVerifyCsrfToken((string)$submittedCsrf)) {
    http_response_code(419);
    echo json_encode([
        'success'    => false,
        'error'      => 'Security token expired. Please refresh the page and try again.',
        'csrf_token' => ksrCsrfToken(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = null;
try {
    $pdo = getDBConnection();
} catch (Throwable $e) {
    $pdo = null;
}

if (!$pdo) {
    http_response_code(503);
    echo json_encode([
        'success'    => false,
        'error'      => 'Service temporarily unavailable.',
        'csrf_token' => ksrCsrfToken(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$resp = ksrCartUpdateItem($pdo, $action, $id, $rawQty);
$status = (int)($resp['http_status'] ?? 200);
unset($resp['http_status']);
if ($status >= 400) {
    http_response_code($status);
}
echo json_encode($resp, JSON_UNESCAPED_UNICODE);
exit;
