<?php
declare(strict_types=1);

namespace App\Models;

/**
 * B2B Category Model
 */
class Category extends BaseModel
{
    protected string $table = 'categories';

    public function getAllActive(): array
    {
        return $this->findAll(['is_active' => 1], 'sort_order ASC, name ASC', 200, 0);
    }

    public function findBySlug(string $slug): ?array
    {
        return $this->findOneBy(['slug' => trim($slug)]);
    }

    public function getTree(): array
    {
        $all = $this->getAllActive();
        $byId = [];
        $tree = [];

        foreach ($all as $cat) {
            $cat['children'] = [];
            $byId[(int) $cat['id']] = $cat;
        }

        foreach ($byId as $id => &$node) {
            $parentId = $node['parent_id'] !== null ? (int) $node['parent_id'] : null;
            if ($parentId !== null && isset($byId[$parentId])) {
                $byId[$parentId]['children'][] = &$node;
            } else {
                $tree[] = &$node;
            }
        }
        unset($node);

        return $tree;
    }
}
