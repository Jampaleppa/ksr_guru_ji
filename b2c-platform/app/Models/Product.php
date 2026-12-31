<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;

/**
 * B2C Product, Variants, Images, Inventory & Categories Model
 */
class Product extends BaseModel
{
    protected string $table = 'products';

    public function getCategories(): array
    {
        $stmt = $this->db->query(
            'SELECT * FROM categories WHERE deleted_at IS NULL AND is_active = 1 ORDER BY sort_order ASC, name ASC'
        );
        return $stmt->fetchAll();
    }

    public function searchCatalogue(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = [
            'p.deleted_at IS NULL',
            "p.status = 'active'",
            "sh.status = 'active'",
            "sh.deleted_at IS NULL",
            "sel.verification_status = 'approved'",
        ];
        $params = [];

        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = :category_id';
            $params[':category_id'] = (int) $filters['category_id'];
        }
        if (!empty($filters['shop_id'])) {
            $where[] = 'p.shop_id = :shop_id';
            $params[':shop_id'] = (int) $filters['shop_id'];
        }
        if (!empty($filters['q'])) {
            $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2 OR p.short_description LIKE :q3)';
            $term = '%' . trim((string) $filters['q']) . '%';
            $params[':q1'] = $term;
            $params[':q2'] = $term;
            $params[':q3'] = $term;
        }
        if (!empty($filters['deal_only'])) {
            $where[] = 'p.mrp > p.sale_price';
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare(
            "SELECT COUNT(DISTINCT p.id)
             FROM products p
             INNER JOIN shops sh ON sh.id = p.shop_id
             INNER JOIN sellers sel ON sel.id = p.seller_id
             {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT p.*,
                       c.name AS category_name, c.slug AS category_slug,
                       sh.name AS shop_name, sh.city AS shop_city, sh.delivery_eta_mins,
                       sel.verification_status AS seller_verification_status,
                       (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image,
                       COALESCE((SELECT SUM(i.qty_on_hand - i.qty_reserved) FROM inventory i WHERE i.product_id = p.id), 0) AS available_stock
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                INNER JOIN shops sh ON sh.id = p.shop_id
                INNER JOIN sellers sel ON sel.id = p.seller_id
                {$whereSql}
                ORDER BY p.is_featured DESC, p.id DESC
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

    public function findWithDetails(int $productId): ?array
    {
        $sql = "SELECT p.*,
                       c.name AS category_name, c.slug AS category_slug,
                       sh.name AS shop_name, sh.city AS shop_city, sh.pincode AS shop_pincode, sh.delivery_eta_mins,
                       sh.status AS shop_status,
                       sel.business_name AS seller_name, sel.verification_status AS seller_verification_status, sel.status AS seller_status
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                INNER JOIN shops sh ON sh.id = p.shop_id
                INNER JOIN sellers sel ON sel.id = p.seller_id
                WHERE p.id = :id AND p.deleted_at IS NULL
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $productId]);
        $product = $stmt->fetch();
        if ($product === false) {
            return null;
        }

        $varStmt = $this->db->prepare(
            'SELECT pv.*, COALESCE(i.qty_on_hand - i.qty_reserved, 0) AS available_stock
             FROM product_variants pv
             LEFT JOIN inventory i ON i.variant_id = pv.id
             WHERE pv.product_id = :pid AND pv.deleted_at IS NULL
             ORDER BY pv.id ASC'
        );
        $varStmt->execute([':pid' => $productId]);
        $product['variants'] = $varStmt->fetchAll();

        $imgStmt = $this->db->prepare(
            'SELECT * FROM product_images WHERE product_id = :pid ORDER BY is_primary DESC, sort_order ASC'
        );
        $imgStmt->execute([':pid' => $productId]);
        $product['images'] = $imgStmt->fetchAll();

        $invStmt = $this->db->prepare(
            'SELECT COALESCE(SUM(qty_on_hand - qty_reserved), 0) FROM inventory WHERE product_id = :pid'
        );
        $invStmt->execute([':pid' => $productId]);
        $product['available_stock'] = (int) $invStmt->fetchColumn();

        $revStmt = $this->db->prepare(
            'SELECT r.*, c.full_name AS customer_name
             FROM reviews r
             INNER JOIN customers c ON c.id = r.customer_id
             WHERE r.product_id = :pid AND r.is_approved = 1
             ORDER BY r.id DESC LIMIT 10'
        );
        $revStmt->execute([':pid' => $productId]);
        $product['reviews'] = $revStmt->fetchAll();

        return $product;
    }

    public function getInventoryRecord(int $productId, ?int $variantId = null): ?array
    {
        $sql = 'SELECT * FROM inventory WHERE product_id = :pid AND '
            . ($variantId !== null ? 'variant_id = :vid' : 'variant_id IS NULL')
            . ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $params = [':pid' => $productId];
        if ($variantId !== null) {
            $params[':vid'] = $variantId;
        }
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }
}
