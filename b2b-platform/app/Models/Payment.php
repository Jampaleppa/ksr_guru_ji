<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Payments, Gateway Transactions, B2B Credit Accounts, Credit Ledger & Refunds Model
 */
class Payment extends BaseModel
{
    protected string $table = 'payments';
    protected bool $softDelete = false;

    public function generatePaymentNumber(): string
    {
        return 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function generateRefundNumber(): string
    {
        return 'REF-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function createPayment(array $paymentData, ?array $txData = null): int
    {
        if (empty($paymentData['payment_number'])) {
            $paymentData['payment_number'] = $this->generatePaymentNumber();
        }

        $paymentId = $this->create($paymentData);

        if ($txData !== null) {
            $stmt = $this->db->prepare(
                'INSERT INTO payment_transactions
                    (payment_id, gateway_name, gateway_order_id, gateway_payment_id, gateway_signature, amount, status, raw_response, created_at)
                 VALUES
                    (:payment_id, :gateway_name, :gateway_order_id, :gateway_payment_id, :gateway_signature, :amount, :status, :raw_response, NOW())'
            );
            $stmt->execute([
                ':payment_id' => $paymentId,
                ':gateway_name' => (string) ($txData['gateway_name'] ?? 'manual'),
                ':gateway_order_id' => $txData['gateway_order_id'] ?? null,
                ':gateway_payment_id' => $txData['gateway_payment_id'] ?? null,
                ':gateway_signature' => $txData['gateway_signature'] ?? null,
                ':amount' => (float) ($txData['amount'] ?? $paymentData['amount']),
                ':status' => (string) ($txData['status'] ?? 'success'),
                ':raw_response' => isset($txData['raw_response']) ? json_encode($txData['raw_response'], JSON_UNESCAPED_UNICODE) : null,
            ]);
        }

        return $paymentId;
    }

    public function findWithDetails(int $paymentId): ?array
    {
        $sql = 'SELECT p.*, po.po_number, bp.trade_name AS payer_name
                FROM payments p
                INNER JOIN purchase_orders po ON po.id = p.purchase_order_id
                INNER JOIN business_profiles bp ON bp.id = p.payer_business_id
                WHERE p.id = :id
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $paymentId]);
        $payment = $stmt->fetch();
        if ($payment === false) {
            return null;
        }

        $txStmt = $this->db->prepare('SELECT * FROM payment_transactions WHERE payment_id = :pid ORDER BY id DESC');
        $txStmt->execute([':pid' => $paymentId]);
        $payment['transactions'] = $txStmt->fetchAll();

        $refStmt = $this->db->prepare('SELECT * FROM refunds WHERE payment_id = :pid ORDER BY id DESC');
        $refStmt->execute([':pid' => $paymentId]);
        $payment['refunds'] = $refStmt->fetchAll();

        return $payment;
    }

    public function getCreditAccount(int $businessId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM credit_accounts WHERE business_id = :bid AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([':bid' => $businessId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $row['used_credit'] = max(0.0, round((float) $row['credit_limit'] - (float) $row['available_credit'], 2));
        $row['ledger'] = $this->getCreditLedger((int) $row['id']);
        return $row;
    }

    public function getCreditAccountForUpdate(int $businessId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM credit_accounts WHERE business_id = :bid AND deleted_at IS NULL LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':bid' => $businessId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function updateAvailableCredit(int $creditAccountId, float $newAvailableCredit): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE credit_accounts SET available_credit = :avail, updated_at = NOW() WHERE id = :id'
        );
        return $stmt->execute([
            ':avail' => round($newAvailableCredit, 2),
            ':id' => $creditAccountId,
        ]);
    }

    public function addCreditLedgerEntry(
        int $creditAccountId,
        string $entryType,
        float $amount,
        float $balanceAfter,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $remarks = null
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO credit_ledger
                (credit_account_id, entry_type, amount, balance_after, reference_type, reference_id, remarks, created_at)
             VALUES
                (:ca_id, :entry_type, :amount, :balance_after, :ref_type, :ref_id, :remarks, NOW())'
        );
        $stmt->execute([
            ':ca_id' => $creditAccountId,
            ':entry_type' => $entryType,
            ':amount' => round($amount, 2),
            ':balance_after' => round($balanceAfter, 2),
            ':ref_type' => $referenceType,
            ':ref_id' => $referenceId,
            ':remarks' => $remarks,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function getCreditLedger(int $creditAccountId, int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM credit_ledger WHERE credit_account_id = :ca_id ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue(':ca_id', $creditAccountId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listCreditAccounts(int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->db->query('SELECT COUNT(*) FROM credit_accounts WHERE deleted_at IS NULL')->fetchColumn();

        $stmt = $this->db->prepare(
            'SELECT ca.*, bp.trade_name AS business_name, bp.gstin
             FROM credit_accounts ca
             INNER JOIN business_profiles bp ON bp.id = ca.business_id
             WHERE ca.deleted_at IS NULL
             ORDER BY ca.id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function createRefund(int $paymentId, float $amount, string $reason): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO refunds (refund_number, payment_id, amount, reason, status, created_at)
             VALUES (:rnum, :pid, :amt, :reason, "requested", NOW())'
        );
        $stmt->execute([
            ':rnum' => $this->generateRefundNumber(),
            ':pid' => $paymentId,
            ':amt' => round($amount, 2),
            ':reason' => $reason,
        ]);
        return (int) $this->db->lastInsertId();
    }
}
