<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;

/**
 * B2C Shops & Verified Sellers Model (with B2B Bridge Support)
 */
class Shop extends BaseModel
{
    protected string $table = 'shops';

    public function listActive(?string $city = null, ?string $pincode = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['sh.deleted_at IS NULL', "sh.status = 'active'", "sel.verification_status = 'approved'"];
        $params = [];

        if ($city !== null && $city !== '') {
            $where[] = 'sh.city LIKE :city';
            $params[':city'] = '%' . trim($city) . '%';
        }
        if ($pincode !== null && $pincode !== '') {
            $where[] = 'sh.pincode = :pincode';
            $params[':pincode'] = trim($pincode);
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM shops sh INNER JOIN sellers sel ON sel.id = sh.seller_id {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT sh.*, sel.business_name AS seller_name, sel.verification_status, sel.b2b_seller_id
                FROM shops sh
                INNER JOIN sellers sel ON sel.id = sh.seller_id
                {$whereSql}
                ORDER BY sh.is_featured DESC, sh.rating_avg DESC, sh.id ASC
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

    public function findWithSeller(int $shopId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT sh.*, sel.business_name AS seller_name, sel.verification_status, sel.status AS seller_status, sel.b2b_seller_id
             FROM shops sh
             INNER JOIN sellers sel ON sel.id = sh.seller_id
             WHERE sh.id = :id AND sh.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':id' => $shopId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }
}
