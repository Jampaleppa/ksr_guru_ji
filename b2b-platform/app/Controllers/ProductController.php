<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Auth;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\WholesalePrice;
use App\Services\VerificationService;

/**
 * B2B Product Catalogue Controller
 * Enforces verified seller rule on publishing/selling.
 */
final class ProductController extends BaseController
{
    private Product $productModel;
    private Category $categoryModel;
    private WholesalePrice $priceModel;
    private Inventory $inventoryModel;
    private VerificationService $verificationService;

    public function __construct(
        ?Product $productModel = null,
        ?Category $categoryModel = null,
        ?WholesalePrice $priceModel = null,
        ?Inventory $inventoryModel = null,
        ?VerificationService $verificationService = null
    ) {
        $this->productModel = $productModel ?? new Product();
        $this->categoryModel = $categoryModel ?? new Category();
        $this->priceModel = $priceModel ?? new WholesalePrice();
        $this->inventoryModel = $inventoryModel ?? new Inventory();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function listProducts(): never
    {
        [$page, $perPage] = $this->getPagination();
        $filters = [
            'category_id' => $this->getQueryInt('category_id'),
            'supplier_id' => $this->getQueryInt('supplier_id'),
            'q' => isset($_GET['q']) ? trim((string) $_GET['q']) : '',
            'only_verified_sellers' => true,
        ];

        $mine = isset($_GET['mine']) && $_GET['mine'] === '1';
        if ($mine) {
            $authUser = AuthMiddleware::handle();
            $businessId = $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));
            $filters['supplier_id'] = $businessId;
            $filters['only_verified_sellers'] = false;
        }

        $result = $this->productModel->searchCatalogue($filters, $page, $perPage);
        $result['categories'] = $this->categoryModel->getAllActive();

        Response::success($result);
    }

    public function getProduct(int $id): never
    {
        $product = $this->productModel->findWithDetails($id);
        if ($product === null) {
            Response::error('Product not found.', 404, [], 'PRODUCT_NOT_FOUND');
        }

        $isSellerVerified = ($product['supplier_verification_status'] ?? '') === 'approved';
        if (!$isSellerVerified) {
            $authUser = Auth::user();
            $hasAccess = $authUser !== null && $this->verificationService->userHasBusinessAccess(
                (int) $authUser['id'],
                (int) $product['business_id'],
                (array) ($authUser['roles'] ?? [])
            );
            if (!$hasAccess) {
                Response::error('Product not available.', 404, [], 'PRODUCT_NOT_FOUND');
            }
        }

        $wp = $this->priceModel->getForProduct($id);
        $moq = $this->priceModel->getMoqRules($id);
        $inventory = $this->inventoryModel->getByProduct($id, (int) $product['business_id']);

        $totalAvailable = 0;
        foreach ($inventory as $inv) {
            $totalAvailable += max(0, (int) $inv['qty_on_hand'] - (int) $inv['qty_reserved']);
        }

        Response::success([
            'product' => $product,
            'variants' => $product['variants'] ?? [],
            'packaging_rules' => $product['packaging_rules'] ?? [],
            'wholesale_prices' => $wp,
            'price_tiers' => $wp['tiers'] ?? [],
            'moq' => $moq !== null ? (int) $moq['min_order_qty'] : 1,
            'moq_rule' => $moq,
            'supplier' => [
                'business_id' => (int) $product['business_id'],
                'trade_name' => $product['supplier_name'] ?? '',
                'legal_name' => $product['supplier_legal_name'] ?? '',
                'gstin' => $product['supplier_gstin'] ?? null,
                'verification_status' => $product['supplier_verification_status'] ?? 'pending',
            ],
            'inventory_summary' => [
                'total_available' => $totalAvailable,
                'warehouses' => $inventory,
            ],
        ]);
    }

    public function createProduct(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $requestedBid = isset($input['business_id']) ? (int) $input['business_id'] : null;
        $businessId = $this->resolveBusinessIdForUser($authUser, $requestedBid);

        // Enforce verified seller rule
        $this->verificationService->requireVerifiedBusiness($businessId);

        $v = Validator::make($input, [
            'category_id' => 'required|integer|min:1',
            'name' => 'required|string|min:2|max:200',
            'sku' => 'required|string|min:2|max:80',
            'unit_id' => 'required|integer|min:1',
            'hsn_code' => 'nullable|string|max:20',
            'gst_rate' => 'nullable|numeric|min:0|max:28',
            'description' => 'nullable|string|max:5000',
            'base_price' => 'nullable|numeric|min:0.01',
            'moq' => 'nullable|integer|min:1',
            'status' => 'nullable|in:draft,active,inactive',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $sku = strtoupper(trim((string) $input['sku']));
        if ($this->productModel->findBySku($sku) !== null) {
            Response::error('A product with this SKU already exists.', 409, ['sku' => ['SKU must be unique.']], 'DUPLICATE_SKU');
        }

        $productId = Database::getInstance()->transaction(function () use ($input, $businessId, $sku): int {
            $slugBase = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', (string) $input['name']), '-'));
            $slug = ($slugBase ?: 'product') . '-' . strtolower(bin2hex(random_bytes(3)));

            $pid = $this->productModel->createForBusiness($businessId, [
                'category_id' => (int) $input['category_id'],
                'brand_id' => isset($input['brand_id']) && $input['brand_id'] !== '' ? (int) $input['brand_id'] : null,
                'unit_id' => (int) $input['unit_id'],
                'name' => trim((string) $input['name']),
                'slug' => $slug,
                'sku' => $sku,
                'hsn_code' => isset($input['hsn_code']) ? trim((string) $input['hsn_code']) : null,
                'gst_rate' => (float) ($input['gst_rate'] ?? 0),
                'description' => isset($input['description']) ? trim((string) $input['description']) : null,
                'status' => (string) ($input['status'] ?? 'active'),
            ]);

            if (isset($input['base_price']) && (float) $input['base_price'] > 0) {
                $this->priceModel->upsertPriceAndTiers(
                    $pid,
                    $businessId,
                    [
                        'base_price' => (float) $input['base_price'],
                        'mrp' => isset($input['mrp']) ? (float) $input['mrp'] : null,
                        'gst_rate' => (float) ($input['gst_rate'] ?? 0),
                    ],
                    is_array($input['tiers'] ?? null) ? $input['tiers'] : [],
                    [
                        'min_order_qty' => max(1, (int) ($input['moq'] ?? 1)),
                        'qty_step' => max(1, (int) ($input['qty_step'] ?? 1)),
                    ]
                );
            }

            return $pid;
        });

        $product = $this->productModel->findWithDetails($productId);
        AuditLog::record((int) $authUser['id'], $businessId, 'product.created', 'product', $productId, null, $product);

        Response::success(['product' => $product], 'Product created successfully.', 201);
    }

    public function updateProduct(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $existing = $this->productModel->findById($id);
        if ($existing === null) {
            Response::error('Product not found.', 404, [], 'PRODUCT_NOT_FOUND');
        }

        $businessId = $this->resolveBusinessIdForUser($authUser, (int) $existing['business_id']);
        $this->verificationService->requireVerifiedBusiness($businessId);

        $input = $this->getJsonBody();
        $v = Validator::make($input, [
            'category_id' => 'nullable|integer|min:1',
            'name' => 'nullable|string|min:2|max:200',
            'unit_id' => 'nullable|integer|min:1',
            'hsn_code' => 'nullable|string|max:20',
            'gst_rate' => 'nullable|numeric|min:0|max:28',
            'description' => 'nullable|string|max:5000',
            'status' => 'nullable|in:draft,active,inactive',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $updates = [];
        foreach (['name', 'hsn_code', 'description', 'status'] as $strField) {
            if (array_key_exists($strField, $input) && $input[$strField] !== null) {
                $updates[$strField] = trim((string) $input[$strField]);
            }
        }
        foreach (['category_id', 'unit_id'] as $intField) {
            if (isset($input[$intField]) && $input[$intField] !== '') {
                $updates[$intField] = (int) $input[$intField];
            }
        }
        if (isset($input['gst_rate']) && $input['gst_rate'] !== '') {
            $updates['gst_rate'] = (float) $input['gst_rate'];
        }

        if ($updates !== []) {
            $this->productModel->updateForBusiness($id, $businessId, $updates);
            AuditLog::record((int) $authUser['id'], $businessId, 'product.updated', 'product', $id, $existing, $updates);
        }

        Response::success(['product' => $this->productModel->findWithDetails($id)], 'Product updated.');
    }

    /**
     * Bulk import products via CSV upload (multipart file) or JSON { csv_text }.
     * Enforces verified seller rule and validates SKU, category_id, unit_id, base_price, and MOQ.
     */
    public function bulkImportCsv(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $requestedBid = isset($input['business_id']) ? (int) $input['business_id'] : (isset($_POST['business_id']) ? (int) $_POST['business_id'] : null);
        $businessId = $this->resolveBusinessIdForUser($authUser, $requestedBid);

        $this->verificationService->requireVerifiedBusiness($businessId);

        $csvText = '';
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file((string) $_FILES['file']['tmp_name'])) {
            $csvText = (string) file_get_contents((string) $_FILES['file']['tmp_name']);
        } elseif (!empty($input['csv_text'])) {
            $csvText = (string) $input['csv_text'];
        }

        if (trim($csvText) === '') {
            Response::error('CSV file or csv_text is required.', 422, ['file' => ['No CSV content provided.']], 'VALIDATION_ERROR');
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($csvText)) ?: [];
        if (count($lines) < 2) {
            Response::error('CSV must contain a header row and at least one product row.', 422, [], 'VALIDATION_ERROR');
        }

        $headers = array_map(static fn (string $h): string => strtolower(trim($h)), str_getcsv((string) array_shift($lines)));
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($lines as $idx => $line) {
            $rowNum = $idx + 2;
            if (trim($line) === '') {
                continue;
            }
            $cols = str_getcsv($line);
            $row = [];
            foreach ($headers as $i => $h) {
                $row[$h] = isset($cols[$i]) ? trim((string) $cols[$i]) : '';
            }

            $sku = strtoupper((string) ($row['sku'] ?? ''));
            $name = (string) ($row['name'] ?? '');
            $categoryId = (int) ($row['category_id'] ?? 0);
            $unitId = (int) ($row['unit_id'] ?? 1);
            $basePrice = (float) ($row['base_price'] ?? 0);
            $moq = max(1, (int) ($row['moq'] ?? 1));
            $gstRate = (float) ($row['gst_rate'] ?? 0);

            if ($sku === '' || $name === '' || $categoryId <= 0 || $basePrice <= 0) {
                $skipped++;
                $errors[] = "Row {$rowNum}: sku, name, category_id (>0), and base_price (>0) are required.";
                continue;
            }

            $existing = $this->productModel->findBySku($sku);
            if ($existing !== null) {
                if ((int) $existing['business_id'] !== $businessId) {
                    $skipped++;
                    $errors[] = "Row {$rowNum}: SKU '{$sku}' belongs to another seller.";
                    continue;
                }
                $pid = (int) $existing['id'];
                $this->productModel->updateForBusiness($pid, $businessId, [
                    'name' => $name,
                    'category_id' => $categoryId,
                    'unit_id' => $unitId,
                    'gst_rate' => $gstRate,
                    'hsn_code' => $row['hsn_code'] ?? null,
                    'description' => $row['description'] ?? null,
                ]);
                $this->priceModel->upsertPriceAndTiers($pid, $businessId, [
                    'base_price' => $basePrice,
                    'gst_rate' => $gstRate,
                ], [], ['min_order_qty' => $moq, 'qty_step' => 1]);
                $updated++;
            } else {
                $slugBase = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
                $pid = $this->productModel->createForBusiness($businessId, [
                    'category_id' => $categoryId,
                    'unit_id' => $unitId,
                    'name' => $name,
                    'slug' => ($slugBase ?: 'product') . '-' . strtolower(bin2hex(random_bytes(3))),
                    'sku' => $sku,
                    'hsn_code' => $row['hsn_code'] ?? null,
                    'gst_rate' => $gstRate,
                    'description' => $row['description'] ?? null,
                    'status' => 'active',
                ]);
                $this->priceModel->upsertPriceAndTiers($pid, $businessId, [
                    'base_price' => $basePrice,
                    'gst_rate' => $gstRate,
                ], [], ['min_order_qty' => $moq, 'qty_step' => 1]);
                $created++;
            }
        }

        AuditLog::record((int) $authUser['id'], $businessId, 'product.bulk_csv_imported', 'product', null, null, [
            'created_count' => $created,
            'updated_count' => $updated,
            'skipped_count' => $skipped,
        ]);

        Response::success([
            'created_count' => $created,
            'updated_count' => $updated,
            'skipped_count' => $skipped,
            'errors' => $errors,
        ], 'Bulk CSV import processed.');
    }
}
