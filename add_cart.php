<?php
// ============================================================
// add_cart.php - Add product to cart (AJAX + fallback)
// ============================================================
ob_start();
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/cart_service.php';

ksrEnsureSessionStarted();
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Redirect URL (for non-AJAX requests) — must be a local relative path
$redirectRaw = $_POST['redirect'] ?? ($_GET['redirect'] ?? null);
$redirectUrl = ($redirectRaw && preg_match('#^/[^/]#', (string)$redirectRaw)) ? (string)$redirectRaw : null;

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
$acceptHeader = $_SERVER['HTTP_ACCEPT'] ?? '';
$secFetchMode = $_SERVER['HTTP_SEC_FETCH_MODE'] ?? '';

$wantsJson = $isAjax
    || strpos($acceptHeader, 'application/json') !== false
    || $secFetchMode === 'cors'
    || (empty($redirectUrl) && !empty($_POST));

// Enforce CSRF when a token is provided by client/form (non-breaking migration while frontends roll out token headers)
$submittedCsrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
$csrfInvalid = ($submittedCsrf !== null && $submittedCsrf !== '' && !ksrVerifyCsrfToken((string)$submittedCsrf));

$result = null;
$error = null;

if ($csrfInvalid) {
    $error = 'Security token expired. Please refresh the page and try again.';
    $httpStatus = 419;
} else {
    $pdo = null;
    try {
        $pdo = getDBConnection();
    } catch (Throwable $e) {
        $pdo = null;
    }

    if (!$pdo) {
        $error = 'Service temporarily unavailable. Please try again.';
        $httpStatus = 503;
    } else {
        $input = [
            'id'              => $_POST['id'] ?? ($_POST['product_id'] ?? ($_GET['id'] ?? ($_GET['product_id'] ?? ''))),
            'qty'             => $_POST['qty'] ?? ($_POST['quantity'] ?? ($_GET['qty'] ?? ($_GET['quantity'] ?? 1))),
            'variant'         => $_POST['variant'] ?? ($_GET['variant'] ?? null),
            'name'            => $_POST['name'] ?? ($_GET['name'] ?? ''),
            'kn'              => $_POST['kn'] ?? ($_GET['kn'] ?? ''),
            'image'           => $_POST['image'] ?? ($_GET['image'] ?? ''),
            'price'           => $_POST['price'] ?? ($_POST['custom_price'] ?? ($_GET['price'] ?? 0)),
            'store'           => $_POST['store'] ?? ($_POST['storeName'] ?? ($_POST['sourceKey'] ?? ($_GET['store'] ?? ''))),
            'idempotency_key' => $_POST['idempotency_key'] ?? ($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ''),
        ];
        $result = ksrCartAddItem($pdo, $input);
        if (empty($result['success'])) {
            $error = (string)($result['error'] ?? 'Could not add product to cart.');
            $httpStatus = (int)($result['http_status'] ?? 409);
        }
    }
}

if ($wantsJson) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    if ($error !== null) {
        http_response_code($httpStatus ?? 400);
        $errPayload = [
            'success'    => false,
            'error'      => $error,
            'csrf_token' => ksrCsrfToken(),
        ];
        if (is_array($result)) {
            if (isset($result['reason_code'])) {
                $errPayload['reason_code'] = $result['reason_code'];
            }
            if (isset($result['available_stock'])) {
                $errPayload['available_stock'] = $result['available_stock'];
            }
            if (isset($result['unavailable_items'])) {
                $errPayload['unavailable_items'] = $result['unavailable_items'];
            }
        }
        echo json_encode($errPayload, JSON_UNESCAPED_UNICODE);
    } else {
        unset($result['http_status']);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($redirectUrl) {
    $redirect = $redirectUrl;
} elseif (!empty($_SERVER['HTTP_REFERER'])) {
    $redirect = $_SERVER['HTTP_REFERER'];
} else {
    $redirect = 'index.php';
}

$sep = strpos($redirect, '?') === false ? '?' : '&';
if ($error !== null) {
    $redirect .= $sep . 'cart_error=' . urlencode($error);
} else {
    $redirect .= $sep . 'cart_success=1';
}

header('Location: ' . $redirect);
exit;
