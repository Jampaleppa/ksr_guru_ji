<?php
declare(strict_types=1);

namespace App\Models;

use RuntimeException;

/**
 * Per-Seller, Per-Warehouse, Per-SKU Inventory, Movements & Reservations Model
 */
class Inventory extends BaseModel
{
    protected string $table = 'inventory';
    protected bool $softDelete = false;

    public function getByWarehouse(int $warehouseId, ?int $productId = null): array
    {
        $sql = 'SELECT i.*, p.name AS product_name, p.sku AS product_sku, w.name AS warehouse_name, w.code AS warehouse_code
                FROM inventory i
                INNER JOIN products p ON p.id = i.product_id
                INNER JOIN warehouses w ON w.id = i.warehouse_id
                WHERE i.warehouse_id = :wid';
        $params = [':wid' => $warehouseId];

        if ($productId !== null) {
            $sql .= ' AND i.product_id = :pid';
            $params[':pid'] = $productId;
        }

        $sql .= ' ORDER BY i.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getByProduct(int $productId, ?int $businessId = null): array
    {
        $sql = 'SELECT i.*, w.name AS warehouse_name, w.code AS warehouse_code, w.city AS warehouse_city
                FROM inventory i
                INNER JOIN warehouses w ON w.id = i.warehouse_id
                WHERE i.product_id = :pid';
        $params = [':pid' => $productId];

        if ($businessId !== null) {
            $sql .= ' AND i.business_id = :bid';
            $params[':bid'] = $businessId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getOrCreateRecord(
        int $warehouseId,
        int $businessId,
        int $productId,
        ?int $variantId = null,
        string $sku = ''
    ): array {
        $sql = 'SELECT * FROM inventory
                WHERE warehouse_id = :wid AND product_id = :pid
                  AND ' . ($variantId !== null ? 'variant_id = :vid' : 'variant_id IS NULL') . '
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $params = [':wid' => $warehouseId, ':pid' => $productId];
        if ($variantId !== null) {
            $params[':vid'] = $variantId;
        }
        $stmt->execute($params);
        $row = $stmt->fetch();

        if ($row !== false) {
            return $row;
        }

        $id = $this->create([
            'warehouse_id' => $warehouseId,
            'business_id' => $businessId,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'sku' => strtoupper(trim($sku)),
            'qty_on_hand' => 0,
            'qty_reserved' => 0,
            'reorder_level' => 10,
        ]);

        return $this->findById($id) ?? [];
    }

    public function adjustStock(
        int $warehouseId,
        int $businessId,
        int $productId,
        ?int $variantId,
        string $sku,
        int $deltaQty,
        string $movementType,
        ?string $reason = null,
        ?int $actorUserId = null
    ): array {
        $record = $this->getOrCreateRecord($warehouseId, $businessId, $productId, $variantId, $sku);
        $currentOnHand = (int) $record['qty_on_hand'];
        $newOnHand = $currentOnHand + $deltaQty;

        if ($newOnHand < 0) {
            throw new RuntimeException('Insufficient stock on hand for adjustment.');
        }

        $upd = $this->db->prepare(
            'UPDATE inventory SET qty_on_hand = :qty, updated_at = NOW() WHERE id = :id'
        );
        $upd->execute([':qty' => $newOnHand, ':id' => (int) $record['id']]);

        $movStmt = $this->db->prepare(
            'INSERT INTO stock_movements
                (inventory_id, warehouse_id, business_id, product_id, variant_id, movement_type, qty_change, balance_after, reason, created_by, created_at)
             VALUES
                (:inv_id, :wid, :bid, :pid, :vid, :mtype, :delta, :balance, :reason, :uid, NOW())'
        );
        $movStmt->execute([
            ':inv_id' => (int) $record['id'],
            ':wid' => $warehouseId,
            ':bid' => $businessId,
            ':pid' => $productId,
            ':vid' => $variantId,
            ':mtype' => $movementType,
            ':delta' => $deltaQty,
            ':balance' => $newOnHand,
            ':reason' => $reason,
            ':uid' => $actorUserId,
        ]);

        $movementId = (int) $this->db->lastInsertId();
        $updated = $this->findById((int) $record['id']);

        return [
            'inventory' => $updated,
            'movement_id' => $movementId,
        ];
    }

    public function reserveStock(
        int $warehouseId,
        int $productId,
        ?int $variantId,
        int $qty,
        string $referenceType,
        int $referenceId
    ): int {
        if ($qty <= 0) {
            throw new RuntimeException('Reservation quantity must be positive.');
        }

        $sql = 'SELECT * FROM inventory
                WHERE warehouse_id = :wid AND product_id = :pid
                  AND ' . ($variantId !== null ? 'variant_id = :vid' : 'variant_id IS NULL') . '
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $params = [':wid' => $warehouseId, ':pid' => $productId];
        if ($variantId !== null) {
            $params[':vid'] = $variantId;
        }
        $stmt->execute($params);
        $record = $stmt->fetch();

        if ($record === false) {
            throw new RuntimeException('Inventory record not found.');
        }

        $available = (int) $record['qty_on_hand'] - (int) $record['qty_reserved'];
        if ($available < $qty) {
            throw new RuntimeException("Insufficient available stock. Available: {$available}, Requested: {$qty}");
        }

        $upd = $this->db->prepare(
            'UPDATE inventory SET qty_reserved = qty_reserved + :qty, updated_at = NOW() WHERE id = :id'
        );
        $upd->execute([':qty' => $qty, ':id' => (int) $record['id']]);

        $resStmt = $this->db->prepare(
            'INSERT INTO stock_reservations
                (inventory_id, warehouse_id, product_id, variant_id, qty_reserved, reference_type, reference_id, status, expires_at, created_at)
             VALUES
                (:inv_id, :wid, :pid, :vid, :qty, :rtype, :rid, "active", DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())'
        );
        $resStmt->execute([
            ':inv_id' => (int) $record['id'],
            ':wid' => $warehouseId,
            ':pid' => $productId,
            ':vid' => $variantId,
            ':qty' => $qty,
            ':rtype' => $referenceType,
            ':rid' => $referenceId,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function releaseReservation(int $reservationId): bool
    {
        $stmt = $this->db->prepare('SELECT * FROM stock_reservations WHERE id = :id AND status = "active" LIMIT 1');
        $stmt->execute([':id' => $reservationId]);
        $res = $stmt->fetch();
        if ($res === false) {
            return false;
        }

        $updInv = $this->db->prepare(
            'UPDATE inventory SET qty_reserved = GREATEST(0, qty_reserved - :qty), updated_at = NOW() WHERE id = :id'
        );
        $updInv->execute([':qty' => (int) $res['qty_reserved'], ':id' => (int) $res['inventory_id']]);

        $updRes = $this->db->prepare(
            'UPDATE stock_reservations SET status = "released", updated_at = NOW() WHERE id = :id'
        );
        return $updRes->execute([':id' => $reservationId]);
    }

    public function getMovements(int $warehouseId, ?int $productId = null, int $limit = 50): array
    {
        $sql = 'SELECT * FROM stock_movements WHERE warehouse_id = :wid';
        $params = [':wid' => $warehouseId];
        if ($productId !== null) {
            $sql .= ' AND product_id = :pid';
            $params[':pid'] = $productId;
        }
        $sql .= ' ORDER BY id DESC LIMIT :limit';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', max(1, $limit), \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
