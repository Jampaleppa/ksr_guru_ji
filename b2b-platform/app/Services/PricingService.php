<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use App\Models\Product;
use App\Models\WholesalePrice;
use InvalidArgumentException;

/**
 * Wholesale Pricing, Quantity Tiers, MOQ, Packaging & GST Calculation Service
 * Transparent pricing with zero hidden fees.
 */
final class PricingService
{
    private WholesalePrice $priceModel;
    private Product $productModel;

    public function __construct(?WholesalePrice $priceModel = null, ?Product $productModel = null)
    {
        $this->priceModel = $priceModel ?? new WholesalePrice();
        $this->productModel = $productModel ?? new Product();
    }

    public function calculateQuote(int $productId, int $qty, ?int $variantId = null): array
    {
        $product = $this->productModel->findWithDetails($productId);
        $wp = $this->priceModel->getForProduct($productId, $variantId);
        $moqRule = $this->priceModel->getMoqRules($productId, $variantId);

        $moq = $moqRule !== null ? max(1, (int) $moqRule['min_order_qty']) : 1;
        $qtyStep = $moqRule !== null ? max(1, (int) $moqRule['qty_step']) : 1;
        $effectiveQty = max($moq, $qty);

        $calc = $this->priceModel->calculateUnitPrice($productId, $effectiveQty, $variantId);
        $moqSatisfied = $qty >= $moq && (($qty - $moq) % $qtyStep === 0);

        return [
            'product_id' => $productId,
            'variant_id' => $variantId,
            'moq' => $moq,
            'qty_step' => $qtyStep,
            'min_order_value' => $moqRule !== null && $moqRule['min_order_value'] !== null
                ? (float) $moqRule['min_order_value']
                : null,
            'moq_satisfied' => $moqSatisfied,
            'packaging_rules' => $product['packaging_rules'] ?? [],
            'base_price' => $wp !== null ? (float) $wp['base_price'] : 0.0,
            'mrp' => $wp !== null && $wp['mrp'] !== null ? (float) $wp['mrp'] : null,
            'gst_rate' => $wp !== null ? (float) ($wp['gst_rate'] ?? 0) : 0.0,
            'tax_inclusive' => $wp !== null ? (bool) ($wp['tax_inclusive'] ?? false) : false,
            'currency' => $wp['currency'] ?? 'INR',
            'tiers' => $wp['tiers'] ?? [],
            'calculated' => [
                'requested_qty' => $qty,
                'effective_qty' => $effectiveQty,
                'unit_price' => (float) ($calc['unit_price'] ?? 0),
                'subtotal' => (float) ($calc['subtotal'] ?? 0),
                'gst_rate' => (float) ($calc['gst_rate'] ?? 0),
                'gst_amount' => (float) ($calc['gst_amount'] ?? 0),
                'total' => (float) ($calc['total'] ?? 0),
                'hidden_fees' => 0.0,
            ],
        ];
    }

    public function validateTiers(array $tiers): array
    {
        $normalized = [];
        foreach ($tiers as $idx => $tier) {
            if (!is_array($tier)) {
                throw new InvalidArgumentException("Tier at index {$idx} must be an object.");
            }
            $min = (int) ($tier['min_qty'] ?? 0);
            $max = isset($tier['max_qty']) && $tier['max_qty'] !== '' && $tier['max_qty'] !== null
                ? (int) $tier['max_qty']
                : null;
            $unitPrice = (float) ($tier['unit_price'] ?? -1);

            if ($min < 1) {
                throw new InvalidArgumentException("Tier {$idx}: min_qty must be at least 1.");
            }
            if ($max !== null && $max < $min) {
                throw new InvalidArgumentException("Tier {$idx}: max_qty must be >= min_qty.");
            }
            if ($unitPrice <= 0) {
                throw new InvalidArgumentException("Tier {$idx}: unit_price must be positive.");
            }

            $normalized[] = [
                'min_qty' => $min,
                'max_qty' => $max,
                'unit_price' => round($unitPrice, 2),
                'discount_percent' => isset($tier['discount_percent']) ? (float) $tier['discount_percent'] : null,
            ];
        }

        usort($normalized, static fn (array $a, array $b): int => $a['min_qty'] <=> $b['min_qty']);

        $prevMax = 0;
        foreach ($normalized as $i => $t) {
            if ($i > 0 && $t['min_qty'] <= $prevMax) {
                throw new InvalidArgumentException('Price tiers must not overlap.');
            }
            $prevMax = $t['max_qty'] ?? PHP_INT_MAX;
        }

        return $normalized;
    }

    public function upsertPricing(
        int $productId,
        int $businessId,
        array $priceData,
        array $tiers,
        ?array $moqData = null,
        array $packagingRules = []
    ): array {
        $cleanTiers = $this->validateTiers($tiers);

        return Database::getInstance()->transaction(function (\PDO $pdo) use (
            $productId,
            $businessId,
            $priceData,
            $cleanTiers,
            $moqData,
            $packagingRules
        ): array {
            $wpId = $this->priceModel->upsertPriceAndTiers(
                $productId,
                $businessId,
                $priceData,
                $cleanTiers,
                $moqData
            );

            if ($packagingRules !== []) {
                $delPkg = $pdo->prepare('UPDATE packaging_rules SET is_active = 0 WHERE product_id = :pid');
                $delPkg->execute([':pid' => $productId]);

                $insPkg = $pdo->prepare(
                    'INSERT INTO packaging_rules
                        (product_id, pack_unit_name, units_per_pack, packs_per_carton, gross_weight_kg, is_active, created_at)
                     VALUES
                        (:pid, :name, :units, :packs_per_carton, :weight, 1, NOW())'
                );
                foreach ($packagingRules as $rule) {
                    $packName = $rule['pack_unit_name'] ?? $rule['pack_name'] ?? '';
                    if (!is_array($rule) || $packName === '') {
                        continue;
                    }
                    $insPkg->execute([
                        ':pid' => $productId,
                        ':name' => trim((string) $packName),
                        ':units' => max(1, (int) ($rule['units_per_pack'] ?? 1)),
                        ':packs_per_carton' => isset($rule['packs_per_carton']) && $rule['packs_per_carton'] !== '' ? (int) $rule['packs_per_carton'] : null,
                        ':weight' => isset($rule['gross_weight_kg']) ? (float) $rule['gross_weight_kg'] : (isset($rule['pack_weight_kg']) ? (float) $rule['pack_weight_kg'] : null),
                    ]);
                }
            }

            return [
                'wholesale_price_id' => $wpId,
                'pricing' => $this->calculateQuote(
                    $productId,
                    (int) ($moqData['min_order_qty'] ?? 1),
                    isset($priceData['variant_id']) ? (int) $priceData['variant_id'] : null
                ),
            ];
        });
    }
}
