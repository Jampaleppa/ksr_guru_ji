<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Warehouse;

/**
 * Per-Seller, Per-Warehouse, Per-SKU Inventory Management Service
 */
final class InventoryService
{
    private Inventory $inventoryModel;
    private Warehouse $warehouseModel;
    private Product $productModel;

    public function __construct(
        ?Inventory $inventoryModel = null,
        ?Warehouse $warehouseModel = null,
        ?Product $productModel = null
    ) {
        $this->inventoryModel = $inventoryModel ?? new Inventory();
        $this->warehouseModel = $warehouseModel ?? new Warehouse();
        $this->productModel = $productModel ?? new Product();
    }

    public function listForBusiness(
        int $businessId,
        ?int $warehouseId = null,
        ?int $productId = null,
        ?string $sku = null
    ): array {
        $warehouses = $this->warehouseModel->getByBusiness($businessId);

        $pdo = Database::getInstance()->getConnection();
        $sql = 'SELECT i.*,
                       (i.qty_on_hand - i.qty_reserved) AS qty_available,
                       p.name AS product_name, p.sku AS product_sku,
                       w.name AS warehouse_name, w.code AS warehouse_code
                FROM inventory i
                INNER JOIN products p ON p.id = i.product_id AND p.deleted_at IS NULL
                INNER JOIN warehouses w ON w.id = i.warehouse_id AND w.deleted_at IS NULL
                WHERE i.business_id = :bid';
        $params = [':bid' => $businessId];

        if ($warehouseId !== null) {
            $sql .= ' AND i.warehouse_id = :wid';
            $params[':wid'] = $warehouseId;
        }
        if ($productId !== null) {
            $sql .= ' AND i.product_id = :pid';
            $params[':pid'] = $productId;
        }
        if ($sku !== null && trim($sku) !== '') {
            $sql .= ' AND (i.sku LIKE :sku1 OR p.sku LIKE :sku2)';
            $term = '%' . strtoupper(trim($sku)) . '%';
            $params[':sku1'] = $term;
            $params[':sku2'] = $term;
        }

        $sql .= ' ORDER BY i.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return [
            'warehouses' => $warehouses,
            'items' => $stmt->fetchAll(),
        ];
    }

    public function adjust(
        int $businessId,
        int $warehouseId,
        int $productId,
        ?int $variantId,
        string $sku,
        int $deltaQty,
        string $movementType,
        string $reason,
        int $actorUserId
    ): array {
        $warehouse = $this->warehouseModel->findById($warehouseId);
        if ($warehouse === null || (int) $warehouse['business_id'] !== $businessId) {
            Response::error('Warehouse not found for this business.', 404, [], 'WAREHOUSE_NOT_FOUND');
        }

        $product = $this->productModel->findById($productId);
        if ($product === null || (int) $product['business_id'] !== $businessId) {
            Response::error('Product not found for this business.', 404, [], 'PRODUCT_NOT_FOUND');
        }

        $effectiveSku = $sku !== '' ? strtoupper(trim($sku)) : (string) $product['sku'];

        return Database::getInstance()->transaction(function () use (
            $warehouseId,
            $businessId,
            $productId,
            $variantId,
            $effectiveSku,
            $deltaQty,
            $movementType,
            $reason,
            $actorUserId
        ): array {
            $result = $this->inventoryModel->adjustStock(
                $warehouseId,
                $businessId,
                $productId,
                $variantId,
                $effectiveSku,
                $deltaQty,
                $movementType,
                $reason,
                $actorUserId
            );

            AuditLog::record(
                $actorUserId,
                $businessId,
                'inventory.adjusted',
                'inventory',
                (int) ($result['inventory']['id'] ?? 0),
                null,
                [
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'sku' => $effectiveSku,
                    'delta_qty' => $deltaQty,
                    'movement_type' => $movementType,
                    'reason' => $reason,
                    'movement_id' => $result['movement_id'],
                    'qty_on_hand' => $result['inventory']['qty_on_hand'] ?? null,
                ]
            );

            return $result;
        });
    }

    /**
     * Reserve stock for purchase order items from seller's primary warehouse (if inventory record exists).
     *
     * @return array<int, int> Created stock_reservation IDs
     */
    public function reserveForPurchaseOrder(int $sellerBusinessId, int $poId, array $items): array
    {
        $warehouses = $this->warehouseModel->getByBusiness($sellerBusinessId);
        if ($warehouses === []) {
            return [];
        }
        $primaryWarehouseId = (int) $warehouses[0]['id'];
        $reservationIds = [];

        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $variantId = isset($item['variant_id']) && $item['variant_id'] !== '' ? (int) $item['variant_id'] : null;
            $qty = (int) ($item['qty'] ?? 0);
            if ($productId <= 0 || $qty <= 0) {
                continue;
            }

            $records = $this->inventoryModel->getByWarehouse($primaryWarehouseId, $productId);
            if ($records !== []) {
                $reservationIds[] = $this->inventoryModel->reserveStock(
                    $primaryWarehouseId,
                    $productId,
                    $variantId,
                    $qty,
                    'purchase_order',
                    $poId
                );
            }
        }

        return $reservationIds;
    }

    /**
     * Release all active stock reservations tied to a cancelled/rejected purchase order.
     */
    public function releaseForPurchaseOrder(int $poId): int
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            "SELECT id FROM stock_reservations
             WHERE reference_type = 'purchase_order' AND reference_id = :po_id AND status = 'active'"
        );
        $stmt->execute([':po_id' => $poId]);
        $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN) ?: [];

        $released = 0;
        foreach ($ids as $resId) {
            if ($this->inventoryModel->releaseReservation((int) $resId)) {
                $released++;
            }
        }

        return $released;
    }
}
