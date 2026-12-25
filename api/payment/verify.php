<?php
declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';

use KsrPay\ReconciliationManager;
use KsrPay\PaymentStateMachine;
use KsrPay\AuditLogger;
use KsrPay\SecurityManager;

header('Content-Type: application/json');

SecurityManager::requireAdminApi();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'POST required.']); exit;
}

$sec = new SecurityManager();
if (!$sec->validateCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']); exit;
}

$paymentId      = trim($_POST['payment_id']     ?? '');
$bankCreditId   = (int)($_POST['bank_credit_id'] ?? 0);
$notes          = trim($_POST['notes']           ?? '');
$allowMismatch  = in_array(strtolower(trim((string)($_POST['allow_mismatch'] ?? ''))), ['1', 'true', 'yes'], true);
$overrideReason = trim((string)($_POST['override_reason'] ?? ''));
$adminId        = SecurityManager::getActiveUserId();

if ($paymentId === '' || $bankCreditId < 1) {
    echo json_encode(['success' => false, 'error' => 'payment_id and bank_credit_id required.']); exit;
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
    $recon = new ReconciliationManager($pdo, new AuditLogger($pdo));
    $sm    = new PaymentStateMachine($pdo, new AuditLogger($pdo));

    $pdo->beginTransaction();

    $matched = $recon->matchCredit($bankCreditId, $paymentId, $adminId, $notes, $allowMismatch, $overrideReason);
    if (!$matched) {
        $pdo->rollBack();
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'error'   => $recon->getLastError() ?: 'Matching failed — credit may already be matched.',
        ]); exit;
    }

    $transitionNotes = $allowMismatch
        ? "Verified via manual exception override ({$overrideReason}). Bank credit #{$bankCreditId}. {$notes}"
        : "Verified via API. Bank credit #{$bankCreditId}. {$notes}";

    $ok = $sm->transition($paymentId, 'success', [
        'actor_type'           => 'admin',
        'actor_id'             => $adminId,
        'verification_source'  => $allowMismatch ? 'admin_mismatch_override' : 'admin_manual',
        'verified_by_admin_id' => $adminId,
        'notes'                => $transitionNotes,
    ]);

    if (!$ok) {
        $pdo->rollBack();
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'State transition failed.']); exit;
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Payment verified and marked as success.']);
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('api/payment/verify error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error.']);
}

