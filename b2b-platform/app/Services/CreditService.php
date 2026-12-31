<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use PDO;
use RuntimeException;

/**
 * B2B Credit Line & Ledger Service
 * Enforces available_credit = credit_limit - used_credit atomically inside DB transactions.
 */
final class CreditService
{
    public function getAccount(int $businessId): ?array
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SELECT * FROM credit_accounts WHERE business_id = :bid AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([':bid' => $businessId]);
        $row = $stmt->fetch();
        return $row !== false ? $this->enrichAccount($row) : null;
    }

    public function getLedger(int $creditAccountId, int $limit = 50): array
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SELECT * FROM credit_ledger WHERE credit_account_id = :cid ORDER BY id DESC LIMIT :lim');
        $stmt->bindValue(':cid', $creditAccountId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function evaluateAvailability(array $account, float $amount): array
    {
        $limit = (float) ($account['credit_limit'] ?? 0);
        $available = (float) ($account['available_credit'] ?? 0);
        $used = max(0.0, round($limit - $available, 2));
        $status = (string) ($account['status'] ?? 'closed');

        return [
            'eligible' => $status === 'active' && $amount > 0 && $available >= $amount,
            'status' => $status,
            'credit_limit' => $limit,
            'used_credit' => $used,
            'available_credit' => $available,
            'requested_amount' => $amount,
        ];
    }

    public function debitCredit(
        int $businessId,
        float $amount,
        string $referenceType,
        int $referenceId,
        string $remarks = ''
    ): array {
        if ($amount <= 0) {
            throw new RuntimeException('Credit debit amount must be positive.');
        }

        return Database::getInstance()->transaction(function (PDO $pdo) use (
            $businessId,
            $amount,
            $referenceType,
            $referenceId,
            $remarks
        ): array {
            $stmt = $pdo->prepare(
                'SELECT * FROM credit_accounts WHERE business_id = :bid AND deleted_at IS NULL LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([':bid' => $businessId]);
            $account = $stmt->fetch();

            if ($account === false) {
                throw new RuntimeException('No credit account found for this business.');
            }
            if (($account['status'] ?? '') !== 'active') {
                throw new RuntimeException('Credit account is not active (status: ' . ($account['status'] ?? 'unknown') . ').');
            }

            $available = (float) $account['available_credit'];
            if ($available < $amount) {
                throw new RuntimeException("Insufficient available credit. Available: {$available}, Required: {$amount}");
            }

            $newBalance = round($available - $amount, 2);
            $upd = $pdo->prepare('UPDATE credit_accounts SET available_credit = :bal, updated_at = NOW() WHERE id = :id');
            $upd->execute([':bal' => $newBalance, ':id' => (int) $account['id']]);

            $led = $pdo->prepare(
                'INSERT INTO credit_ledger
                    (credit_account_id, entry_type, amount, balance_after, reference_type, reference_id, remarks, created_at)
                 VALUES
                    (:cid, "debit", :amt, :bal, :rtype, :rid, :remarks, NOW())'
            );
            $led->execute([
                ':cid' => (int) $account['id'],
                ':amt' => $amount,
                ':bal' => $newBalance,
                ':rtype' => $referenceType,
                ':rid' => $referenceId,
                ':remarks' => $remarks !== '' ? $remarks : "Debit for {$referenceType} #{$referenceId}",
            ]);

            $account['available_credit'] = $newBalance;
            return $this->enrichAccount($account);
        });
    }

    public function creditRepayment(
        int $businessId,
        float $amount,
        string $referenceType,
        int $referenceId,
        string $remarks = ''
    ): array {
        if ($amount <= 0) {
            throw new RuntimeException('Repayment amount must be positive.');
        }

        return Database::getInstance()->transaction(function (PDO $pdo) use (
            $businessId,
            $amount,
            $referenceType,
            $referenceId,
            $remarks
        ): array {
            $stmt = $pdo->prepare(
                'SELECT * FROM credit_accounts WHERE business_id = :bid AND deleted_at IS NULL LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([':bid' => $businessId]);
            $account = $stmt->fetch();

            if ($account === false) {
                throw new RuntimeException('No credit account found for this business.');
            }

            $limit = (float) $account['credit_limit'];
            $available = (float) $account['available_credit'];
            $newBalance = min($limit, round($available + $amount, 2));

            $upd = $pdo->prepare('UPDATE credit_accounts SET available_credit = :bal, updated_at = NOW() WHERE id = :id');
            $upd->execute([':bal' => $newBalance, ':id' => (int) $account['id']]);

            $led = $pdo->prepare(
                'INSERT INTO credit_ledger
                    (credit_account_id, entry_type, amount, balance_after, reference_type, reference_id, remarks, created_at)
                 VALUES
                    (:cid, "credit", :amt, :bal, :rtype, :rid, :remarks, NOW())'
            );
            $led->execute([
                ':cid' => (int) $account['id'],
                ':amt' => $amount,
                ':bal' => $newBalance,
                ':rtype' => $referenceType,
                ':rid' => $referenceId,
                ':remarks' => $remarks !== '' ? $remarks : "Repayment for {$referenceType} #{$referenceId}",
            ]);

            $account['available_credit'] = $newBalance;
            return $this->enrichAccount($account);
        });
    }

    private function enrichAccount(array $account): array
    {
        $limit = (float) ($account['credit_limit'] ?? 0);
        $available = (float) ($account['available_credit'] ?? 0);
        $account['used_credit'] = max(0.0, round($limit - $available, 2));
        return $account;
    }
}
