<?php
/**
 * Product Model - Handles all product operations
 */

namespace UnifiedSystem\Models;

use UnifiedSystem\Database;

class Product
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function getAll(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $where = ["p.is_active = 1"];
        $params = [];
        
        if (!empty($filters['category_id'])) {
            $where[] = "p.category_id = ?";
            $params[] = $filters['category_id'];
        }
        
        if (!empty($filters['search'])) {
            $where[] = "(p.name LIKE ? OR p.description LIKE ? OR p.sku LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        if (!empty($filters['min_price'])) {
            $where[] = "p.price >= ?";
            $params[] = $filters['min_price'];
        }
        
        if (!empty($filters['max_price'])) {
            $where[] = "p.price <= ?";
            $params[] = $filters['max_price'];
        }
        
        if (!empty($filters['in_stock'])) {
            $where[] = "p.stock_quantity > 0";
        }
        
        if (!empty($filters['featured'])) {
            $where[] = "p.is_featured = 1";
        }
        
        $whereClause = implode(' AND ', $where);
        
        // Count total
        $total = (int)$this->db->fetchColumn(
            "SELECT COUNT(*) FROM unified_products p WHERE {$whereClause}",
            $params
        );
        
        // Pagination
        $offset = ($page - 1) * $perPage;
        
        $products = $this->db->fetchAll(
            "SELECT p.*, c.name as category_name, c.slug as category_slug
             FROM unified_products p
             LEFT JOIN unified_categories c ON p.category_id = c.id
             WHERE {$whereClause}
             ORDER BY p.is_featured DESC, p.sort_order ASC, p.name ASC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        
        return [
            'data' => $products,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int)ceil($total / $perPage)
            ]
        ];
    }

    public function getById(int $id): ?array
    {
        return $this->db->fetch(
            "SELECT p.*, c.name as category_name, c.slug as category_slug
             FROM unified_products p
             LEFT JOIN unified_categories c ON p.category_id = c.id
             WHERE p.id = ?",
            [$id]
        );
    }

    public function getBySlug(string $slug): ?array
    {
        return $this->db->fetch(
            "SELECT p.*, c.name as category_name, c.slug as category_slug
             FROM unified_products p
             LEFT JOIN unified_categories c ON p.category_id = c.id
             WHERE p.slug = ? AND p.is_active = 1",
            [$slug]
        );
    }

    public function getByCategory(int $categoryId, int $limit = 20): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM unified_products 
             WHERE category_id = ? AND is_active = 1 
             ORDER BY is_featured DESC, sort_order ASC, name ASC
             LIMIT ?",
            [$categoryId, $limit]
        );
    }

    public function getFeatured(int $limit = 10): array
    {
        return $this->db->fetchAll(
            "SELECT p.*, c.name as category_name, c.slug as category_slug
             FROM unified_products p
             LEFT JOIN unified_categories c ON p.category_id = c.id
             WHERE p.is_active = 1 AND p.is_featured = 1
             ORDER BY p.sort_order ASC, p.name ASC
             LIMIT ?",
            [$limit]
        );
    }

    public function getRelated(int $productId, int $categoryId, int $limit = 4): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM unified_products 
             WHERE category_id = ? AND id != ? AND is_active = 1
             ORDER BY is_featured DESC, RAND()
             LIMIT ?",
            [$categoryId, $productId, $limit]
        );
    }

    public function search(string $query, int $limit = 20): array
    {
        $searchTerm = '%' . $query . '%';
        return $this->db->fetchAll(
            "SELECT p.*, c.name as category_name
             FROM unified_products p
             LEFT JOIN unified_categories c ON p.category_id = c.id
             WHERE p.is_active = 1 
             AND (p.name LIKE ? OR p.description LIKE ? OR p.sku LIKE ? OR p.tags LIKE ?)
             ORDER BY p.is_featured DESC, p.name ASC
             LIMIT ?",
            [$searchTerm, $searchTerm, $searchTerm, $searchTerm, $limit]
        );
    }

    public function create(array $data): int
    {
        $data['slug'] = $data['slug'] ?? slugify($data['name']);
        $data['sku'] = $data['sku'] ?? 'PRD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $data['stock_quantity'] = $data['stock_quantity'] ?? 0;
        $data['is_active'] = $data['is_active'] ?? 1;
        $data['is_featured'] = $data['is_featured'] ?? 0;
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['tax_percent'] = $data['tax_percent'] ?? DEFAULT_TAX_PERCENT;
        
        return $this->db->insert('unified_products', $data);
    }

    public function update(int $id, array $data): int
    {
        return $this->db->update('unified_products', $data, 'id = ?', [$id]);
    }

    public function updateStock(int $id, int $quantity, string $operation = 'set'): int
    {
        if ($operation === 'decrease') {
            return $this->db->query(
                "UPDATE unified_products SET stock_quantity = GREATEST(0, stock_quantity - ?) WHERE id = ?",
                [$quantity, $id]
            )->rowCount();
        } elseif ($operation === 'increase') {
            return $this->db->query(
                "UPDATE unified_products SET stock_quantity = stock_quantity + ? WHERE id = ?",
                [$quantity, $id]
            )->rowCount();
        }
        
        return $this->db->update('unified_products', ['stock_quantity' => $quantity], 'id = ?', [$id]);
    }

    public function delete(int $id): int
    {
        return $this->db->delete('unified_products', 'id = ?', [$id]);
    }

    public function getPrice(int $id): float
    {
        return (float)$this->db->fetchColumn(
            "SELECT price FROM unified_products WHERE id = ?",
            [$id]
        );
    }

    public function isInStock(int $id, int $quantity = 1): bool
    {
        $stock = (int)$this->db->fetchColumn(
            "SELECT stock_quantity FROM unified_products WHERE id = ?",
            [$id]
        );
        return $stock >= $quantity;
    }
}