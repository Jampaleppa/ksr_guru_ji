<?php
/**
 * Category Model - Handles all category operations
 */

namespace UnifiedSystem\Models;

use UnifiedSystem\Database;

class Category
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function getAll(bool $activeOnly = true, ?int $parentId = null): array
    {
        $sql = "SELECT * FROM unified_categories WHERE 1=1";
        $params = [];
        
        if ($activeOnly) {
            $sql .= " AND is_active = 1";
        }
        
        if ($parentId !== null) {
            $sql .= " AND parent_id = ?";
            $params[] = $parentId;
        } else {
            $sql .= " AND parent_id IS NULL";
        }
        
        $sql .= " ORDER BY sort_order ASC, name ASC";
        
        return $this->db->fetchAll($sql, $params);
    }

    public function getWithProducts(int $categoryId, bool $activeOnly = true): ?array
    {
        $category = $this->db->fetch(
            "SELECT * FROM unified_categories WHERE id = ?" . ($activeOnly ? " AND is_active = 1" : ""),
            [$categoryId]
        );
        
        if (!$category) {
            return null;
        }
        
        $products = $this->db->fetchAll(
            "SELECT * FROM unified_products WHERE category_id = ? AND is_active = 1 ORDER BY sort_order ASC, name ASC",
            [$categoryId]
        );
        
        $category['products'] = $products;
        return $category;
    }

    public function getTree(bool $activeOnly = true): array
    {
        $categories = $this->getAll($activeOnly);
        $tree = [];
        $lookup = [];
        
        foreach ($categories as $cat) {
            $cat['children'] = [];
            $lookup[$cat['id']] = &$cat;
        }
        
        foreach ($categories as $cat) {
            if ($cat['parent_id'] && isset($lookup[$cat['parent_id']])) {
                $lookup[$cat['parent_id']]['children'][] = &$cat;
            } else {
                $tree[] = &$cat;
            }
        }
        
        return $tree;
    }

    public function getBySlug(string $slug): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM unified_categories WHERE slug = ? AND is_active = 1",
            [$slug]
        );
    }

    public function getById(int $id): ?array
    {
        return $this->db->fetch("SELECT * FROM unified_categories WHERE id = ?", [$id]);
    }

    public function create(array $data): int
    {
        $data['slug'] = $data['slug'] ?? slugify($data['name']);
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['is_active'] = $data['is_active'] ?? 1;
        
        return $this->db->insert('unified_categories', $data);
    }

    public function update(int $id, array $data): int
    {
        return $this->db->update('unified_categories', $data, 'id = ?', [$id]);
    }

    public function delete(int $id): int
    {
        return $this->db->delete('unified_categories', 'id = ?', [$id]);
    }

    public function getProductCount(int $categoryId): int
    {
        return (int)$this->db->fetchColumn(
            "SELECT COUNT(*) FROM unified_products WHERE category_id = ? AND is_active = 1",
            [$categoryId]
        );
    }

    public function getAllWithProductCount(bool $activeOnly = true): array
    {
        $sql = "SELECT c.*, 
                (SELECT COUNT(*) FROM unified_products p WHERE p.category_id = c.id AND p.is_active = 1) as product_count
                FROM unified_categories c WHERE 1=1";
        $params = [];
        
        if ($activeOnly) {
            $sql .= " AND c.is_active = 1";
        }
        
        $sql .= " AND c.parent_id IS NULL ORDER BY c.sort_order ASC, c.name ASC";
        
        return $this->db->fetchAll($sql, $params);
    }
}