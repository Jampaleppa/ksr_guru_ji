<?php
declare(strict_types=1);

require_once __DIR__ . '/../../payment-core/bootstrap.php';

use KsrPay\RefundManager;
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

$refundId         = (int)($_POST['refund_id']          ?? 0);
$action           = trim($_POST['action']              ?? '');
$providerRefundId = trim($_POST['provider_refund_id']  ?? '');
$bankRef          = trim($_POST['bank_ref']            ?? '');
$reason           = trim($_POST['reason'] ?? ($_POST['rejection_reason'] ?? ''));
$adminId          = SecurityManager::getActiveUserId();

if ($refundId < 1 || !in_array($action, ['approve', 'complete', 'reject'], true)) {
    echo json_encode(['success' => false, 'error' => 'refund_id and valid action (approve|complete|reject) required.']); exit;
}

if ($action === 'complete' && $providerRefundId === '' && $bankRef === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'error'   => 'Transfer reference (provider_refund_id or bank_ref) is required before marking a refund completed.',
    ]); exit;
}

try {
    $refund = new RefundManager($pdo, new AuditLogger($pdo));

    if ($action === 'approve') {
        $ok = $refund->approveRefund($refundId, $adminId);
    } elseif ($action === 'reject') {
        $ok = $refund->rejectRefund($refundId, $adminId, $reason);
    } else {
        $ok = $refund->completeRefund($refundId, $adminId, $providerRefundId ?: null, $bankRef ?: null);
    }

    if (!$ok) {
        http_response_code(422);
    }

    echo json_encode([
        'success' => $ok,
        'message' => $ok ? "Refund {$action}d successfully." : ($refund->getLastError() ?: "Could not {$action} refund. Check status."),
        'error'   => $ok ? null : ($refund->getLastError() ?: "Could not {$action} refund. Check status."),
    ]);
} catch (\Throwable $e) {
    error_log('api/payment/refund error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error.']);
}

