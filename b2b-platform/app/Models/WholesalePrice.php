<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Wholesale Pricing, Tiers & MOQ Model
 */
class WholesalePrice extends BaseModel
{
    protected string $table = 'wholesale_prices';

    public function getForProduct(int $productId, ?int $variantId = null): ?array
    {
        $sql = 'SELECT * FROM wholesale_prices
                WHERE product_id = :pid
                  AND ' . ($variantId !== null ? 'variant_id = :vid' : 'variant_id IS NULL') . '
                  AND is_active = 1 AND deleted_at IS NULL
                ORDER BY id DESC LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $params = [':pid' => $productId];
        if ($variantId !== null) {
            $params[':vid'] = $variantId;
        }
        $stmt->execute($params);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $row['tiers'] = $this->getTiers((int) $row['id']);
        return $row;
    }

    public function getTiers(int $wholesalePriceId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM price_tiers WHERE wholesale_price_id = :wpid ORDER BY min_qty ASC'
        );
        $stmt->execute([':wpid' => $wholesalePriceId]);
        return $stmt->fetchAll();
    }

    public function getMoqRules(int $productId, ?int $variantId = null): ?array
    {
        $sql = 'SELECT * FROM minimum_order_rules
                WHERE product_id = :pid
                  AND ' . ($variantId !== null ? 'variant_id = :vid' : 'variant_id IS NULL') . '
                  AND is_active = 1
                ORDER BY id DESC LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $params = [':pid' => $productId];
        if ($variantId !== null) {
            $params[':vid'] = $variantId;
        }
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function upsertPriceAndTiers(
        int $productId,
        int $businessId,
        array $priceData,
        array $tiers = [],
        ?array $moqData = null
    ): int {
        $variantId = isset($priceData['variant_id']) ? (int) $priceData['variant_id'] : null;
        $existing = $this->getForProduct($productId, $variantId);

        if ($existing !== null) {
            $wholesalePriceId = (int) $existing['id'];
            $this->update($wholesalePriceId, [
                'base_price' => (float) $priceData['base_price'],
                'mrp' => isset($priceData['mrp']) ? (float) $priceData['mrp'] : $existing['mrp'],
                'gst_rate' => isset($priceData['gst_rate']) ? (float) $priceData['gst_rate'] : $existing['gst_rate'],
                'tax_inclusive' => (int) ($priceData['tax_inclusive'] ?? $existing['tax_inclusive'] ?? 0),
                'currency' => $priceData['currency'] ?? 'INR',
            ]);
            $delStmt = $this->db->prepare('DELETE FROM price_tiers WHERE wholesale_price_id = :wpid');
            $delStmt->execute([':wpid' => $wholesalePriceId]);
        } else {
            $wholesalePriceId = $this->create([
                'product_id' => $productId,
                'variant_id' => $variantId,
                'business_id' => $businessId,
                'base_price' => (float) $priceData['base_price'],
                'mrp' => isset($priceData['mrp']) ? (float) $priceData['mrp'] : null,
                'gst_rate' => (float) ($priceData['gst_rate'] ?? 0),
                'tax_inclusive' => (int) ($priceData['tax_inclusive'] ?? 0),
                'currency' => $priceData['currency'] ?? 'INR',
                'is_active' => 1,
            ]);
        }

        if ($tiers !== []) {
            $tierStmt = $this->db->prepare(
                'INSERT INTO price_tiers (wholesale_price_id, min_qty, max_qty, unit_price, discount_percent, created_at)
                 VALUES (:wpid, :min_qty, :max_qty, :unit_price, :discount_percent, NOW())'
            );
            foreach ($tiers as $tier) {
                $tierStmt->execute([
                    ':wpid' => $wholesalePriceId,
                    ':min_qty' => (int) $tier['min_qty'],
                    ':max_qty' => isset($tier['max_qty']) && $tier['max_qty'] !== '' ? (int) $tier['max_qty'] : null,
                    ':unit_price' => (float) $tier['unit_price'],
                    ':discount_percent' => isset($tier['discount_percent']) ? (float) $tier['discount_percent'] : null,
                ]);
            }
        }

        if ($moqData !== null) {
            $existingMoq = $this->getMoqRules($productId, $variantId);
            if ($existingMoq !== null) {
                $upd = $this->db->prepare(
                    'UPDATE minimum_order_rules
                     SET min_order_qty = :moq, qty_step = :step, min_order_value = :mov, updated_at = NOW()
                     WHERE id = :id'
                );
                $upd->execute([
                    ':moq' => (int) ($moqData['min_order_qty'] ?? 1),
                    ':step' => (int) ($moqData['qty_step'] ?? 1),
                    ':mov' => isset($moqData['min_order_value']) ? (float) $moqData['min_order_value'] : null,
                    ':id' => (int) $existingMoq['id'],
                ]);
            } else {
                $ins = $this->db->prepare(
                    'INSERT INTO minimum_order_rules (product_id, variant_id, business_id, min_order_qty, qty_step, min_order_value, is_active, created_at)
                     VALUES (:pid, :vid, :bid, :moq, :step, :mov, 1, NOW())'
                );
                $ins->execute([
                    ':pid' => $productId,
                    ':vid' => $variantId,
                    ':bid' => $businessId,
                    ':moq' => (int) ($moqData['min_order_qty'] ?? 1),
                    ':step' => (int) ($moqData['qty_step'] ?? 1),
                    ':mov' => isset($moqData['min_order_value']) ? (float) $moqData['min_order_value'] : null,
                ]);
            }
        }

        return $wholesalePriceId;
    }

    public function calculateUnitPrice(int $productId, int $qty, ?int $variantId = null): array
    {
        $wp = $this->getForProduct($productId, $variantId);
        if ($wp === null) {
            return [
                'found' => false,
                'qty' => $qty,
                'unit_price' => 0.0,
                'subtotal' => 0.0,
                'gst_rate' => 0.0,
                'gst_amount' => 0.0,
                'total' => 0.0,
            ];
        }

        $unitPrice = (float) $wp['base_price'];
        foreach ($wp['tiers'] as $tier) {
            $min = (int) $tier['min_qty'];
            $max = $tier['max_qty'] !== null ? (int) $tier['max_qty'] : PHP_INT_MAX;
            if ($qty >= $min && $qty <= $max) {
                $unitPrice = (float) $tier['unit_price'];
            }
        }

        $gstRate = (float) ($wp['gst_rate'] ?? 0);
        $subtotal = round($unitPrice * $qty, 2);
        $gstAmount = round($subtotal * ($gstRate / 100), 2);
        $total = round($subtotal + $gstAmount, 2);

        return [
            'found' => true,
            'qty' => $qty,
            'base_price' => (float) $wp['base_price'],
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'gst_rate' => $gstRate,
            'gst_amount' => $gstAmount,
            'total' => $total,
            'currency' => $wp['currency'] ?? 'INR',
        ];
    }
}
