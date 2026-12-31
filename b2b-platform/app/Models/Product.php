<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * B2B Product & Catalogue Model
 */
class Product extends BaseModel
{
    protected string $table = 'products';

    public function findBySku(string $sku): ?array
    {
        return $this->findOneBy(['sku' => strtoupper(trim($sku))]);
    }

    public function searchCatalogue(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['p.deleted_at IS NULL'];
        $params = [];

        $onlyVerified = $filters['only_verified_sellers'] ?? true;
        if ($onlyVerified) {
            $where[] = "bp.verification_status = 'approved'";
            $where[] = "bp.status = 'active'";
            $where[] = "p.status = 'active'";
        } elseif (!empty($filters['status'])) {
            $where[] = 'p.status = :status';
            $params[':status'] = $filters['status'];
        }

        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = :category_id';
            $params[':category_id'] = (int) $filters['category_id'];
        }

        if (!empty($filters['supplier_id'])) {
            $where[] = 'p.business_id = :supplier_id';
            $params[':supplier_id'] = (int) $filters['supplier_id'];
        }

        if (!empty($filters['q'])) {
            $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2 OR p.description LIKE :q3)';
            $term = '%' . trim((string) $filters['q']) . '%';
            $params[':q1'] = $term;
            $params[':q2'] = $term;
            $params[':q3'] = $term;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countSql = "SELECT COUNT(DISTINCT p.id)
                     FROM products p
                     INNER JOIN business_profiles bp ON bp.id = p.business_id AND bp.deleted_at IS NULL
                     {$whereSql}";
        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT p.*,
                       c.name AS category_name, c.slug AS category_slug,
                       bp.trade_name AS supplier_name, bp.legal_name AS supplier_legal_name,
                       bp.verification_status AS supplier_verification_status,
                       pu.name AS unit_name, pu.symbol AS unit_symbol,
                       wp.base_price, wp.currency,
                       mor.min_order_qty,
                       (SELECT MIN(pt.unit_price) FROM price_tiers pt WHERE pt.wholesale_price_id = wp.id) AS lowest_tier_price
                FROM products p
                INNER JOIN business_profiles bp ON bp.id = p.business_id AND bp.deleted_at IS NULL
                LEFT JOIN categories c ON c.id = p.category_id
                LEFT JOIN product_units pu ON pu.id = p.unit_id
                LEFT JOIN wholesale_prices wp ON wp.product_id = p.id AND wp.variant_id IS NULL AND wp.is_active = 1 AND wp.deleted_at IS NULL
                LEFT JOIN minimum_order_rules mor ON mor.product_id = p.id AND mor.variant_id IS NULL AND mor.is_active = 1
                {$whereSql}
                ORDER BY p.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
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
                       b.name AS brand_name,
                       bp.trade_name AS supplier_name, bp.legal_name AS supplier_legal_name,
                       bp.gstin AS supplier_gstin, bp.verification_status AS supplier_verification_status,
                       pu.name AS unit_name, pu.symbol AS unit_symbol
                FROM products p
                INNER JOIN business_profiles bp ON bp.id = p.business_id AND bp.deleted_at IS NULL
                LEFT JOIN categories c ON c.id = p.category_id
                LEFT JOIN brands b ON b.id = p.brand_id
                LEFT JOIN product_units pu ON pu.id = p.unit_id
                WHERE p.id = :id AND p.deleted_at IS NULL
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $productId]);
        $product = $stmt->fetch();
        if ($product === false) {
            return null;
        }

        $varStmt = $this->db->prepare('SELECT * FROM product_variants WHERE product_id = :pid AND deleted_at IS NULL');
        $varStmt->execute([':pid' => $productId]);
        $product['variants'] = $varStmt->fetchAll();

        $imgStmt = $this->db->prepare('SELECT * FROM product_images WHERE product_id = :pid ORDER BY is_primary DESC, sort_order ASC');
        $imgStmt->execute([':pid' => $productId]);
        $product['images'] = $imgStmt->fetchAll();

        $pkgStmt = $this->db->prepare('SELECT * FROM packaging_rules WHERE product_id = :pid AND is_active = 1');
        $pkgStmt->execute([':pid' => $productId]);
        $product['packaging_rules'] = $pkgStmt->fetchAll();

        return $product;
    }

    public function createForBusiness(int $businessId, array $data): int
    {
        $data['business_id'] = $businessId;
        if (isset($data['sku'])) {
            $data['sku'] = strtoupper(trim((string) $data['sku']));
        }
        return $this->create($data);
    }

    public function updateForBusiness(int $productId, int $businessId, array $data): bool
    {
        $existing = $this->findById($productId);
        if ($existing === null || (int) $existing['business_id'] !== $businessId) {
            return false;
        }
        return $this->update($productId, $data);
    }
}
