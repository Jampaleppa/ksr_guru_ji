<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Shipments, Shipment Items, Goods Receipts (GRN), Delivery Partners & Assignments Model
 */
class Shipment extends BaseModel
{
    protected string $table = 'shipments';

    public function generateShipmentNumber(): string
    {
        return 'SHP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function generateGrnNumber(): string
    {
        return 'GRN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function createWithItems(array $shipmentData, array $items): int
    {
        if (empty($shipmentData['shipment_number'])) {
            $shipmentData['shipment_number'] = $this->generateShipmentNumber();
        }

        $shipmentId = $this->create($shipmentData);

        if ($items !== []) {
            $stmt = $this->db->prepare(
                'INSERT INTO shipment_items (shipment_id, purchase_order_item_id, qty_shipped)
                 VALUES (:shipment_id, :po_item_id, :qty_shipped)'
            );
            foreach ($items as $item) {
                $stmt->execute([
                    ':shipment_id' => $shipmentId,
                    ':po_item_id' => (int) $item['purchase_order_item_id'],
                    ':qty_shipped' => (int) $item['qty_shipped'],
                ]);
            }
        }

        return $shipmentId;
    }

    public function findWithDetails(int $shipmentId): ?array
    {
        $sql = 'SELECT s.*, po.po_number, po.buyer_business_id, po.seller_business_id,
                       w.name AS warehouse_name, w.city AS warehouse_city
                FROM shipments s
                INNER JOIN purchase_orders po ON po.id = s.purchase_order_id
                LEFT JOIN warehouses w ON w.id = s.warehouse_id
                WHERE s.id = :id AND s.deleted_at IS NULL
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $shipmentId]);
        $shipment = $stmt->fetch();
        if ($shipment === false) {
            return null;
        }

        $itemStmt = $this->db->prepare(
            'SELECT si.*, poi.sku, poi.product_name, poi.qty AS ordered_qty
             FROM shipment_items si
             INNER JOIN purchase_order_items poi ON poi.id = si.purchase_order_item_id
             WHERE si.shipment_id = :sid'
        );
        $itemStmt->execute([':sid' => $shipmentId]);
        $shipment['items'] = $itemStmt->fetchAll();

        $daStmt = $this->db->prepare(
            'SELECT da.*, dp.name AS partner_name, dp.partner_type, dp.phone AS partner_phone, dp.vehicle_number
             FROM delivery_assignments da
             INNER JOIN delivery_partners dp ON dp.id = da.delivery_partner_id
             WHERE da.shipment_id = :sid
             ORDER BY da.id DESC'
        );
        $daStmt->execute([':sid' => $shipmentId]);
        $shipment['assignments'] = $daStmt->fetchAll();

        $grnStmt = $this->db->prepare('SELECT * FROM goods_receipts WHERE shipment_id = :sid ORDER BY id DESC');
        $grnStmt->execute([':sid' => $shipmentId]);
        $shipment['goods_receipts'] = $grnStmt->fetchAll();

        return $shipment;
    }

    public function listForBusiness(
        ?int $businessId = null,
        string $role = 'buyer',
        ?string $status = null,
        int $page = 1,
        int $perPage = 20
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['s.deleted_at IS NULL'];
        $params = [];

        if ($businessId !== null) {
            if ($role === 'seller') {
                $where[] = 'po.seller_business_id = :bid';
            } elseif ($role === 'all') {
                $where[] = '(po.buyer_business_id = :bid1 OR po.seller_business_id = :bid2)';
                $params[':bid1'] = $businessId;
                $params[':bid2'] = $businessId;
            } else {
                $where[] = 'po.buyer_business_id = :bid';
            }
            if ($role !== 'all') {
                $params[':bid'] = $businessId;
            }
        }

        if ($status !== null && $status !== '') {
            $where[] = 's.status = :status';
            $params[':status'] = $status;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM shipments s INNER JOIN purchase_orders po ON po.id = s.purchase_order_id {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT s.*, po.po_number, po.buyer_business_id, po.seller_business_id
                FROM shipments s
                INNER JOIN purchase_orders po ON po.id = s.purchase_order_id
                {$whereSql}
                ORDER BY s.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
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

    public function getDeliveryPartners(bool $onlyActive = true): array
    {
        $sql = 'SELECT * FROM delivery_partners WHERE deleted_at IS NULL';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY id ASC';
        return $this->db->query($sql)->fetchAll();
    }

    public function findDeliveryPartner(int $partnerId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM delivery_partners WHERE id = :id AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([':id' => $partnerId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function assignDeliveryPartner(int $shipmentId, int $partnerId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO delivery_assignments (shipment_id, delivery_partner_id, status, assigned_at)
             VALUES (:sid, :pid, "assigned", NOW())'
        );
        $stmt->execute([':sid' => $shipmentId, ':pid' => $partnerId]);
        return (int) $this->db->lastInsertId();
    }

    public function createGoodsReceipt(
        int $poId,
        int $shipmentId,
        int $receivedByUserId,
        string $status = 'accepted',
        ?string $remarks = null
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO goods_receipts
                (grn_number, purchase_order_id, shipment_id, received_by, status, remarks, received_at, created_at)
             VALUES
                (:grn, :po_id, :sid, :uid, :status, :remarks, NOW(), NOW())'
        );
        $stmt->execute([
            ':grn' => $this->generateGrnNumber(),
            ':po_id' => $poId,
            ':sid' => $shipmentId,
            ':uid' => $receivedByUserId,
            ':status' => $status,
            ':remarks' => $remarks,
        ]);
        return (int) $this->db->lastInsertId();
    }
}
