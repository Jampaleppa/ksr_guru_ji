<?php

declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';

use KsrPay\PaymentStateMachine;
use KsrPay\AuditLogger;
use KsrPay\CodManager;
use KsrPay\SecurityManager;

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Role check: admin/super_admin OR delivery partner
$role = $_SESSION['role'] ?? ($_SESSION['user_role'] ?? '');
$isAdmin = SecurityManager::isAdminSession();
$isDeliverySession = !empty($_SESSION['delivery_boy_id']) || !empty($_SESSION['delivery_id']);
$isAuthorizedActor = $isDeliverySession
    || $isAdmin
    || (!empty($_SESSION['user_id']) && in_array($role, ['admin', 'super_admin', 'delivery', 'delivery_boy', 'delivery_partner'], true));
if (!$isAuthorizedActor) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required.']);
    exit;
}

$sec = new SecurityManager();
if (!$sec->validateCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
    exit;
}

$paymentId            = trim($_POST['payment_id'] ?? '');
$collectedAmountPaise = (int)($_POST['collected_amount_paise'] ?? 0);
$collectionReference  = trim($_POST['collection_reference'] ?? '');
$deliveryOtp          = trim((string)($_POST['delivery_otp'] ?? $_POST['otp'] ?? ''));
$actorId              = (int)($_SESSION['delivery_boy_id'] ?? $_SESSION['delivery_id'] ?? $_SESSION['user_id'] ?? SecurityManager::getActiveUserId());

if ($paymentId === '' || $collectedAmountPaise < 1) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'payment_id and collected_amount_paise are required.']);
    exit;
}

// Verify payment exists, is COD, and join assigned partner on the order
$stmt = $pdo->prepare(
    "SELECT pt.id, pt.order_id, pt.amount_paise, pt.status,
            o.driver_id, o.delivery_boy_id
     FROM payment_transactions pt
     JOIN orders o ON o.id = pt.order_id
     WHERE pt.payment_id = ? AND pt.method = 'cod'
     LIMIT 1"
);
$stmt->execute([$paymentId]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'COD payment not found.']);
    exit;
}

// Lookup collection assignment + delivery OTP record
$collStmt = $pdo->prepare(
    "SELECT * FROM cod_collections WHERE payment_transaction_id = ? LIMIT 1"
);
$collStmt->execute([(int)$payment['id']]);
$coll = $collStmt->fetch(PDO::FETCH_ASSOC);

// Enforce assigned-partner authorization for non-admin callers
if (!$isAdmin) {
    $assignedIds = array_values(array_filter([
        (int)($payment['driver_id'] ?? 0),
        (int)($payment['delivery_boy_id'] ?? 0),
        (int)($coll['delivery_partner_id'] ?? 0),
    ], static fn(int $id): bool => $id > 0));

    if ($actorId < 1 || empty($assignedIds) || !in_array($actorId, $assignedIds, true)) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Access denied — you are not the assigned delivery partner for this COD order.',
        ]);
        exit;
    }

    if (!empty($coll['delivery_partner_id']) && (int)$coll['delivery_partner_id'] !== $actorId) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Access denied — COD collection is assigned to a different delivery partner.',
        ]);
        exit;
    }
}

if ($collectedAmountPaise !== (int)$payment['amount_paise']) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Collected amount does not match order amount. Expected: ' . $payment['amount_paise'] . ' paise.',
    ]);
    exit;
}

if (!$coll) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'COD collection assignment and delivery OTP record must exist before confirmation.',
    ]);
    exit;
}

if ($deliveryOtp === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Customer 4-digit delivery OTP is required to confirm COD collection.',
    ]);
    exit;
}

$startedTx = !$pdo->inTransaction();
if ($startedTx) {
    $pdo->beginTransaction();
}

try {
    $codMgr = new CodManager($pdo);
    $colRes = $codMgr->recordCollection(
        (int)$coll['id'],
        $collectedAmountPaise,
        $deliveryOtp,
        $actorId,
        $collectionReference,
        $isAdmin
    );
    if (empty($colRes['success'])) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => $colRes['message'] ?? 'Customer delivery OTP verification failed.',
        ]);
        exit;
    }

    $sm = new PaymentStateMachine($pdo, new AuditLogger($pdo));
    $ok = $sm->transition($paymentId, 'cod_collected', [
        'actor_type'           => $isAdmin ? 'admin' : 'system',
        'actor_id'             => $actorId,
        'collected_amount'     => $collectedAmountPaise,
        'collected_by'         => $actorId,
        'collection_reference' => $collectionReference,
        'notes'                => "COD collected with OTP verification (collection #{$coll['id']}). Ref: {$collectionReference}",
    ]);

    if (!$ok) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Could not confirm collection. Payment may already be in a terminal state.']);
        exit;
    }

    if ($startedTx) {
        $pdo->commit();
    }

    echo json_encode([
        'success'           => true,
        'collection_id'     => (int)$coll['id'],
        'collection_status' => $colRes['status'] ?? 'cod_collected',
        'handover_pending'  => true,
        'message'           => 'Cash collection and customer OTP verified successfully; pending finance handover.',
    ]);
} catch (\Throwable $e) {
    if ($startedTx && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('COD confirm_collection error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error. Please try again.']);
}
