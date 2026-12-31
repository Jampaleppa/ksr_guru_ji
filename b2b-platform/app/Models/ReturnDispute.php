<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Returns, Disputes & Seller Settlements Model
 */
class ReturnDispute extends BaseModel
{
    protected string $table = 'disputes';

    public function generateReturnNumber(): string
    {
        return 'RET-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function generateDisputeNumber(): string
    {
        return 'DSP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function generateSettlementNumber(): string
    {
        return 'STL-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function createReturn(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO returns
                (return_number, purchase_order_id, buyer_business_id, seller_business_id, reason, status, created_at)
             VALUES
                (:rnum, :po_id, :buyer_id, :seller_id, :reason, :status, NOW())'
        );
        $stmt->execute([
            ':rnum' => $data['return_number'] ?? $this->generateReturnNumber(),
            ':po_id' => (int) $data['purchase_order_id'],
            ':buyer_id' => (int) $data['buyer_business_id'],
            ':seller_id' => (int) $data['seller_business_id'],
            ':reason' => (string) $data['reason'],
            ':status' => (string) ($data['status'] ?? 'requested'),
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function listReturns(?int $businessId = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['r.deleted_at IS NULL'];
        $params = [];
        if ($businessId !== null) {
            $where[] = '(r.buyer_business_id = :bid1 OR r.seller_business_id = :bid2)';
            $params[':bid1'] = $businessId;
            $params[':bid2'] = $businessId;
        }
        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM returns r {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT r.*, po.po_number, bb.trade_name AS buyer_name, sb.trade_name AS seller_name
             FROM returns r
             INNER JOIN purchase_orders po ON po.id = r.purchase_order_id
             INNER JOIN business_profiles bb ON bb.id = r.buyer_business_id
             INNER JOIN business_profiles sb ON sb.id = r.seller_business_id
             {$whereSql}
             ORDER BY r.id DESC
             LIMIT :limit OFFSET :offset"
        );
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

    public function createDispute(array $data): int
    {
        if (empty($data['dispute_number'])) {
            $data['dispute_number'] = $this->generateDisputeNumber();
        }
        if (empty($data['status'])) {
            $data['status'] = 'open';
        }
        return $this->create($data);
    }

    public function listDisputes(?int $businessId = null, ?string $status = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['d.deleted_at IS NULL'];
        $params = [];
        if ($businessId !== null) {
            $where[] = '(d.raised_by_business_id = :bid1 OR d.against_business_id = :bid2)';
            $params[':bid1'] = $businessId;
            $params[':bid2'] = $businessId;
        }
        if ($status !== null && $status !== '') {
            $where[] = 'd.status = :status';
            $params[':status'] = $status;
        }
        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM disputes d {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT d.*, po.po_number,
                    rb.trade_name AS raised_by_name,
                    ab.trade_name AS against_name
             FROM disputes d
             INNER JOIN purchase_orders po ON po.id = d.purchase_order_id
             INNER JOIN business_profiles rb ON rb.id = d.raised_by_business_id
             INNER JOIN business_profiles ab ON ab.id = d.against_business_id
             {$whereSql}
             ORDER BY d.id DESC
             LIMIT :limit OFFSET :offset"
        );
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

    public function listSettlements(?int $sellerBusinessId = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];
        if ($sellerBusinessId !== null) {
            $where[] = 'ss.seller_business_id = :sid';
            $params[':sid'] = $sellerBusinessId;
        }
        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM seller_settlements ss {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT ss.*, po.po_number, sb.trade_name AS seller_name
             FROM seller_settlements ss
             INNER JOIN purchase_orders po ON po.id = ss.purchase_order_id
             INNER JOIN business_profiles sb ON sb.id = ss.seller_business_id
             {$whereSql}
             ORDER BY ss.id DESC
             LIMIT :limit OFFSET :offset"
        );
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
}
