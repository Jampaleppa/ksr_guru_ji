<?php
declare(strict_types=1);

namespace B2C\Services;

use B2C\Helpers\AuditLog;
use B2C\Helpers\Database;
use B2C\Models\Cart;
use PDO;

/**
 * 10-Point Cart Error-Prevention & Server-Side Revalidation Service
 *
 * 1. Rechecks product existence & active status (not soft-deleted).
 * 2. Rechecks shop active status (not soft-deleted).
 * 3. Rechecks seller verification_status === 'approved' & active status.
 * 4. Rechecks variant active status if variant_id is set.
 * 5. Rechecks live inventory (qty_on_hand - qty_reserved >= requested qty).
 * 6. Recalculates unit price server-side from live product/variant price (never trusts browser price).
 * 7. Isolates unavailable items individually with clear reasons while preserving all valid items.
 * 8. Groups valid items by shop/seller with transparent seller_subtotal, platform_fee, delivery_fee, tax, and final_payable.
 * 9. Supports transactional stock reservation during checkout.
 * 10. Logs cart validation failures to audit_logs.
 */
final class CartValidationService
{
    public const PLATFORM_FEE_RATE = 0.01; // 1% transparent platform fee, capped at INR 25 per shop
    public const PLATFORM_FEE_CAP = 25.0;
    public const FREE_DELIVERY_THRESHOLD = 499.0;
    public const STANDARD_DELIVERY_FEE = 29.0;

    private Cart $cartModel;

    public function __construct(?Cart $cartModel = null)
    {
        $this->cartModel = $cartModel ?? new Cart();
    }

    public function validateCart(int $cartId, ?int $customerId = null, ?string $couponCode = null): array
    {
        $rawItems = $this->cartModel->getItemsWithProductState($cartId);
        $evaluation = $this->evaluateItems($rawItems, $couponCode);

        if ($evaluation['unavailable_items'] !== []) {
            AuditLog::record(
                $customerId,
                'cart.validation_partial_failure',
                'cart',
                $cartId,
                null,
                [
                    'unavailable_count' => count($evaluation['unavailable_items']),
                    'valid_count' => count($evaluation['valid_items']),
                    'unavailable_items' => $evaluation['unavailable_items'],
                ]
            );
        }

        return $evaluation;
    }

    /**
     * Pure item-level evaluation (also unit-testable without DB).
     *
     * @param array<int, array<string, mixed>> $rawItems
     */
    public function evaluateItems(array $rawItems, ?string $couponCode = null, ?array $coupon = null): array
    {
        $validItems = [];
        $unavailableItems = [];
        $shopGroupsMap = [];

        foreach ($rawItems as $row) {
            $reason = $this->detectItemIssue($row);
            $requestedQty = max(1, (int) ($row['qty'] ?? 1));
            $availableStock = max(0, (int) ($row['available_stock'] ?? 0));

            if ($reason !== null) {
                $unavailableItems[] = [
                    'cart_item_id' => isset($row['id']) ? (int) $row['id'] : null,
                    'product_id' => (int) ($row['product_id'] ?? 0),
                    'variant_id' => isset($row['variant_id']) ? (int) $row['variant_id'] : null,
                    'name' => (string) ($row['product_name'] ?? 'Unavailable Item'),
                    'requested_qty' => $requestedQty,
                    'available_qty' => $availableStock,
                    'reason' => $reason,
                ];
                continue;
            }

            // Server-side price recalculation (never trust unit_price_snapshot from browser)
            $livePrice = ($row['variant_price'] !== null && (float) $row['variant_price'] > 0)
                ? (float) $row['variant_price']
                : (float) ($row['live_price'] ?? 0);

            $taxRate = (float) ($row['tax_rate'] ?? 0);
            $lineSubtotal = round($livePrice * $requestedQty, 2);
            $lineTax = round($lineSubtotal * ($taxRate / 100), 2);
            $lineTotal = round($lineSubtotal + $lineTax, 2);

            $shopId = (int) $row['shop_id'];
            $sellerId = (int) $row['seller_id'];

            $validItem = [
                'cart_item_id' => isset($row['id']) ? (int) $row['id'] : null,
                'shop_id' => $shopId,
                'seller_id' => $sellerId,
                'shop_name' => (string) ($row['shop_name'] ?? 'Local Shop'),
                'product_id' => (int) $row['product_id'],
                'variant_id' => isset($row['variant_id']) ? (int) $row['variant_id'] : null,
                'variant_name' => $row['variant_name'] ?? null,
                'sku' => (string) ($row['product_sku'] ?? ''),
                'product_name' => (string) $row['product_name'],
                'image_url' => $row['image_url'] ?? null,
                'qty' => $requestedQty,
                'unit_price' => round($livePrice, 2),
                'tax_rate' => $taxRate,
                'tax_amount' => $lineTax,
                'line_subtotal' => $lineSubtotal,
                'line_total' => $lineTotal,
                'available_stock' => $availableStock,
            ];

            $validItems[] = $validItem;

            if (!isset($shopGroupsMap[$shopId])) {
                $shopGroupsMap[$shopId] = [
                    'shop_id' => $shopId,
                    'seller_id' => $sellerId,
                    'shop_name' => (string) ($row['shop_name'] ?? 'Local Shop'),
                    'seller_name' => (string) ($row['seller_name'] ?? ''),
                    'items' => [],
                    'seller_subtotal' => 0.0,
                    'tax_amount' => 0.0,
                    'platform_fee' => 0.0,
                    'delivery_fee' => 0.0,
                    'discount_amount' => 0.0,
                    'final_payable' => 0.0,
                ];
            }

            $shopGroupsMap[$shopId]['items'][] = $validItem;
            $shopGroupsMap[$shopId]['seller_subtotal'] = round($shopGroupsMap[$shopId]['seller_subtotal'] + $lineSubtotal, 2);
            $shopGroupsMap[$shopId]['tax_amount'] = round($shopGroupsMap[$shopId]['tax_amount'] + $lineTax, 2);
        }

        $totalSubtotal = 0.0;
        $totalTax = 0.0;
        $totalPlatformFee = 0.0;
        $totalDeliveryFee = 0.0;

        foreach ($shopGroupsMap as &$group) {
            $sub = $group['seller_subtotal'];
            $pFee = min(self::PLATFORM_FEE_CAP, round($sub * self::PLATFORM_FEE_RATE, 2));
            $dFee = $sub >= self::FREE_DELIVERY_THRESHOLD ? 0.0 : self::STANDARD_DELIVERY_FEE;

            $group['platform_fee'] = $pFee;
            $group['delivery_fee'] = $dFee;
            $group['final_payable'] = round($sub + $group['tax_amount'] + $pFee + $dFee, 2);

            $totalSubtotal += $sub;
            $totalTax += $group['tax_amount'];
            $totalPlatformFee += $pFee;
            $totalDeliveryFee += $dFee;
        }
        unset($group);

        $discountAmount = 0.0;
        if ($coupon !== null && $totalSubtotal >= (float) ($coupon['min_order_amount'] ?? 0)) {
            if (($coupon['discount_type'] ?? '') === 'percent') {
                $discountAmount = round($totalSubtotal * ((float) $coupon['discount_value'] / 100), 2);
                if (!empty($coupon['max_discount'])) {
                    $discountAmount = min($discountAmount, (float) $coupon['max_discount']);
                }
            } else {
                $discountAmount = min($totalSubtotal, round((float) ($coupon['discount_value'] ?? 0), 2));
            }
        }

        $finalPayable = round(max(0.0, $totalSubtotal + $totalTax + $totalPlatformFee + $totalDeliveryFee - $discountAmount), 2);

        return [
            'valid' => $unavailableItems === [] && $validItems !== [],
            'valid_items' => $validItems,
            'unavailable_items' => $unavailableItems,
            'shop_groups' => array_values($shopGroupsMap),
            'summary' => [
                'item_count' => count($validItems),
                'unavailable_count' => count($unavailableItems),
                'subtotal' => round($totalSubtotal, 2),
                'tax' => round($totalTax, 2),
                'platform_fee' => round($totalPlatformFee, 2),
                'delivery_fee' => round($totalDeliveryFee, 2),
                'discount' => round($discountAmount, 2),
                'coupon_code' => $couponCode,
                'final_payable' => $finalPayable,
            ],
        ];
    }

    public function reserveInventoryForItems(PDO $tx, array $validItems): void
    {
        foreach ($validItems as $item) {
            $pid = (int) $item['product_id'];
            $vid = $item['variant_id'] !== null ? (int) $item['variant_id'] : null;
            $qty = (int) $item['qty'];

            $sql = 'SELECT id, qty_on_hand, qty_reserved FROM inventory
                    WHERE product_id = :pid AND ' . ($vid !== null ? 'variant_id = :vid' : 'variant_id IS NULL') . '
                    LIMIT 1 FOR UPDATE';
            $stmt = $tx->prepare($sql);
            $params = [':pid' => $pid];
            if ($vid !== null) {
                $params[':vid'] = $vid;
            }
            $stmt->execute($params);
            $inv = $stmt->fetch();

            if ($inv === false) {
                throw new \RuntimeException("Inventory record missing for {$item['product_name']}.");
            }

            $available = (int) $inv['qty_on_hand'] - (int) $inv['qty_reserved'];
            if ($available < $qty) {
                throw new \RuntimeException("Insufficient stock for {$item['product_name']} (available: {$available}, requested: {$qty}).");
            }

            $upd = $tx->prepare('UPDATE inventory SET qty_reserved = qty_reserved + :qty, updated_at = NOW() WHERE id = :id');
            $upd->execute([':qty' => $qty, ':id' => (int) $inv['id']]);
        }
    }

    private function detectItemIssue(array $row): ?string
    {
        if (empty($row['product_name']) || !empty($row['product_deleted_at'])) {
            return 'Product no longer exists.';
        }
        if (($row['product_status'] ?? '') !== 'active') {
            return 'Product is currently inactive or unlisted.';
        }
        if (!empty($row['shop_deleted_at']) || ($row['shop_status'] ?? '') !== 'active') {
            return 'Shop is currently closed or inactive.';
        }
        if (($row['seller_verification_status'] ?? '') !== 'approved' || ($row['seller_status'] ?? 'active') !== 'active') {
            return 'Seller is not verified or active.';
        }
        if (!empty($row['variant_id'])) {
            if (!empty($row['variant_deleted_at']) || (int) ($row['variant_active'] ?? 1) !== 1) {
                return 'Selected variant is no longer available.';
            }
        }
        $requestedQty = max(1, (int) ($row['qty'] ?? 1));
        $availableStock = max(0, (int) ($row['available_stock'] ?? 0));
        if ($availableStock <= 0) {
            return 'Out of stock.';
        }
        if ($availableStock < $requestedQty) {
            return "Only {$availableStock} unit(s) left in stock.";
        }

        return null;
    }
}
