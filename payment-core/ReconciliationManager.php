<?php
declare(strict_types=1);

namespace KsrPay;

/**
 * ReconciliationManager — bank credit matching and import.
 */
class ReconciliationManager
{
    public function __construct(
        private \PDO        $pdo,
        private AuditLogger $audit
    ) {}

    /**
     * Match a bank credit to a payment transaction.
     * Sets bank_credits.match_status = 'matched' and inserts reconciliation record.
     * Does NOT transition payment status — caller (via PaymentStateMachine) does that.
     */
    private string $lastError = '';

    public function getLastError(): string
    {
        return $this->lastError;
    }

    /**
     * Match an unmatched bank credit to a payment.
     *
     * Rejects amount mismatches by default. A mismatch can ONLY be recorded as
     * 'manual_override' when $allowMismatchOverride is true AND a documented
     * exception reason (>= 15 characters) is provided by an authorized super_admin.
     */
    public function matchCredit(
        int    $bankCreditId,
        string $paymentId,
        int    $adminId,
        string $notes = '',
        bool   $allowMismatchOverride = false,
        string $overrideReason = ''
    ): bool {
        $this->lastError = '';

        // Verify credit exists and is unmatched
        $cStmt = $this->pdo->prepare(
            "SELECT * FROM payment_bank_credits WHERE id = ? AND match_status = 'unmatched' LIMIT 1"
        );
        $cStmt->execute([$bankCreditId]);
        $credit = $cStmt->fetch(\PDO::FETCH_ASSOC);

        if (!$credit) {
            $this->lastError = 'Bank credit not found or already matched.';
            return false;
        }

        // Verify payment exists
        $pStmt = $this->pdo->prepare(
            "SELECT id, order_id, amount_paise FROM payment_transactions WHERE payment_id = ? LIMIT 1"
        );
        $pStmt->execute([$paymentId]);
        $payment = $pStmt->fetch(\PDO::FETCH_ASSOC);

        if (!$payment) {
            $this->lastError = 'Payment transaction not found.';
            return false;
        }

        $creditAmount   = (int)$credit['amount_paise'];
        $expectedAmount = (int)$payment['amount_paise'];
        $reasonClean    = trim($overrideReason);

        if ($creditAmount !== $expectedAmount) {
            if (!$allowMismatchOverride || mb_strlen($reasonClean) < 15) {
                $this->lastError = sprintf(
                    'Amount mismatch rejected: bank credit is ₹%s (%d paise), payment requires ₹%s (%d paise).',
                    number_format($creditAmount / 100, 2),
                    $creditAmount,
                    number_format($expectedAmount / 100, 2),
                    $expectedAmount
                );
                $this->audit->log(
                    eventType:            'BANK_CREDIT_MISMATCH_REJECTED',
                    paymentTransactionId: (int)$payment['id'],
                    orderId:              (int)$payment['order_id'],
                    notes:                $this->lastError . ($notes !== '' ? " Notes: {$notes}" : ''),
                    actorType:            'admin',
                    actorId:              $adminId,
                );
                return false;
            }
            $outcome   = 'manual_override';
            $auditNote = sprintf(
                '[AUTHORIZED MISMATCH OVERRIDE] Bank credit: %d paise vs expected: %d paise. Reason: %s%s',
                $creditAmount,
                $expectedAmount,
                $reasonClean,
                $notes !== '' ? " | Notes: {$notes}" : ''
            );
        } else {
            $outcome   = 'matched';
            $auditNote = trim($notes) !== ''
                ? trim($notes)
                : "Bank credit #{$bankCreditId} matched ({$creditAmount} paise)";
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            // Update bank credit only while still unmatched
            $upd = $this->pdo->prepare(
                "UPDATE payment_bank_credits
                 SET matched_payment_id = ?, match_status = 'matched'
                 WHERE id = ? AND match_status = 'unmatched'"
            );
            $upd->execute([$payment['id'], $bankCreditId]);
            if ($upd->rowCount() < 1) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $this->lastError = 'Bank credit was already matched concurrently.';
                return false;
            }

            // Insert reconciliation record
            $this->pdo->prepare(
                "INSERT INTO payment_reconciliations
                    (payment_transaction_id, bank_credit_id, reconciled_by, outcome, notes)
                 VALUES (?, ?, ?, ?, ?)"
            )->execute([$payment['id'], $bankCreditId, $adminId, $outcome, $auditNote]);

            // Update payment.bank_confirmed_ref from bank credit's bank_ref
            $this->pdo->prepare(
                "UPDATE payment_transactions SET bank_confirmed_ref = ? WHERE payment_id = ?"
            )->execute([$credit['bank_ref'], $paymentId]);

            $this->audit->log(
                eventType:            $outcome === 'manual_override' ? 'BANK_CREDIT_MANUAL_OVERRIDE' : 'BANK_CREDIT_MATCHED',
                paymentTransactionId: (int)$payment['id'],
                orderId:              (int)$payment['order_id'],
                notes:                "Bank credit #{$bankCreditId} matched. Outcome: {$outcome}. {$auditNote}",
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
            $this->lastError = 'Reconciliation failed: ' . $e->getMessage();
            error_log('ReconciliationManager::matchCredit error: ' . $e->getMessage());
            return false;
        }
    }

    /** Fetch all unmatched bank credits. */
    public function getPendingCredits(?int $limit = null): array
    {
        $sql = "SELECT * FROM payment_bank_credits WHERE match_status = 'unmatched' ORDER BY credit_date DESC, id DESC";
        if ($limit !== null && $limit > 0) {
            $sql .= " LIMIT " . (int)$limit;
        }
        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Fetch UPI & Bank Transfer payments awaiting admin verification. */
    public function getPendingPayments(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pt.*, o.order_number, u.name AS customer_name, u.phone
             FROM payment_transactions pt
             LEFT JOIN orders o ON o.id = pt.order_id
             LEFT JOIN users  u ON u.id = pt.user_id
             WHERE pt.status IN ('upi_awaiting','upi_pending_verification')
               AND pt.method IN ('upi', 'bank_transfer')
             ORDER BY pt.created_at ASC"
        );
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Import a bank credit row (manual entry by admin).
     * Returns the new bank_credit_id.
     */
    public function importCredit(array $data, int $adminId): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO payment_bank_credits
                (credit_date, bank_ref, utr, narration, amount_paise, imported_by, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $data['credit_date'],
            $data['bank_ref'],
            $data['utr']       ?? null,
            $data['narration'] ?? null,
            (int)$data['amount_paise'],
            $adminId,
            $data['notes']     ?? null,
        ]);
        return (int)$this->pdo->lastInsertId();
    }
}

