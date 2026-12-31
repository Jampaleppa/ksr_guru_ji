<?php
declare(strict_types=1);

namespace B2C\Services;

use B2C\Helpers\Database;
use PDO;

/**
 * B2B <-> B2C Bridge Service
 * Reads shared B2B seller/product metadata when b2b_seller_id / b2b_product_id bridge columns are linked.
 */
final class B2bBridgeService
{
    public function getLinkedB2bInfo(int $b2cProductId): ?array
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'SELECT p.id AS b2c_product_id, p.b2b_product_id, sel.b2b_seller_id, sel.business_name
             FROM products p
             INNER JOIN sellers sel ON sel.id = p.seller_id
             WHERE p.id = :pid AND p.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':pid' => $b2cProductId]);
        $row = $stmt->fetch();

        if ($row === false || (empty($row['b2b_product_id']) && empty($row['b2b_seller_id']))) {
            return null;
        }

        return [
            'b2c_product_id' => (int) $row['b2c_product_id'],
            'b2b_product_id' => $row['b2b_product_id'] ? (int) $row['b2b_product_id'] : null,
            'b2b_seller_id' => $row['b2b_seller_id'] ? (int) $row['b2b_seller_id'] : null,
            'wholesale_portal_url' => '../b2b-platform/public/customer/index.html',
        ];
    }

    public function getWholesaleCatalogueLinks(?string $query = null, int $limit = 6): array
    {
        $pdo = Database::getInstance()->getConnection();
        $where = ['p.deleted_at IS NULL', "p.status = 'active'", "sel.verification_status = 'approved'"];
        $params = [];

        if ($query !== null && trim($query) !== '') {
            $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2)';
            $term = '%' . trim($query) . '%';
            $params[':q1'] = $term;
            $params[':q2'] = $term;
        }

        $sql = 'SELECT p.id AS b2c_product_id, p.b2b_product_id, p.name, p.sale_price,
                       sh.name AS shop_name, sel.b2b_seller_id
                FROM products p
                INNER JOIN shops sh ON sh.id = p.shop_id
                INNER JOIN sellers sel ON sel.id = p.seller_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY (p.b2b_product_id IS NOT NULL) DESC, p.id ASC
                LIMIT :lim';

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', max(1, min(20, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['wholesale_url'] = '../b2b-platform/public/customer/index.html'
                . (!empty($row['b2b_product_id']) ? '?product_id=' . (int) $row['b2b_product_id'] : '');
        }
        unset($row);

        return [
            'items' => $rows,
            'b2b_portal_url' => '../b2b-platform/public/customer/index.html',
        ];
    }
}
