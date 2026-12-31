<?php
/**
 * Categories API - Category listing and management
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Models/Category.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    $categoryModel = new \UnifiedSystem\Models\Category();

    switch ($method) {
        case 'GET':
            if ($action === 'tree') {
                $categories = $categoryModel->getTree();
                json_response(['success' => true, 'data' => $categories]);
            } elseif ($action === 'with_products') {
                $categories = $categoryModel->getAllWithProductCount();
                json_response(['success' => true, 'data' => $categories]);
            } elseif (isset($_GET['id'])) {
                $category = $categoryModel->getById((int)$_GET['id']);
                if ($category) {
                    json_response(['success' => true, 'data' => $category]);
                } else {
                    json_response(['success' => false, 'message' => 'Category not found'], 404);
                }
            } else {
                $categories = $categoryModel->getAll();
                json_response(['success' => true, 'data' => $categories]);
            }
            break;

        case 'POST':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'create') {
                $data = [
                    'name' => trim($_POST['name'] ?? ''),
                    'slug' => trim($_POST['slug'] ?? ''),
                    'description' => trim($_POST['description'] ?? ''),
                    'icon' => trim($_POST['icon'] ?? ''),
                    'image' => $_POST['image'] ?? null,
                    'parent_id' => !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null,
                    'sort_order' => (int)($_POST['sort_order'] ?? 0),
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                    'meta_title' => trim($_POST['meta_title'] ?? ''),
                    'meta_description' => trim($_POST['meta_description'] ?? '')
                ];

                $errors = validate_required($data, ['name', 'slug']);
                if (!empty($errors)) {
                    json_response(['success' => false, 'errors' => $errors], 400);
                }

                $id = $categoryModel->create($data);
                json_response(['success' => true, 'data' => ['id' => $id], 'message' => 'Category created']);
            }
            break;

        case 'PUT':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'update' && isset($_GET['id'])) {
                $data = [];
                $allowed = ['name', 'slug', 'description', 'icon', 'image', 'parent_id', 'sort_order', 'is_active', 'meta_title', 'meta_description'];
                foreach ($allowed as $field) {
                    if (isset($_POST[$field])) {
                        $data[$field] = $field === 'parent_id' && !empty($_POST[$field]) ? (int)$_POST[$field] : 
                                       ($field === 'sort_order' ? (int)$_POST[$field] : 
                                       ($field === 'is_active' ? (int)$_POST[$field] : trim($_POST[$field])));
                    }
                }

                if (empty($data)) {
                    json_response(['success' => false, 'message' => 'No data to update'], 400);
                }

                $categoryModel->update((int)$_GET['id'], $data);
                json_response(['success' => true, 'message' => 'Category updated']);
            }
            break;

        case 'DELETE':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'delete' && isset($_GET['id'])) {
                $categoryModel->delete((int)$_GET['id']);
                json_response(['success' => true, 'message' => 'Category deleted']);
            }
            break;

        default:
            json_response(['success' => false, 'message' => 'Method not allowed'], 405);
    }
} catch (Exception $e) {
    error_log("Categories API Error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'Server error'], 500);
}