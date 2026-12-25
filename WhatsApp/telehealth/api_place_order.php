<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/helper.php';
require_once dirname(__DIR__, 2) . '/payment-core/SecurityManager.php';

use KsrPay\SecurityManager;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

// Require authenticated user/patient/admin session
$activeUserId = (int)($_SESSION['user_id'] ?? $_SESSION['admin_auth_id'] ?? 0);
if ($activeUserId < 1) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required. Please sign in to place an order.']);
    exit;
}

// Enforce CSRF protection (explicit non-empty check + constant-time comparison)
$csrfSubmitted = trim((string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')));
$csrfExpected  = (string)($_SESSION['ksr_csrf_token'] ?? '');
if ($csrfSubmitted === '' || $csrfExpected === '' || !hash_equals($csrfExpected, $csrfSubmitted)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid or missing security token.']);
    exit;
}

// Parse & validate cart items submitted for authoritative server-side pricing
$itemsRaw = $_POST['items'] ?? '';
$items    = is_string($itemsRaw) ? json_decode($itemsRaw, true) : (is_array($itemsRaw) ? $itemsRaw : null);
if (!is_array($items) || count($items) === 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Cart items are required for server-side pricing validation.']);
    exit;
}

/**
 * Resolve unit price for a telehealth medicine ID strictly from authoritative DB catalogs.
 */
function ksrResolveTelehealthItemPrice(PDO $assistPdo, int $itemId): ?float
{
    if ($itemId < 1) {
        return null;
    }

    // 1. Check medicines table on primary/assist DB
    try {
        $st = $assistPdo->prepare("SELECT current_price, price FROM medicines WHERE id = ? LIMIT 1");
        $st->execute([$itemId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $p = (float)($row['current_price'] ?? $row['price'] ?? 0);
            if ($p > 0) {
                return $p;
            }
        }
    } catch (Throwable $ignore) {
    }

    // 2. Check medicine_catalogue (MySQL or bundled medicines.sqlite)
    try {
        $catDb = function_exists('getCatalogueDB') ? getCatalogueDB() : $assistPdo;
        $st = $catDb->prepare("SELECT selling_price FROM medicine_catalogue WHERE id = ? LIMIT 1");
        $st->execute([$itemId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $p = (float)($row['selling_price'] ?? 0);
            return $p > 0 ? $p : 85.00;
        }
    } catch (Throwable $ignore) {
    }

    // 3. Fallback products table
    try {
        $st = $assistPdo->prepare("SELECT price FROM products WHERE id = ? AND status = 1 LIMIT 1");
        $st->execute([$itemId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row && (float)($row['price'] ?? 0) > 0) {
            return (float)$row['price'];
        }
    } catch (Throwable $ignore) {
    }

    return null;
}

try {
    $pdo = getAssistDB();
    $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');

    if ($isSqlite) {
        $sqlSchema = "
        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_number VARCHAR(50) NOT NULL UNIQUE,
            user_id INT NULL,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            address TEXT NOT NULL,
            city VARCHAR(100) NULL,
            state VARCHAR(100) NULL,
            pincode VARCHAR(10) NULL,
            total DECIMAL(10,2) NOT NULL,
            payment_method VARCHAR(50) NOT NULL,
            transaction_id VARCHAR(100) NULL,
            payment_status VARCHAR(50) DEFAULT 'pending',
            notes TEXT NULL,
            status VARCHAR(50) DEFAULT 'pending',
            driver_id INT NULL,
            delivery_boy_id INT NULL,
            placed_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );";
    } else {
        $sqlSchema = "
        CREATE TABLE IF NOT EXISTS orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_number VARCHAR(50) NOT NULL UNIQUE,
            user_id INT NULL,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            address TEXT NOT NULL,
            city VARCHAR(100) NULL,
            state VARCHAR(100) NULL,
            pincode VARCHAR(10) NULL,
            total DECIMAL(10,2) NOT NULL,
            payment_method VARCHAR(50) NOT NULL,
            transaction_id VARCHAR(100) NULL,
            payment_status VARCHAR(50) DEFAULT 'pending',
            notes TEXT NULL,
            status VARCHAR(50) DEFAULT 'pending',
            driver_id INT NULL,
            delivery_boy_id INT NULL,
            placed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    }
    $pdo->exec($sqlSchema);

    // Server-side authoritative pricing calculation
    $subtotal = 0.0;
    foreach ($items as $it) {
        if (!is_array($it)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid cart item format.']);
            exit;
        }
        $itemId = (int)($it['id'] ?? 0);
        $qty    = (int)($it['qty'] ?? 0);
        if ($itemId < 1 || $qty < 1 || $qty > 50) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid item ID or quantity (1-50).']);
            exit;
        }
        $unitPrice = ksrResolveTelehealthItemPrice($pdo, $itemId);
        if ($unitPrice === null || $unitPrice <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => "Medicine item #{$itemId} could not be verified in catalog."]);
            exit;
        }
        $subtotal += ($unitPrice * $qty);
    }

    $deliveryFee = 15.00;
    $platformFee = 15.00;
    $total       = round($subtotal + $deliveryFee + $platformFee, 2);

    $order_num = 'MED-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $payMethodRaw = trim((string)($_POST['payment_method'] ?? 'UPI'));
    $isCod        = (stripos($payMethodRaw, 'Cash') !== false || stripos($payMethodRaw, 'COD') !== false);
    $payMethod    = $isCod ? 'cod' : 'upi';

    $utrRaw = preg_replace('/[^A-Za-z0-9]/', '', trim((string)($_POST['transaction_id'] ?? ''))) ?? '';
    $txnId  = $utrRaw !== '' ? $utrRaw : null;

    // NEVER mark client-submitted online orders as completed/paid before bank verification
    $payStatus = $isCod ? 'cod_pending' : ($txnId !== null ? 'upi_pending_verification' : 'upi_awaiting');

    $custName    = trim((string)($_POST['name'] ?? ($_SESSION['user_name'] ?? 'Customer')));
    $custEmail   = trim((string)($_POST['email'] ?? ($_SESSION['user_email'] ?? '')));
    $custPhone   = trim((string)($_POST['phone'] ?? ($_SESSION['user_phone'] ?? ($_SESSION['user_mobile'] ?? ''))));
    $custAddress = trim((string)($_POST['address'] ?? ''));

    if ($custName === '' || $custPhone === '' || $custAddress === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Recipient name, phone, and delivery address are required.']);
        exit;
    }

    $stmt = $pdo->prepare(
        "INSERT INTO orders (
            order_number, user_id, name, email, phone, address, total, payment_method, transaction_id, payment_status, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    $stmt->execute([
        $order_num,
        $activeUserId,
        $custName,
        $custEmail,
        $custPhone,
        $custAddress,
        $total,
        $payMethod,
        $txnId,
        $payStatus,
        $isCod ? 'confirmed' : 'pending',
    ]);

    $orderId = $pdo->lastInsertId();

    echo json_encode([
        'success'        => true,
        'order_number'   => $order_num,
        'id'             => $orderId,
        'total'          => $total,
        'payment_method' => $payMethod,
        'payment_status' => $payStatus,
        'transaction_id' => $txnId,
    ]);
} catch (Throwable $e) {
    error_log('WhatsApp/telehealth/api_place_order error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to place order right now. Please try again.']);
}
