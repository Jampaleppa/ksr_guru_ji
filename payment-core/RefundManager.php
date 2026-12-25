<?php
declare(strict_types=1);

namespace KsrPay;

/**
 * RefundManager — Full and partial refund lifecycle with atomic transaction & state-machine enforcement.
 */
class RefundManager
{
    private string $lastError = '';

    public function __construct(
        private \PDO        $pdo,
        private AuditLogger $audit,
    ) {}

    public function getLastError(): string
    {
        return $this->lastError;
    }

    /**
     * Get remaining refundable balance in paise for a payment transaction.
     */
    public function getRemainingRefundablePaise(int $paymentTransactionId, int $totalAmountPaise): int
    {
        $sumStmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(amount_paise), 0)
             FROM payment_refunds
             WHERE payment_transaction_id = ?
               AND status IN ('pending', 'approved', 'processing', 'completed')"
        );
        $sumStmt->execute([$paymentTransactionId]);
        $alreadyRefundedPaise = (int)$sumStmt->fetchColumn();

        return max(0, $totalAmountPaise - $alreadyRefundedPaise);
    }

    /**
     * Create a refund request (supports full and multiple partial refunds up to paid amount).
     * Returns new refund_id.
     */
    public function requestRefund(string $paymentId, int $userId, int $amountPaise, string $reason): int
    {
        $this->lastError = '';
        $pStmt = $this->pdo->prepare(
            "SELECT id, order_id, status, amount_paise FROM payment_transactions WHERE payment_id = ? LIMIT 1"
        );
        $pStmt->execute([$paymentId]);
        $payment = $pStmt->fetch(\PDO::FETCH_ASSOC);

        if (!$payment) {
            throw new \InvalidArgumentException("Payment not found: {$paymentId}");
        }

        $status = ksrNormalizePaymentStatus((string)$payment['status']);
        if (!in_array($status, ['success', 'partially_refunded', 'cod_collected', 'refund_failed'], true)) {
            throw new \InvalidArgumentException("Refund only allowed for settled/partially refunded payments. Current: {$payment['status']}");
        }

        $remainingPaise = $this->getRemainingRefundablePaise((int)$payment['id'], (int)$payment['amount_paise']);
        if ($remainingPaise <= 0) {
            throw new \InvalidArgumentException("This payment has already been fully refunded.");
        }

        if ($amountPaise > $remainingPaise || $amountPaise <= 0) {
            $maxInr = number_format($remainingPaise / 100, 2);
            throw new \InvalidArgumentException("Invalid refund amount. Maximum refundable remaining is ₹{$maxInr}.");
        }

        $stmt = $this->pdo->prepare(
            "INSERT INTO payment_refunds
                (payment_transaction_id, order_id, requested_by, amount_paise, reason)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->execute([(int)$payment['id'], (int)$payment['order_id'], $userId, $amountPaise, trim($reason)]);
        $refundId = (int)$this->pdo->lastInsertId();

        $this->audit->log(
            eventType:            'REFUND_REQUESTED',
            paymentTransactionId: (int)$payment['id'],
            orderId:              (int)$payment['order_id'],
            notes:                "Refund #{$refundId} requested for ₹" . number_format($amountPaise / 100, 2) . " (Remaining: ₹" . number_format(($remainingPaise - $amountPaise) / 100, 2) . ")",
            actorType:            'customer',
            actorId:              $userId,
        );

        return $refundId;
    }

    /** Admin approves a pending refund request. */
    public function approveRefund(int $refundId, int $adminId): bool
    {
        $this->lastError = '';
        $nowSql = ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
        $stmt = $this->pdo->prepare(
            "UPDATE payment_refunds SET status = 'approved', approved_by = ?, approved_at = {$nowSql}
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$adminId, $refundId]);
        $ok = $stmt->rowCount() > 0;

        if ($ok) {
            $rStmt = $this->pdo->prepare("SELECT payment_transaction_id, order_id FROM payment_refunds WHERE id = ? LIMIT 1");
            $rStmt->execute([$refundId]);
            $rRow = $rStmt->fetch(\PDO::FETCH_ASSOC);
            $this->audit->log(
                eventType:            'REFUND_APPROVED',
                paymentTransactionId: $rRow ? (int)$rRow['payment_transaction_id'] : null,
                orderId:              $rRow ? (int)$rRow['order_id'] : null,
                notes:                "Refund #{$refundId} approved by admin #{$adminId}",
                actorType:            'admin',
                actorId:              $adminId,
            );
        } else {
            $this->lastError = 'Refund not found or not in pending status.';
        }

        return $ok;
    }

    /** Admin rejects a refund request with a reason. */
    public function rejectRefund(int $refundId, int $adminId, string $rejectionReason = ''): bool
    {
        $this->lastError = '';
        $stmt = $this->pdo->prepare(
            "UPDATE payment_refunds
                SET status = 'failed', failure_reason = ?, approved_by = ?
              WHERE id = ? AND status IN ('pending', 'approved', 'processing')"
        );
        $stmt->execute([trim($rejectionReason) ?: 'Rejected by administrator', $adminId, $refundId]);
        $ok = $stmt->rowCount() > 0;

        if ($ok) {
            $rStmt = $this->pdo->prepare("SELECT payment_transaction_id, order_id FROM payment_refunds WHERE id = ? LIMIT 1");
            $rStmt->execute([$refundId]);
            $rRow = $rStmt->fetch(\PDO::FETCH_ASSOC);
            $this->audit->log(
                eventType:            'REFUND_REJECTED',
                paymentTransactionId: $rRow ? (int)$rRow['payment_transaction_id'] : null,
                orderId:              $rRow ? (int)$rRow['order_id'] : null,
                notes:                "Refund #{$refundId} rejected by admin #{$adminId}. Reason: {$rejectionReason}",
                actorType:            'admin',
                actorId:              $adminId,
            );
        } else {
            $this->lastError = 'Refund not found or cannot be rejected in its current status.';
        }

        return $ok;
    }

    /**
     * Atomically mark a refund as completed (verified money sent back) and enforce
     * central PaymentStateMachine transitions:
     *   (success | cod_collected | partially_refunded) -> refund_pending -> (refunded | partially_refunded)
     *
     * Requires non-empty transfer proof ($providerRefundId or $bankRef).
     */
    public function completeRefund(
        int     $refundId,
        int     $adminId,
        ?string $providerRefundId = null,
        ?string $bankRef          = null
    ): bool {
        $this->lastError = '';
        $provRef  = trim((string)($providerRefundId ?? ''));
        $bankCode = trim((string)($bankRef ?? ''));

        if ($provRef === '' && $bankCode === '') {
            $this->lastError = 'Verified transfer proof (provider_refund_id or bank_ref) is required before completing a refund.';
            return false;
        }

        $nowSql    = ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
        $forUpdate = ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') ? '' : ' FOR UPDATE';
        $startedTx = !$this->pdo->inTransaction();

        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $rStmt = $this->pdo->prepare(
                "SELECT id, payment_transaction_id, order_id, amount_paise, status
                 FROM payment_refunds
                 WHERE id = ? AND status IN ('approved', 'processing')
                 LIMIT 1{$forUpdate}"
            );
            $rStmt->execute([$refundId]);
            $refRow = $rStmt->fetch(\PDO::FETCH_ASSOC);

            if (!$refRow) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $this->lastError = 'Refund not found or not in approved/processing status.';
                return false;
            }

            $ptStmt = $this->pdo->prepare(
                "SELECT id, payment_id, order_id, amount_paise, status
                 FROM payment_transactions
                 WHERE id = ?
                 LIMIT 1{$forUpdate}"
            );
            $ptStmt->execute([(int)$refRow['payment_transaction_id']]);
            $ptRow = $ptStmt->fetch(\PDO::FETCH_ASSOC);

            if (!$ptRow) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $this->lastError = 'Parent payment transaction not found.';
                return false;
            }

            $sumStmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(amount_paise), 0)
                 FROM payment_refunds
                 WHERE payment_transaction_id = ? AND status = 'completed' AND id <> ?"
            );
            $sumStmt->execute([(int)$refRow['payment_transaction_id'], $refundId]);
            $priorRefundedPaise = (int)$sumStmt->fetchColumn();
            $totalRefundedPaise = $priorRefundedPaise + (int)$refRow['amount_paise'];

            if ($totalRefundedPaise > (int)$ptRow['amount_paise']) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $this->lastError = 'Total completed refund amount cannot exceed original paid amount.';
                return false;
            }

            $targetStatus = ($totalRefundedPaise >= (int)$ptRow['amount_paise'])
                ? 'refunded'
                : 'partially_refunded';

            $updStmt = $this->pdo->prepare(
                "UPDATE payment_refunds
                 SET status = 'completed',
                     completed_at = {$nowSql},
                     provider_refund_id = ?,
                     bank_ref = ?,
                     approved_by = COALESCE(approved_by, ?)
                 WHERE id = ? AND status IN ('approved', 'processing')"
            );
            $updStmt->execute([
                $provRef !== '' ? $provRef : null,
                $bankCode !== '' ? $bankCode : null,
                $adminId,
                $refundId,
            ]);
            if ($updStmt->rowCount() < 1) {
                throw new \RuntimeException("Concurrent modification blocked completion of refund #{$refundId}.");
            }

            // Strictly enforce central state machine transitions (throws on failure -> rolls back DB atomically)
            $sm         = new PaymentStateMachine($this->pdo, $this->audit);
            $currStatus = ksrNormalizePaymentStatus((string)$ptRow['status']);
            $proofLabel = $provRef !== '' ? "provider_refund_id={$provRef}" : "bank_ref={$bankCode}";

            if (in_array($currStatus, ['success', 'cod_collected', 'partially_refunded'], true)) {
                if (!$sm->transition((string)$ptRow['payment_id'], 'refund_pending', [
                    'actor_type' => 'admin',
                    'actor_id'   => $adminId,
                    'notes'      => "Refund #{$refundId} transfer queued ({$proofLabel})",
                ])) {
                    throw new \RuntimeException("Illegal state transition {$currStatus} -> refund_pending.");
                }
            }

            if (!$sm->transition((string)$ptRow['payment_id'], $targetStatus, [
                'actor_type' => 'admin',
                'actor_id'   => $adminId,
                'notes'      => "Refund #{$refundId} marked completed ({$proofLabel}, total refunded {$totalRefundedPaise}/{$ptRow['amount_paise']} paise)",
            ])) {
                throw new \RuntimeException("Illegal state transition refund_pending -> {$targetStatus}.");
            }

            $this->audit->log(
                eventType:            'REFUND_COMPLETED',
                paymentTransactionId: (int)$ptRow['id'],
                orderId:              (int)$ptRow['order_id'],
                notes:                "Refund #{$refundId} completed ({$targetStatus}). Proof: {$proofLabel}.",
                actorType:            'admin',
                actorId:              $adminId,
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return true;
        } catch (\Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->lastError = 'Refund completion rolled back: ' . $e->getMessage();
            error_log('RefundManager::completeRefund error: ' . $e->getMessage());
            return false;
        }
    }

    /** All pending refund requests (for admin dashboard). */
    public function getPendingRefunds(): array
    {
        $stmt = $this->pdo->query(
            "SELECT pr.*, o.order_number, u.name AS customer_name, u.phone,
                    pt.payment_id, pt.method
             FROM payment_refunds pr
             LEFT JOIN payment_transactions pt ON pt.id = pr.payment_transaction_id
             LEFT JOIN orders o ON o.id = pr.order_id
             LEFT JOIN users  u ON u.id = pr.requested_by
             WHERE pr.status IN ('pending','approved','processing')
             ORDER BY pr.requested_at ASC"
        );
        return $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
    }
}
