<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;

/**
 * B2C Coupons, Loyalty Accounts, Loyalty Ledger & Referrals Model
 */
class Promotion extends BaseModel
{
    protected string $table = 'coupons';

    public function findCouponByCode(string $code): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM coupons WHERE code = :code AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([':code' => strtoupper(trim($code))]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function listCoupons(bool $onlyActive = false): array
    {
        $sql = 'SELECT * FROM coupons WHERE deleted_at IS NULL';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY id DESC';
        return $this->db->query($sql)->fetchAll();
    }

    public function createCoupon(array $data): int
    {
        $data['code'] = strtoupper(trim((string) $data['code']));
        return $this->create($data);
    }

    public function incrementCouponUsage(int $couponId): bool
    {
        $stmt = $this->db->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = :id');
        return $stmt->execute([':id' => $couponId]);
    }

    public function getOrCreateLoyaltyAccount(int $customerId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM loyalty_accounts WHERE customer_id = :cid LIMIT 1');
        $stmt->execute([':cid' => $customerId]);
        $acc = $stmt->fetch();

        if ($acc === false) {
            $this->db->prepare(
                'INSERT INTO loyalty_accounts (customer_id, points_balance, lifetime_points, tier)
                 VALUES (:cid, 0, 0, "silver")'
            )->execute([':cid' => $customerId]);

            $stmt->execute([':cid' => $customerId]);
            $acc = $stmt->fetch();
        }

        $acc['transactions'] = $this->getLoyaltyTransactions((int) $acc['id']);
        $acc['referral'] = $this->getOrCreateReferral($customerId);
        return $acc;
    }

    public function getLoyaltyTransactions(int $loyaltyAccountId, int $limit = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM loyalty_transactions WHERE loyalty_account_id = :lid ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue(':lid', $loyaltyAccountId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function addLoyaltyEntry(
        int $customerId,
        string $entryType,
        int $points,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $remarks = null
    ): array {
        $acc = $this->getOrCreateLoyaltyAccount($customerId);
        $accountId = (int) $acc['id'];
        $currentBalance = (int) $acc['points_balance'];
        $lifetime = (int) $acc['lifetime_points'];

        $delta = in_array($entryType, ['redeem', 'expire'], true) ? -abs($points) : abs($points);
        $newBalance = max(0, $currentBalance + $delta);
        $newLifetime = $delta > 0 ? $lifetime + $delta : $lifetime;

        $tier = 'silver';
        if ($newLifetime >= 2000) {
            $tier = 'platinum';
        } elseif ($newLifetime >= 500) {
            $tier = 'gold';
        }

        $this->db->prepare(
            'UPDATE loyalty_accounts
             SET points_balance = :bal, lifetime_points = :life, tier = :tier, updated_at = NOW()
             WHERE id = :id'
        )->execute([
            ':bal' => $newBalance,
            ':life' => $newLifetime,
            ':tier' => $tier,
            ':id' => $accountId,
        ]);

        $this->db->prepare(
            'INSERT INTO loyalty_transactions
                (loyalty_account_id, entry_type, points, balance_after, reference_type, reference_id, remarks, created_at)
             VALUES
                (:lid, :etype, :pts, :bal, :rtype, :rid, :remarks, NOW())'
        )->execute([
            ':lid' => $accountId,
            ':etype' => $entryType,
            ':pts' => $delta,
            ':bal' => $newBalance,
            ':rtype' => $referenceType,
            ':rid' => $referenceId,
            ':remarks' => $remarks,
        ]);

        return $this->getOrCreateLoyaltyAccount($customerId);
    }

    public function getOrCreateReferral(int $customerId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM referrals WHERE referrer_customer_id = :cid ORDER BY id ASC LIMIT 1'
        );
        $stmt->execute([':cid' => $customerId]);
        $row = $stmt->fetch();
        if ($row !== false) {
            return $row;
        }

        $code = 'KSR' . str_pad((string) $customerId, 4, '0', STR_PAD_LEFT) . strtoupper(bin2hex(random_bytes(2)));
        $this->db->prepare(
            'INSERT INTO referrals (referrer_customer_id, referral_code, reward_points, status, created_at)
             VALUES (:cid, :code, 50, "pending", NOW())'
        )->execute([':cid' => $customerId, ':code' => $code]);

        $stmt->execute([':cid' => $customerId]);
        return $stmt->fetch() ?: [];
    }
}
