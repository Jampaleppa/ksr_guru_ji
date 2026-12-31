<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Request for Quotation (RFQ), Line Items & Invited Suppliers Model
 */
class Rfq extends BaseModel
{
    protected string $table = 'rfqs';

    public function generateNumber(): string
    {
        return 'RFQ-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function createWithItems(array $rfqData, array $items, array $supplierBusinessIds = []): int
    {
        if (empty($rfqData['rfq_number'])) {
            $rfqData['rfq_number'] = $this->generateNumber();
        }

        $rfqId = $this->create($rfqData);

        if ($items !== []) {
            $itemStmt = $this->db->prepare(
                'INSERT INTO rfq_items
                    (rfq_id, product_id, category_id, item_name, specifications, requested_qty, unit_id, target_unit_price, created_at)
                 VALUES
                    (:rfq_id, :product_id, :category_id, :item_name, :specifications, :requested_qty, :unit_id, :target_unit_price, NOW())'
            );
            foreach ($items as $item) {
                $itemStmt->execute([
                    ':rfq_id' => $rfqId,
                    ':product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                    ':category_id' => isset($item['category_id']) ? (int) $item['category_id'] : null,
                    ':item_name' => (string) $item['item_name'],
                    ':specifications' => $item['specifications'] ?? null,
                    ':requested_qty' => (int) $item['requested_qty'],
                    ':unit_id' => isset($item['unit_id']) ? (int) $item['unit_id'] : null,
                    ':target_unit_price' => isset($item['target_unit_price']) && $item['target_unit_price'] !== ''
                        ? (float) $item['target_unit_price']
                        : null,
                ]);
            }
        }

        if ($supplierBusinessIds !== []) {
            $this->inviteSuppliers($rfqId, $supplierBusinessIds);
        }

        return $rfqId;
    }

    public function inviteSuppliers(int $rfqId, array $supplierBusinessIds): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO rfq_suppliers (rfq_id, supplier_business_id, invited_at, status)
             VALUES (:rfq_id, :supplier_business_id, NOW(), "invited")
             ON DUPLICATE KEY UPDATE status = status'
        );
        foreach (array_unique(array_map('intval', $supplierBusinessIds)) as $sid) {
            if ($sid > 0) {
                $stmt->execute([
                    ':rfq_id' => $rfqId,
                    ':supplier_business_id' => $sid,
                ]);
            }
        }
    }

    public function findWithDetails(int $rfqId): ?array
    {
        $sql = 'SELECT r.*, bp.trade_name AS buyer_name, bp.legal_name AS buyer_legal_name
                FROM rfqs r
                INNER JOIN business_profiles bp ON bp.id = r.buyer_business_id
                WHERE r.id = :id AND r.deleted_at IS NULL
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $rfqId]);
        $rfq = $stmt->fetch();
        if ($rfq === false) {
            return null;
        }

        $rfq['items'] = $this->getItems($rfqId);
        $rfq['suppliers'] = $this->getInvitedSuppliers($rfqId);

        $qStmt = $this->db->prepare(
            'SELECT q.*, bp.trade_name AS seller_name
             FROM quotations q
             INNER JOIN business_profiles bp ON bp.id = q.seller_business_id
             WHERE q.rfq_id = :rfq_id AND q.deleted_at IS NULL
             ORDER BY q.total_amount ASC'
        );
        $qStmt->execute([':rfq_id' => $rfqId]);
        $rfq['quotations'] = $qStmt->fetchAll();

        return $rfq;
    }

    public function getItems(int $rfqId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ri.*, pu.name AS unit_name, pu.symbol AS unit_symbol, c.name AS category_name
             FROM rfq_items ri
             LEFT JOIN product_units pu ON pu.id = ri.unit_id
             LEFT JOIN categories c ON c.id = ri.category_id
             WHERE ri.rfq_id = :rfq_id
             ORDER BY ri.id ASC'
        );
        $stmt->execute([':rfq_id' => $rfqId]);
        return $stmt->fetchAll();
    }

    public function getInvitedSuppliers(int $rfqId): array
    {
        $stmt = $this->db->prepare(
            'SELECT rs.*, bp.trade_name AS supplier_name, bp.legal_name AS supplier_legal_name, bp.gstin
             FROM rfq_suppliers rs
             INNER JOIN business_profiles bp ON bp.id = rs.supplier_business_id
             WHERE rs.rfq_id = :rfq_id
             ORDER BY rs.id ASC'
        );
        $stmt->execute([':rfq_id' => $rfqId]);
        return $stmt->fetchAll();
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

        $where = ['r.deleted_at IS NULL'];
        $params = [];
        $join = '';

        if ($businessId !== null) {
            if ($role === 'seller') {
                $join = 'INNER JOIN rfq_suppliers rs ON rs.rfq_id = r.id';
                $where[] = 'rs.supplier_business_id = :bid';
                $params[':bid'] = $businessId;
            } else {
                $where[] = 'r.buyer_business_id = :bid';
                $params[':bid'] = $businessId;
            }
        }

        if ($status !== null && $status !== '') {
            $where[] = 'r.status = :status';
            $params[':status'] = $status;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(DISTINCT r.id) FROM rfqs r {$join} {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT DISTINCT r.*, bp.trade_name AS buyer_name,
                       (SELECT COUNT(*) FROM rfq_items ri WHERE ri.rfq_id = r.id) AS items_count,
                       (SELECT COUNT(*) FROM quotations q WHERE q.rfq_id = r.id AND q.deleted_at IS NULL) AS quotations_count
                FROM rfqs r
                INNER JOIN business_profiles bp ON bp.id = r.buyer_business_id
                {$join}
                {$whereSql}
                ORDER BY r.id DESC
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

    public function updateSupplierStatus(int $rfqId, int $supplierBusinessId, string $status): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE rfq_suppliers SET status = :status WHERE rfq_id = :rfq_id AND supplier_business_id = :sid'
        );
        return $stmt->execute([
            ':status' => $status,
            ':rfq_id' => $rfqId,
            ':sid' => $supplierBusinessId,
        ]);
    }
}
