<?php
declare(strict_types=1);

namespace KsrPay;

/**
 * CodManager — Handles Cash on Delivery lifecycle:
 * eligibility check, delivery OTP generation/verification,
 * customer cash collection tracking, and delivery-partner cash handover.
 */
class CodManager
{
    public const MAX_COD_AMOUNT_PAISE = 200000; // ₹2,000 limit

    private AuditLogger $audit;

    public function __construct(private readonly \PDO $pdo)
    {
        $this->audit = new AuditLogger($pdo);
    }

    /**
     * Check if order is eligible for COD.
     */
    public function isEligible(int $amountPaise): array
    {
        if ($amountPaise <= 0) {
            return ['eligible' => false, 'reason' => 'Invalid order amount.'];
        }

        if ($amountPaise > self::MAX_COD_AMOUNT_PAISE) {
            $maxInr = number_format(self::MAX_COD_AMOUNT_PAISE / 100, 2);
            return [
                'eligible' => false,
                'reason'   => "Cash on Delivery is only available for orders up to ₹{$maxInr}.",
            ];
        }

        return ['eligible' => true, 'reason' => ''];
    }

    /**
     * Generate a 4-digit numeric OTP for delivery confirmation.
     */
    public function generateDeliveryOtp(): string
    {
        return str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Create a COD collection assignment for a payment.
     */
    public function createCollection(int $paymentTransactionId, int $orderId, ?int $deliveryPartnerId, int $expectedAmountPaise): int
    {
        $otp = $this->generateDeliveryOtp();

        $stmt = $this->pdo->prepare(
            "INSERT INTO cod_collections
                (payment_transaction_id, order_id, delivery_partner_id, expected_amount_paise, collection_status, delivery_otp)
             VALUES (?, ?, ?, ?, 'cod_assigned', ?)"
        );
        $stmt->execute([
            $paymentTransactionId,
            $orderId,
            $deliveryPartnerId,
            $expectedAmountPaise,
            $otp,
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Verify delivery OTP and record customer cash collection.
     */
    public function recordCollection(
        int    $codCollectionId,
        int    $collectedAmountPaise,
        string $otp,
        int    $partnerId,
        string $notes = '',
        bool   $allowAdminPartnerOverride = false
    ): array {
        $forUpdate = ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') ? '' : ' FOR UPDATE';
        $stmt = $this->pdo->prepare(
            "SELECT * FROM cod_collections WHERE id = ?{$forUpdate}"
        );
        $stmt->execute([$codCollectionId]);
        $coll = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$coll) {
            return ['success' => false, 'message' => 'Collection record not found.'];
        }

        if (
            !$allowAdminPartnerOverride
            && !empty($coll['delivery_partner_id'])
            && (int)$coll['delivery_partner_id'] !== $partnerId
        ) {
            return ['success' => false, 'message' => 'Delivery partner is not assigned to this COD collection.'];
        }

        if (!empty($coll['otp_verified']) && in_array((string)$coll['collection_status'], ['cod_collected', 'cod_discrepancy'], true)) {
            return ['success' => false, 'message' => 'COD collection has already been confirmed with OTP.'];
        }

        $trimmedOtp = trim($otp);
        if ($trimmedOtp === '' || !hash_equals((string)$coll['delivery_otp'], $trimmedOtp)) {
            return ['success' => false, 'message' => 'Invalid delivery OTP.'];
        }

        $expected = (int)$coll['expected_amount_paise'];
        $discrepancy = $collectedAmountPaise - $expected;
        $status = ($discrepancy === 0) ? 'cod_collected' : 'cod_discrepancy';
        $effectivePartnerId = !empty($coll['delivery_partner_id'])
            ? (int)$coll['delivery_partner_id']
            : ($partnerId > 0 ? $partnerId : null);

        $nowSql = ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
        $upd = $this->pdo->prepare(
            "UPDATE cod_collections
                SET delivery_partner_id    = ?,
                    collected_amount_paise = ?,
                    discrepancy_paise      = ?,
                    collection_status      = ?,
                    otp_verified           = 1,
                    collected_at           = {$nowSql},
                    delivered_at           = {$nowSql},
                    collection_notes       = ?
              WHERE id = ?"
        );
        $upd->execute([
            $effectivePartnerId,
            $collectedAmountPaise,
            $discrepancy,
            $status,
            $notes ?: null,
            $codCollectionId,
        ]);

        // Audit
        $this->audit->log(
            eventType:            'COD_COLLECTION_RECORDED',
            paymentTransactionId: (int)$coll['payment_transaction_id'],
            orderId:              (int)$coll['order_id'],
            actorType:            'system',
            actorId:              $partnerId,
            notes:                "Collected: {$collectedAmountPaise} paise, Expected: {$expected} paise. Discrepancy: {$discrepancy} paise.",
        );

        return [
            'success'     => true,
            'discrepancy' => $discrepancy,
            'status'      => $status,
        ];
    }

    /**
     * Record physical cash handover from delivery partner to finance.
     */
    public function recordHandover(
        int    $codCollectionId,
        int    $partnerId,
        int    $adminId,
        int    $receivedAmountPaise,
        string $notes = ''
    ): array {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM cod_collections WHERE id = ? LIMIT 1"
        );
        $stmt->execute([$codCollectionId]);
        $coll = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$coll) {
            return ['success' => false, 'message' => 'Collection record not found.'];
        }

        if (empty($coll['otp_verified']) || !in_array((string)$coll['collection_status'], ['cod_collected', 'cod_delivered', 'cod_discrepancy'], true)) {
            return ['success' => false, 'message' => 'Cash handover requires an OTP-verified COD collection first.'];
        }

        $dupStmt = $this->pdo->prepare(
            "SELECT id FROM cod_handovers WHERE cod_collection_id = ? AND handover_status IN ('completed','discrepancy') LIMIT 1"
        );
        $dupStmt->execute([$codCollectionId]);
        if ($dupStmt->fetchColumn()) {
            return ['success' => false, 'message' => 'Handover has already been recorded for this COD collection.'];
        }

        $collected = (int)$coll['collected_amount_paise'];
        $discrepancy = $receivedAmountPaise - $collected;
        $status = ($discrepancy === 0) ? 'completed' : 'discrepancy';

        $nowSql = ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite')
            ? "datetime('now')"
            : 'NOW()';

        $ins = $this->pdo->prepare(
            "INSERT INTO cod_handovers
                (cod_collection_id, delivery_partner_id, received_by_admin_id, expected_amount_paise, received_amount_paise, discrepancy_paise, handover_status, handover_notes, handover_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, {$nowSql})"
        );
        $ins->execute([
            $codCollectionId,
            $partnerId,
            $adminId,
            $collected,
            $receivedAmountPaise,
            $discrepancy,
            $status,
            $notes ?: null,
        ]);

        $handoverId = (int)$this->pdo->lastInsertId();

        $this->audit->log(
            eventType:            'COD_HANDOVER_RECORDED',
            paymentTransactionId: (int)$coll['payment_transaction_id'],
            orderId:              (int)$coll['order_id'],
            actorType:            'admin',
            actorId:              $adminId,
            notes:                "Handover #{$handoverId}: Received {$receivedAmountPaise} paise, expected {$collected} paise.",
        );

        return [
            'success'     => true,
            'handover_id' => $handoverId,
            'discrepancy' => $discrepancy,
            'status'      => $status,
        ];
    }
}
