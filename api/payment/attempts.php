<?php
declare(strict_types=1);
// api/payment/attempts.php — Payment attempt history for a given payment_id

header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once dirname(__DIR__, 2) . '/payment-core/bootstrap.php';

use KsrPay\SecurityManager;

if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!SecurityManager::hasSessionUserOrGuestOrder()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required.']);
    exit;
}

$paymentId = trim($_GET['pid'] ?? '');
$userId    = SecurityManager::getActiveUserId();

if ($paymentId === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'pid required.']);
    exit;
}

try {
    // Verify ownership (supports logged-in owner and guest checkout session)
    $ownerStmt = $pdo->prepare(
        "SELECT pt.id, pt.order_id, pt.user_id, o.user_id AS order_user_id
           FROM payment_transactions pt
           JOIN orders o ON o.id = pt.order_id
          WHERE pt.payment_id = ?
          LIMIT 1"
    );
    $ownerStmt->execute([$paymentId]);
    $row = $ownerStmt->fetch(PDO::FETCH_ASSOC);
    $ownsRow = $row && (
        ($userId > 0 && ((int)($row['user_id'] ?? 0) === $userId || (int)($row['order_user_id'] ?? 0) === $userId))
        || SecurityManager::canAccessOrder($pdo, (int)($row['order_id'] ?? 0))
    );
    $ptId = $ownsRow ? (int)$row['id'] : 0;

    if (!$ptId) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Payment not found or access denied.']);
        exit;
    }

    $attStmt = $pdo->prepare(
        "SELECT attempt_number, status, failure_reason, attempted_at
           FROM payment_attempts
          WHERE payment_transaction_id = ?
          ORDER BY attempt_number ASC"
    );
    $attStmt->execute([(int)$ptId]);
    $attempts = $attStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success'    => true,
        'payment_id' => $paymentId,
        'attempts'   => $attempts,
    ]);
} catch (Throwable $e) {
    error_log('api/payment/attempts.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to load attempt history.']);
}
