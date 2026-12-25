<?php
declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';

use KsrPay\ReconciliationManager;
use KsrPay\AuditLogger;
use KsrPay\SecurityManager;

header('Content-Type: application/json');

$adminId = SecurityManager::requireAdminApi();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'POST required.']); exit;
}

$sec = new SecurityManager();
if (!$sec->validateCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']); exit;
}

$bankCreditId   = (int)($_POST['bank_credit_id'] ?? 0);
$paymentId      = trim($_POST['payment_id']       ?? '');
$notes          = trim($_POST['notes']            ?? '');
$allowMismatch  = in_array(strtolower(trim((string)($_POST['allow_mismatch'] ?? ''))), ['1', 'true', 'yes'], true);
$overrideReason = trim((string)($_POST['override_reason'] ?? ''));

if ($bankCreditId < 1 || $paymentId === '') {
    echo json_encode(['success' => false, 'error' => 'bank_credit_id and payment_id required.']); exit;
}

if ($allowMismatch) {
    if (!SecurityManager::isSuperAdminSession()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Only super_admin can authorize an amount mismatch exception.']); exit;
    }
    if (mb_strlen($overrideReason) < 15) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'A documented exception reason (minimum 15 characters) is required for manual adjustment.']); exit;
    }
}

try {
    $recon   = new ReconciliationManager($pdo, new AuditLogger($pdo));
    $matched = $recon->matchCredit($bankCreditId, $paymentId, $adminId, $notes, $allowMismatch, $overrideReason);
    if (!$matched) {
        http_response_code(422);
    }

    echo json_encode([
        'success' => $matched,
        'message' => $matched
            ? 'Credit matched to payment. Use verify endpoint to confirm payment.'
            : ($recon->getLastError() ?: 'Matching failed.'),
        'error'   => $matched ? null : ($recon->getLastError() ?: 'Matching failed.'),
    ]);
} catch (\Throwable $e) {
    error_log('api/payment/reconcile error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error.']);
}

