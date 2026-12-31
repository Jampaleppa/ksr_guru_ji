<?php
/**
 * Products API - Product listing, search, and management
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Models/Product.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    $productModel = new \UnifiedSystem\Models\Product();

    switch ($method) {
        case 'GET':
            if ($action === 'search') {
                $query = trim($_GET['q'] ?? '');
                $categoryId = isset($_GET['category_id']) ? (int)$_GET['category_id'] : null;
                $page = max(1, (int)($_GET['page'] ?? 1));
                $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 20)));

                $result = $productModel->search($query, $categoryId, $page, $perPage);
                json_response(['success' => true, 'data' => $result]);
            } elseif ($action === 'by_category') {
                $categoryId = (int)($_GET['category_id'] ?? 0);
                $page = max(1, (int)($_GET['page'] ?? 1));
                $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 20)));

                if (!$categoryId) {
                    json_response(['success' => false, 'message' => 'Category ID required'], 400);
                }

                $result = $productModel->getByCategory($categoryId, $page, $perPage);
                json_response(['success' => true, 'data' => $result]);
            } elseif ($action === 'featured') {
                $limit = min(20, max(1, (int)($_GET['limit'] ?? 10)));
                $products = $productModel->getFeatured($limit);
                json_response(['success' => true, 'data' => $products]);
            } elseif (isset($_GET['id'])) {
                $product = $productModel->getById((int)$_GET['id']);
                if ($product) {
                    json_response(['success' => true, 'data' => $product]);
                } else {
                    json_response(['success' => false, 'message' => 'Product not found'], 404);
                }
            } else {
                $page = max(1, (int)($_GET['page'] ?? 1));
                $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 20)));
                $result = $productModel->getAll($page, $perPage);
                json_response(['success' => true, 'data' => $result]);
            }
            break;

        case 'POST':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'create') {
                $data = [
                    'category_id' => (int)($_POST['category_id'] ?? 0),
                    'name' => trim($_POST['name'] ?? ''),
                    'slug' => trim($_POST['slug'] ?? ''),
                    'description' => trim($_POST['description'] ?? ''),
                    'short_description' => trim($_POST['short_description'] ?? ''),
                    'sku' => trim($_POST['sku'] ?? ''),
                    'price' => (float)($_POST['price'] ?? 0),
                    'compare_at_price' => !empty($_POST['compare_at_price']) ? (float)$_POST['compare_at_price'] : null,
                    'cost_price' => !empty($_POST['cost_price']) ? (float)$_POST['cost_price'] : null,
                    'stock_quantity' => (int)($_POST['stock_quantity'] ?? 0),
                    'low_stock_threshold' => (int)($_POST['low_stock_threshold'] ?? 10),
                    'unit' => trim($_POST['unit'] ?? 'piece'),
                    'weight' => !empty($_POST['weight']) ? (float)$_POST['weight'] : null,
                    'images' => isset($_POST['images']) ? json_decode($_POST['images'], true) : [],
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                    'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
                    'meta_title' => trim($_POST['meta_title'] ?? ''),
                    'meta_description' => trim($_POST['meta_description'] ?? ''),
                    'tags' => trim($_POST['tags'] ?? '')
                ];

                $errors = validate_required($data, ['category_id', 'name', 'price']);
                if (!empty($errors)) {
                    json_response(['success' => false, 'errors' => $errors], 400);
                }

                $id = $productModel->create($data);
                json_response(['success' => true, 'data' => ['id' => $id], 'message' => 'Product created']);
            }
            break;

        case 'PUT':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'update' && isset($_GET['id'])) {
                $data = [];
                $allowed = ['category_id', 'name', 'slug', 'description', 'short_description', 'sku', 'price', 'compare_at_price', 'cost_price', 'stock_quantity', 'low_stock_threshold', 'unit', 'weight', 'images', 'is_active', 'is_featured', 'meta_title', 'meta_description', 'tags'];
                foreach ($allowed as $field) {
                    if (isset($_POST[$field])) {
                        if (in_array($field, ['category_id', 'stock_quantity', 'low_stock_threshold'], true)) {
                            $data[$field] = (int)$_POST[$field];
                        } elseif (in_array($field, ['price', 'compare_at_price', 'cost_price', 'weight'], true)) {
                            $data[$field] = !empty($_POST[$field]) ? (float)$_POST[$field] : null;
                        } elseif (in_array($field, ['is_active', 'is_featured'], true)) {
                            $data[$field] = (int)$_POST[$field];
                        } elseif ($field === 'images') {
                            $data[$field] = json_decode($_POST[$field], true) ?? [];
                        } else {
                            $data[$field] = trim($_POST[$field]);
                        }
                    }
                }

                if (empty($data)) {
                    json_response(['success' => false, 'message' => 'No data to update'], 400);
                }

                $productModel->update((int)$_GET['id'], $data);
                json_response(['success' => true, 'message' => 'Product updated']);
            }
            break;

        case 'DELETE':
            if (!verify_csrf($_POST['csrf_token'] ?? '')) {
                json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
            }

            if ($action === 'delete' && isset($_GET['id'])) {
                $productModel->delete((int)$_GET['id']);
                json_response(['success' => true, 'message' => 'Product deleted']);
            }
            break;

        default:
            json_response(['success' => false, 'message' => 'Method not allowed'], 405);
    }
} catch (Exception $e) {
    error_log("Products API Error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'Server error'], 500);
}