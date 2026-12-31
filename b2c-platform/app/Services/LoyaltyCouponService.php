<?php
declare(strict_types=1);

namespace B2C\Services;

use B2C\Helpers\AuditLog;
use B2C\Models\Promotion;
use InvalidArgumentException;
use RuntimeException;

/**
 * B2C Coupon Eligibility & Loyalty Points Ledger Service
 */
final class LoyaltyCouponService
{
    private Promotion $promotionModel;

    public function __construct(?Promotion $promotionModel = null)
    {
        $this->promotionModel = $promotionModel ?? new Promotion();
    }

    /**
     * Evaluate coupon eligibility against a coupon record and order subtotal.
     */
    public function evaluateCoupon(array $coupon, float $subtotal, ?int $nowTs = null): array
    {
        $now = $nowTs ?? time();

        if (empty($coupon['is_active']) || !empty($coupon['deleted_at'])) {
            return ['valid' => false, 'reason' => 'Coupon is inactive.', 'discount_amount' => 0.0];
        }
        if (!empty($coupon['valid_from']) && strtotime((string) $coupon['valid_from']) > $now) {
            return ['valid' => false, 'reason' => 'Coupon is not active yet.', 'discount_amount' => 0.0];
        }
        if (!empty($coupon['valid_to']) && strtotime((string) $coupon['valid_to']) < $now) {
            return ['valid' => false, 'reason' => 'Coupon has expired.', 'discount_amount' => 0.0];
        }
        if (!empty($coupon['usage_limit']) && (int) ($coupon['used_count'] ?? 0) >= (int) $coupon['usage_limit']) {
            return ['valid' => false, 'reason' => 'Coupon usage limit reached.', 'discount_amount' => 0.0];
        }

        $minOrder = (float) ($coupon['min_order_amount'] ?? 0);
        if ($subtotal < $minOrder) {
            return [
                'valid' => false,
                'reason' => "Minimum order amount of INR {$minOrder} required.",
                'discount_amount' => 0.0,
            ];
        }

        $type = (string) ($coupon['discount_type'] ?? 'flat');
        $val = (float) ($coupon['discount_value'] ?? 0);

        if ($type === 'percent') {
            $discount = round($subtotal * ($val / 100), 2);
            if (!empty($coupon['max_discount'])) {
                $discount = min($discount, (float) $coupon['max_discount']);
            }
        } else {
            $discount = round($val, 2);
        }

        $discount = round(min($subtotal, max(0.0, $discount)), 2);

        return [
            'valid' => true,
            'code' => (string) ($coupon['code'] ?? ''),
            'discount_type' => $type,
            'discount_amount' => $discount,
            'final_subtotal' => round(max(0.0, $subtotal - $discount), 2),
        ];
    }

    public function applyCoupon(string $code, float $subtotal): array
    {
        $cleanCode = strtoupper(trim($code));
        if ($cleanCode === '') {
            throw new InvalidArgumentException('Coupon code is required.');
        }

        $coupon = $this->promotionModel->findCouponByCode($cleanCode);
        if ($coupon === null) {
            throw new RuntimeException('Invalid coupon code.');
        }

        $eval = $this->evaluateCoupon($coupon, $subtotal);
        if (!$eval['valid']) {
            throw new RuntimeException((string) $eval['reason']);
        }

        $eval['coupon'] = $coupon;
        return $eval;
    }

    public function earnPointsForOrder(int $customerId, int $orderId, float $orderTotal): array
    {
        // 1 point per INR 100 spent (minimum 1 point for orders >= 50)
        $points = (int) floor($orderTotal / 100);
        if ($points <= 0 && $orderTotal >= 50) {
            $points = 1;
        }
        if ($points <= 0) {
            return $this->promotionModel->getOrCreateLoyaltyAccount($customerId);
        }

        $acc = $this->promotionModel->addLoyaltyEntry(
            $customerId,
            'earn',
            $points,
            'order',
            $orderId,
            "Earned {$points} pts on order #{$orderId}"
        );

        AuditLog::record($customerId, 'loyalty.points_earned', 'loyalty_account', (int) $acc['id'], null, [
            'order_id' => $orderId,
            'points' => $points,
            'balance_after' => $acc['points_balance'] ?? null,
        ]);

        return $acc;
    }

    public function redeemPoints(int $customerId, int $points, ?int $orderId = null): array
    {
        if ($points <= 0) {
            throw new InvalidArgumentException('Redeem points must be positive.');
        }

        $acc = $this->promotionModel->addLoyaltyEntry(
            $customerId,
            'redeem',
            $points,
            $orderId ? 'order' : null,
            $orderId,
            "Redeemed {$points} loyalty pts"
        );

        AuditLog::record($customerId, 'loyalty.points_redeemed', 'loyalty_account', (int) $acc['id'], null, [
            'order_id' => $orderId,
            'points' => $points,
            'balance_after' => $acc['points_balance'] ?? null,
        ]);

        return $acc;
    }
}
