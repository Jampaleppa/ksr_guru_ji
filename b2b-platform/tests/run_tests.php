<?php
declare(strict_types=1);

/**
 * KSR GURU JI B2B Platform - Automated Verification & Unit Test Suite
 * Run: php b2b-platform/tests/run_tests.php
 */

define('B2B_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = B2B_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use App\Models\BusinessProfile;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Warehouse;
use App\Models\WholesalePrice;
use App\Services\CreditService;
use App\Services\InventoryService;
use App\Services\LogisticsService;
use App\Services\PricingService;
use App\Services\TaxInvoiceService;
use App\Services\VerificationService;

$passed = 0;
$failed = 0;
$failures = [];

function assertTrue(bool $cond, string $name, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$name}\n";
    } else {
        $failed++;
        $msg = $detail !== '' ? "{$name} ({$detail})" : $name;
        $failures[] = $msg;
        echo "  [FAIL] {$msg}\n";
    }
}

function assertEquals(mixed $expected, mixed $actual, string $name): void
{
    $ok = $expected === $actual;
    $detail = $ok ? '' : 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true);
    assertTrue($ok, $name, $detail);
}

echo "=== 1. Schema & Seed Verification ===\n";
$schemaPath = B2B_ROOT . '/database/schema.sql';
$seedPath = B2B_ROOT . '/database/seeds/seed_initial.sql';
assertTrue(is_file($schemaPath), 'schema.sql exists');
assertTrue(is_file($seedPath), 'seed_initial.sql exists');

$schemaSql = (string) file_get_contents($schemaPath);
preg_match_all('/CREATE TABLE(?:\s+IF NOT EXISTS)?\s+`?([a-zA-Z0-9_]+)`?\s*\(/i', $schemaSql, $tableMatches);
$foundTables = $tableMatches[1] ?? [];
$expectedTables = [
    'users', 'user_roles', 'business_profiles', 'business_documents', 'business_verifications',
    'business_branches', 'business_addresses', 'business_users', 'business_permissions',
    'supplier_profiles', 'manufacturers', 'categories', 'brands', 'products', 'product_variants',
    'product_images', 'product_documents', 'product_units', 'packaging_rules', 'wholesale_prices',
    'price_tiers', 'contract_prices', 'minimum_order_rules', 'warehouses', 'inventory',
    'stock_movements', 'stock_reservations', 'rfqs', 'rfq_items', 'rfq_suppliers', 'quotations',
    'quotation_items', 'purchase_orders', 'purchase_order_items', 'purchase_approvals',
    'shipments', 'shipment_items', 'goods_receipts', 'invoices', 'invoice_items', 'payments',
    'payment_transactions', 'credit_accounts', 'credit_ledger', 'refunds', 'delivery_partners',
    'delivery_assignments', 'returns', 'disputes', 'seller_settlements', 'notifications',
    'support_tickets', 'audit_logs',
];
$missingTables = array_diff($expectedTables, $foundTables);
// Expect 54 tables after Stage 3 added sponsored_campaigns
assertEquals(54, count($foundTables), 'schema.sql defines all 54 tables (53 blueprint + sponsored_campaigns)');
assertEquals([], array_values($missingTables), 'No missing blueprint tables in schema.sql');
assertTrue(preg_match_all('/FOREIGN KEY/i', $schemaSql) >= 40, 'schema.sql defines foreign key constraints');
assertTrue(preg_match_all('/\b(KEY|INDEX|UNIQUE KEY)\b/i', $schemaSql) >= 50, 'schema.sql defines indexes');
assertTrue(preg_match_all('/\bdeleted_at\b/i', $schemaSql) >= 15, 'schema.sql includes soft-delete deleted_at columns');

$seedSql = (string) file_get_contents($seedPath);
$expectedCategories = [
    'Grocery', 'Edible oils', 'Spices', 'Vegetables', 'Fruits', 'Dairy', 'FMCG', 'Cleaning',
    'Bakery', 'Hotel supplies', 'Beverages', 'Clothing', 'Footwear', 'Electronics', 'Hardware',
    'Construction', 'Agriculture', 'Packaging', 'Stationery', 'Furniture', 'Medical supplies',
    'Office supplies', 'Automotive', 'Industrial', 'Institutional',
];
$missingCats = array_filter($expectedCategories, static fn (string $c): bool => stripos($seedSql, "'" . $c . "'") === false);
assertEquals([], array_values($missingCats), 'seed_initial.sql covers all 25 B2B categories');

$expectedUnits = ['Piece', 'Box', 'Packet', 'Carton', 'Kilogram', 'Gram', 'Litre', 'Millilitre', 'Dozen', 'Bag', 'Bundle', 'Pallet'];
$missingUnits = array_filter($expectedUnits, static fn (string $u): bool => stripos($seedSql, "'" . $u . "'") === false);
assertEquals([], array_values($missingUnits), 'seed_initial.sql covers all 12 units of measurement');

// Optional live MySQL schema + seed execution test if MySQL is running locally
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $testDb = 'ksr_b2b_verify_tmp_' . bin2hex(random_bytes(3));
    $pdo->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$testDb}`");
    $pdo->exec($schemaSql);
    $tablesInDb = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    assertEquals(53, count($tablesInDb), 'MySQL live schema execution created 53 tables');
    $pdo->exec($seedSql);
    $catCount = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $unitCount = (int) $pdo->query('SELECT COUNT(*) FROM product_units')->fetchColumn();
    assertEquals(25, $catCount, 'MySQL live seed inserted 25 categories');
    assertEquals(12, $unitCount, 'MySQL live seed inserted 12 product units');
    $pdo->exec("DROP DATABASE `{$testDb}`");
} catch (Throwable $e) {
    echo "  [INFO] Live MySQL server not reachable on 127.0.0.1:3306 ({$e->getMessage()}); skipped live DB import.\n";
}

echo "\n=== 2. PricingService Unit Tests ===\n";

class StubProductModel extends Product
{
    public function __construct() {}
    public function findWithDetails(int $productId): ?array
    {
        return [
            'id' => $productId,
            'business_id' => 1,
            'name' => 'Sona Masoori Rice',
            'packaging_rules' => [
                ['pack_unit_name' => 'Bag', 'units_per_pack' => 1, 'gross_weight_kg' => 25.0],
            ],
        ];
    }
}

class StubWholesalePriceModel extends WholesalePrice
{
    public function __construct() {}
    public function getForProduct(int $productId, ?int $variantId = null): ?array
    {
        return [
            'id' => 1,
            'product_id' => $productId,
            'base_price' => 1320.00,
            'mrp' => 1550.00,
            'gst_rate' => 5.00,
            'tax_inclusive' => 0,
            'currency' => 'INR',
            'tiers' => [
                ['min_qty' => 5, 'max_qty' => 19, 'unit_price' => 1280.00],
                ['min_qty' => 20, 'max_qty' => 49, 'unit_price' => 1240.00],
                ['min_qty' => 50, 'max_qty' => null, 'unit_price' => 1190.00],
            ],
        ];
    }
    public function getMoqRules(int $productId, ?int $variantId = null): ?array
    {
        return ['min_order_qty' => 5, 'qty_step' => 5, 'min_order_value' => 6000.00];
    }
    public function calculateUnitPrice(int $productId, int $qty, ?int $variantId = null): array
    {
        $wp = $this->getForProduct($productId, $variantId);
        $unitPrice = (float) $wp['base_price'];
        foreach ($wp['tiers'] as $t) {
            if ($qty >= $t['min_qty'] && ($t['max_qty'] === null || $qty <= $t['max_qty'])) {
                $unitPrice = (float) $t['unit_price'];
            }
        }
        $subtotal = round($unitPrice * $qty, 2);
        $gst = round($subtotal * 0.05, 2);
        return [
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'gst_rate' => 5.0,
            'gst_amount' => $gst,
            'total' => round($subtotal + $gst, 2),
        ];
    }
}

$pricingSvc = new PricingService(new StubWholesalePriceModel(), new StubProductModel());

$qBelowMoq = $pricingSvc->calculateQuote(1, 3);
assertEquals(5, $qBelowMoq['moq'], 'Quote exposes MOQ = 5');
assertEquals(false, $qBelowMoq['moq_satisfied'], 'Qty 3 fails MOQ = 5 check');
assertEquals(5, $qBelowMoq['calculated']['effective_qty'], 'Effective qty clamps up to MOQ 5');
assertEquals(1280.0, $qBelowMoq['calculated']['unit_price'], 'Tier 1 unit price 1280.00 applied at effective qty 5');
assertEquals(0.0, $qBelowMoq['calculated']['hidden_fees'], 'Zero hidden fees enforced');

$qBadStep = $pricingSvc->calculateQuote(1, 12);
assertEquals(false, $qBadStep['moq_satisfied'], 'Qty 12 fails qty_step = 5');

$qTier2 = $pricingSvc->calculateQuote(1, 25);
assertEquals(true, $qTier2['moq_satisfied'], 'Qty 25 satisfies MOQ 5 & step 5');
assertEquals(1240.0, $qTier2['calculated']['unit_price'], 'Tier 2 unit price 1240.00 applied at qty 25');
assertEquals(31000.0, $qTier2['calculated']['subtotal'], 'Subtotal 25 * 1240 = 31000.00');
assertEquals(1550.0, $qTier2['calculated']['gst_amount'], 'GST 5% = 1550.00');
assertEquals(32550.0, $qTier2['calculated']['total'], 'Total = 32550.00');

$qTier3 = $pricingSvc->calculateQuote(1, 60);
assertEquals(1190.0, $qTier3['calculated']['unit_price'], 'Open-ended Tier 3 unit price 1190.00 applied at qty 60');

$overlapCaught = false;
try {
    $pricingSvc->validateTiers([
        ['min_qty' => 5, 'max_qty' => 20, 'unit_price' => 100],
        ['min_qty' => 20, 'max_qty' => 50, 'unit_price' => 90],
    ]);
} catch (InvalidArgumentException $e) {
    $overlapCaught = true;
}
assertTrue($overlapCaught, 'validateTiers rejects overlapping quantity tiers');

$cleanTiers = $pricingSvc->validateTiers([
    ['min_qty' => 20, 'max_qty' => null, 'unit_price' => 90],
    ['min_qty' => 5, 'max_qty' => 19, 'unit_price' => 100],
]);
assertEquals(5, $cleanTiers[0]['min_qty'], 'validateTiers sorts tiers by min_qty ascending');

echo "\n=== 3. VerificationService Unit Tests ===\n";

class StubBusinessProfileModel extends BusinessProfile
{
    public array $records = [
        10 => ['id' => 10, 'verification_status' => 'pending', 'status' => 'pending', 'verified_at' => null],
        11 => ['id' => 11, 'verification_status' => 'approved', 'status' => 'active', 'verified_at' => '2026-12-29 10:00:00'],
        12 => ['id' => 12, 'verification_status' => 'suspended', 'status' => 'suspended', 'verified_at' => null],
    ];
    public function __construct() {}
    public function findById(int $id): ?array
    {
        return $this->records[$id] ?? null;
    }
    public function isVerified(int $businessId): bool
    {
        $b = $this->findById($businessId);
        return $b !== null && $b['verification_status'] === 'approved' && $b['status'] === 'active';
    }
}

$verSvc = new VerificationService(new StubBusinessProfileModel());
assertEquals(false, $verSvc->isBusinessVerified(10), 'Pending business is NOT verified');
assertEquals(true, $verSvc->isBusinessVerified(11), 'Approved+active business IS verified');
assertEquals(false, $verSvc->isBusinessVerified(12), 'Suspended business is NOT verified');

$trackerPending = $verSvc->buildVerificationTracker(
    ['id' => 10, 'verification_status' => 'pending', 'status' => 'pending'],
    [],
    []
);
assertEquals(true, $trackerPending['steps'][0]['completed'], 'Pending tracker step 1 complete');
assertEquals(false, $trackerPending['steps'][1]['completed'], 'Pending tracker step 2 incomplete without docs');
assertEquals(false, $trackerPending['steps'][3]['completed'], 'Pending tracker final step incomplete');

$trackerApproved = $verSvc->buildVerificationTracker(
    ['id' => 11, 'verification_status' => 'approved', 'status' => 'active', 'verified_at' => '2026-12-29 10:00:00'],
    [['id' => 1]],
    [['reviewer_notes' => 'All KYC verified']]
);
assertEquals(true, $trackerApproved['steps'][3]['completed'], 'Approved tracker final step complete');
assertEquals('All KYC verified', $trackerApproved['remarks'], 'Approved tracker surfaces reviewer remarks');

$trackerRejected = $verSvc->buildVerificationTracker(
    ['id' => 13, 'verification_status' => 'rejected', 'status' => 'rejected'],
    [['id' => 2]],
    [['reviewer_notes' => 'Blurry GST certificate']]
);
assertEquals('Rejected', $trackerRejected['steps'][3]['label'], 'Rejected tracker label is Rejected');
assertEquals(false, $trackerRejected['steps'][3]['completed'], 'Rejected tracker final step is not completed');

echo "\n=== 4. Security & Private Upload Checks ===\n";
$verSvcCode = (string) file_get_contents(B2B_ROOT . '/app/Services/VerificationService.php');
assertTrue(
    str_contains($verSvcCode, "storage/documents/") && !str_contains($verSvcCode, "public/documents"),
    'VerificationService stores KYC documents in storage/documents/ and never in public/'
);
assertTrue(
    str_contains($verSvcCode, 'finfo(FILEINFO_MIME_TYPE)') && str_contains($verSvcCode, 'is_uploaded_file'),
    'VerificationService validates MIME via finfo and is_uploaded_file()'
);

$productCtrlCode = (string) file_get_contents(B2B_ROOT . '/app/Controllers/ProductController.php');
assertTrue(
    str_contains($productCtrlCode, 'requireVerifiedBusiness'),
    'ProductController enforces VerificationService::requireVerifiedBusiness()'
);
$pricingCtrlCode = (string) file_get_contents(B2B_ROOT . '/app/Controllers/PricingController.php');
assertTrue(
    str_contains($pricingCtrlCode, 'requireVerifiedBusiness'),
    'PricingController enforces VerificationService::requireVerifiedBusiness()'
);
$inventoryCtrlCode = (string) file_get_contents(B2B_ROOT . '/app/Controllers/InventoryController.php');
assertTrue(
    str_contains($inventoryCtrlCode, 'requireVerifiedBusiness'),
    'InventoryController enforces VerificationService::requireVerifiedBusiness()'
);

echo "\n=== 5. Route / Controller / UI Endpoint Consistency ===\n";
$routesCode = (string) file_get_contents(B2B_ROOT . '/api/routes.php');
$jsCode = (string) file_get_contents(B2B_ROOT . '/public/assets/js/b2b-api.js');

// Check every request('/api/...') in b2b-api.js matches a route in routes.php
preg_match_all("~request\('(/api/[^']+)'~", $jsCode, $jsEndpoints);
$uiPaths = array_unique($jsEndpoints[1] ?? []);
assertTrue(count($uiPaths) >= 15, 'b2b-api.js defines >= 15 API endpoint calls');

$routeChecks = [
    '/api/auth/register' => 'AuthController',
    '/api/auth/login' => 'AuthController',
    '/api/auth/logout' => 'AuthController',
    '/api/auth/verify-otp' => 'AuthController',
    '/api/businesses' => 'BusinessController',
    '/api/businesses/me' => 'BusinessController',
    '/api/admin/businesses' => 'AdminController',
    '/api/suppliers' => 'SupplierController',
    '/api/suppliers/register' => 'SupplierController',
    '/api/products' => 'ProductController',
    '/api/inventory' => 'InventoryController',
    '/api/inventory/adjust' => 'InventoryController',
];
foreach ($routeChecks as $ep => $ctrl) {
    assertTrue(
        str_contains($routesCode, $ep) && str_contains($routesCode, $ctrl),
        "Route {$ep} wired to {$ctrl} in api/routes.php"
    );
}

// Check role consistency between AuthController and b2b-api.js
$authCtrlCode = (string) file_get_contents(B2B_ROOT . '/app/Controllers/AuthController.php');
preg_match("/SELF_REGISTER_ROLES\s*=\s*\[([^\]]+)\]/", $authCtrlCode, $roleMatch);
$allowedRolesStr = $roleMatch[1] ?? '';
$roleSelectBlock = '';
if (preg_match('/name="role"[\s\S]*?<\/select>/', $jsCode, $selMatch)) {
    $roleSelectBlock = $selMatch[0];
}
preg_match_all('/<option value="([^"]+)"/', $roleSelectBlock, $uiRoleMatches);
foreach ($uiRoleMatches[1] ?? [] as $uiRole) {
    assertTrue(
        str_contains($allowedRolesStr, "'" . $uiRole . "'"),
        "UI registration role '{$uiRole}' in b2b-api.js is accepted by AuthController::SELF_REGISTER_ROLES"
    );
}

echo "\n=== 6. Phase 2 Services & Endpoints Verification ===\n";

$phase2Seed = B2B_ROOT . '/database/seeds/seed_phase2.sql';
assertTrue(is_file($phase2Seed), 'seed_phase2.sql exists');

// 6a. TaxInvoiceService: Intra-state CGST+SGST vs Inter-state IGST
$taxSvc = new TaxInvoiceService();
$intra = $taxSvc->calculateTaxBreakdown(10000.00, 18.0, 'Karnataka', 'Karnataka');
assertEquals('intra_state', $intra['tax_type'], 'Same state (Karnataka->Karnataka) is intra_state');
assertEquals(900.0, $intra['cgst_amount'], 'Intra-state 18% GST splits into 900.00 CGST');
assertEquals(900.0, $intra['sgst_amount'], 'Intra-state 18% GST splits into 900.00 SGST');
assertEquals(0.0, $intra['igst_amount'], 'Intra-state IGST is 0.00');
assertEquals(11800.0, $intra['line_total'], 'Intra-state line total is 11800.00');

$inter = $taxSvc->calculateTaxBreakdown(10000.00, 18.0, 'Karnataka', 'Maharashtra');
assertEquals('inter_state', $inter['tax_type'], 'Different states (Karnataka->Maharashtra) is inter_state');
assertEquals(0.0, $inter['cgst_amount'], 'Inter-state CGST is 0.00');
assertEquals(0.0, $inter['sgst_amount'], 'Inter-state SGST is 0.00');
assertEquals(1800.0, $inter['igst_amount'], 'Inter-state 18% GST computes 1800.00 IGST');
assertEquals(11800.0, $inter['line_total'], 'Inter-state line total is 11800.00');

$multiLine = $taxSvc->calculateInvoiceLines([
    ['product_id' => 1, 'product_name' => 'Rice 25kg', 'qty' => 10, 'unit_price' => 1000.0, 'gst_rate' => 5.0],
    ['product_id' => 2, 'product_name' => 'Detergent', 'qty' => 5, 'unit_price' => 400.0, 'gst_rate' => 18.0],
], 'Karnataka', 'karnataka');
assertEquals(12000.0, $multiLine['subtotal'], 'Multi-line invoice subtotal = 12000.00');
assertEquals(430.0, $multiLine['cgst_amount'], 'Multi-line intra-state CGST = 250 + 180 = 430.00');
assertEquals(430.0, $multiLine['sgst_amount'], 'Multi-line intra-state SGST = 250 + 180 = 430.00');
assertEquals(12860.0, $multiLine['total_amount'], 'Multi-line intra-state total = 12860.00');

// 6b. CreditService: Limit & available credit enforcement
$creditSvc = new CreditService();
$evalOk = $creditSvc->evaluateAvailability([
    'status' => 'active',
    'credit_limit' => 100000.00,
    'available_credit' => 40000.00,
], 25000.00);
assertEquals(true, $evalOk['eligible'], 'Active credit account with 40k available is eligible for 25k');
assertEquals(60000.0, $evalOk['used_credit'], 'used_credit = credit_limit - available_credit (60k)');

$evalOver = $creditSvc->evaluateAvailability([
    'status' => 'active',
    'credit_limit' => 100000.00,
    'available_credit' => 15000.00,
], 25000.00);
assertEquals(false, $evalOver['eligible'], 'Credit request exceeding available_credit is rejected');

$evalFrozen = $creditSvc->evaluateAvailability([
    'status' => 'frozen',
    'credit_limit' => 100000.00,
    'available_credit' => 80000.00,
], 10000.00);
assertEquals(false, $evalFrozen['eligible'], 'Frozen credit account is ineligible');

// 6c. LogisticsService: Vehicle suitability vs weight, distance, volume
$logSvc = new LogisticsService();
$vOk = $logSvc->validateVehicleSuitability('mini_truck', 1200.0, 120.0);
assertEquals(true, $vOk['suitable'], 'Mini truck is suitable for 1200 kg over 120 km');

$vOverweight = $logSvc->validateVehicleSuitability('two_wheeler', 60.0, 10.0);
assertEquals(false, $vOverweight['suitable'], 'Two-wheeler rejects 60 kg load');
assertEquals('three_wheeler_auto', $vOverweight['recommended_vehicle'], 'Recommends three_wheeler_auto for 60 kg / 10 km');

$vOverDist = $logSvc->validateVehicleSuitability('three_wheeler_auto', 200.0, 150.0);
assertEquals(false, $vOverDist['suitable'], 'Three-wheeler auto rejects 150 km distance');

$vOverVol = $logSvc->validateVehicleSuitability('two_wheeler', 10.0, 5.0, ['length' => 100, 'width' => 100, 'height' => 100]);
assertEquals(false, $vOverVol['suitable'], 'Two-wheeler rejects cargo exceeding 60000 cm3');

$vUnknown = $logSvc->validateVehicleSuitability('helicopter', 500.0, 100.0);
assertEquals(false, $vUnknown['suitable'], 'Unknown vehicle type is rejected');

// 6d. Phase 2 Route / Controller / UI endpoint consistency
$phase2Routes = [
    '/api/rfqs' => 'RfqController',
    '/api/quotations' => 'QuotationController',
    '/api/purchase-orders' => 'PurchaseOrderController',
    '/api/invoices' => 'InvoiceController',
    '/api/payments' => 'PaymentController',
    '/api/credit-accounts/me' => 'PaymentController',
    '/api/shipments' => 'DeliveryController',
    '/api/returns' => 'DeliveryController',
    '/api/disputes' => 'DeliveryController',
];
foreach ($phase2Routes as $ep => $ctrl) {
    assertTrue(
        str_contains($routesCode, $ep) && str_contains($routesCode, $ctrl) && str_contains($jsCode, $ep),
        "Phase 2 route {$ep} wired to {$ctrl} and present in b2b-api.js"
    );
}

echo "\n=== 7. Phase 3 Analytics, Settlements, Bulk CSV, i18n & Endpoints ===\n";

$phase3Seed = B2B_ROOT . '/database/seeds/seed_phase3.sql';
assertTrue(is_file($phase3Seed), 'seed_phase3.sql exists');

// 7a. Analytics separate financial metrics (GMV, platform_revenue, cash_collected, seller_earnings)
$analyticsCode = (string) file_get_contents(B2B_ROOT . '/app/Models/Analytics.php');
foreach (['gmv', 'platform_revenue', 'cash_collected', 'seller_earnings'] as $metricKey) {
    assertTrue(
        str_contains($analyticsCode, "'" . $metricKey . "'"),
        "Analytics model exposes separate financial metric '{$metricKey}'"
    );
}

$reportCtrlCode = (string) file_get_contents(B2B_ROOT . '/app/Controllers/ReportController.php');
assertTrue(
    str_contains($reportCtrlCode, 'RoleMiddleware::handle(self::ADMIN_ROLES)') && str_contains($reportCtrlCode, 'exportCsv'),
    'ReportController enforces admin RBAC on adminReport/exportCsv and supports CSV export'
);

// 7b. SettlementController RBAC & AuditLog
$settlementCtrlCode = (string) file_get_contents(B2B_ROOT . '/app/Controllers/SettlementController.php');
assertTrue(
    str_contains($settlementCtrlCode, 'RoleMiddleware::handle(self::ADMIN_ROLES)') &&
    str_contains($settlementCtrlCode, 'AuditLog::record'),
    'SettlementController enforces admin RBAC and AuditLog::record on create/release'
);

// 7c. SupportController WhatsApp preview never auto-approves
$supportCtrlCode = (string) file_get_contents(B2B_ROOT . '/app/Controllers/SupportController.php');
assertTrue(
    str_contains($supportCtrlCode, "'auto_approve' => false") && str_contains($supportCtrlCode, ' | '),
    'SupportController WhatsApp preview uses single-line pipe format with auto_approve => false'
);

// 7d. Bulk CSV import enforces verified seller & SKU/category/base_price validation
assertTrue(
    str_contains($productCtrlCode, 'function bulkImportCsv') &&
    str_contains($productCtrlCode, 'requireVerifiedBusiness') &&
    str_contains($productCtrlCode, 'str_getcsv'),
    'ProductController::bulkImportCsv enforces verified seller and parses CSV rows'
);

// 7e. Bilingual English / Kannada (kn) i18n dictionary in b2b-api.js
assertTrue(
    str_contains($jsCode, 'kn: {') &&
    str_contains($jsCode, 'metric_gmv:') &&
    str_contains($jsCode, 'metric_platform_revenue:') &&
    str_contains($jsCode, 'metric_cash_collected:') &&
    str_contains($jsCode, 'metric_seller_earnings:'),
    'b2b-api.js defines bilingual English/Kannada (kn) i18n keys for financial metrics and nav'
);

// 7f. Phase 3 Route / Controller / UI endpoint consistency
$phase3Routes = [
    '/api/reports/buyer' => 'ReportController',
    '/api/reports/seller' => 'ReportController',
    '/api/reports/admin' => 'ReportController',
    '/api/reports/export' => 'ReportController',
    '/api/settlements' => 'SettlementController',
    '/api/notifications' => 'SupportController',
    '/api/support-tickets' => 'SupportController',
    '/api/whatsapp/preview' => 'SupportController',
    '/api/products/bulk-csv' => 'ProductController',
];
foreach ($phase3Routes as $ep => $ctrl) {
    assertTrue(
        str_contains($routesCode, $ep) && str_contains($routesCode, $ctrl) && str_contains($jsCode, $ep),
        "Phase 3 route {$ep} wired to {$ctrl} and present in b2b-api.js"
    );
}

echo "\n=== 8. Stage 3 Sponsored Promotions Verification ===\n";

$promoCtrlCode = (string) file_get_contents(B2B_ROOT . '/app/Controllers/PromotionController.php');
$campaignCode = (string) file_get_contents(B2B_ROOT . '/app/Models/Campaign.php');

assertTrue(
    str_contains($schemaSql, 'sponsored_campaigns'),
    'schema.sql defines sponsored_campaigns table'
);
assertTrue(
    str_contains($promoCtrlCode, 'requireVerifiedBusiness') &&
    str_contains($promoCtrlCode, "'is_sponsored' => true") &&
    str_contains($promoCtrlCode, "'sponsor_label' => 'Sponsored'"),
    'PromotionController enforces requireVerifiedBusiness and labels campaigns is_sponsored: true / Sponsored'
);
assertTrue(
    str_contains($campaignCode, 'listActiveSponsored') && str_contains($campaignCode, 'recordMetric'),
    'Campaign model implements listActiveSponsored and recordMetric'
);
assertTrue(
    str_contains($routesCode, '/api/promotions') &&
    str_contains($routesCode, 'PromotionController') &&
    str_contains($jsCode, '/api/promotions'),
    'Stage 3 route /api/promotions wired to PromotionController and present in b2b-api.js'
);

echo "\n=== 9. PWA Manifest, Service Worker & Mobile Responsiveness ===\n";

$b2bPublic = B2B_ROOT . '/public';
$b2bManifestPath = $b2bPublic . '/manifest.json';
assertTrue(is_file($b2bManifestPath), 'b2b-platform/public/manifest.json exists');
$b2bManifest = json_decode((string) file_get_contents($b2bManifestPath), true);
assertTrue(is_array($b2bManifest) && !empty($b2bManifest['name']) && !empty($b2bManifest['icons']), 'B2B manifest.json is valid JSON with name and icons');
assertTrue(is_file($b2bPublic . '/sw.js'), 'b2b-platform/public/sw.js exists');
assertTrue(is_file($b2bPublic . '/offline.html'), 'b2b-platform/public/offline.html exists');
assertTrue(is_file($b2bPublic . '/assets/icons/icon-192.svg'), 'B2B icon-192.svg exists');
assertTrue(is_file($b2bPublic . '/assets/icons/icon-512.svg'), 'B2B icon-512.svg exists');

$b2bCss = (string) file_get_contents($b2bPublic . '/assets/css/b2b.css');
assertTrue(str_contains($b2bCss, '768px') && str_contains($b2bCss, '480px'), 'b2b.css defines 768px and 480px mobile breakpoints');
assertTrue(str_contains($jsCode, 'initPwaInstaller') && str_contains($jsCode, 'beforeinstallprompt'), 'b2b-api.js implements initPwaInstaller and beforeinstallprompt');

$b2bHtmlPages = [
    'customer/index.html',
    'business/register.html',
    'business/profile.html',
    'business/rfq.html',
    'business/orders.html',
    'business/reports.html',
    'seller/dashboard.html',
    'seller/orders.html',
    'admin/verifications.html',
    'admin/operations.html',
    'offline.html',
];
foreach ($b2bHtmlPages as $relPage) {
    $html = (string) file_get_contents($b2bPublic . '/' . $relPage);
    $hasMeta = str_contains($html, 'name="viewport"') && str_contains($html, 'viewport-fit=cover') && str_contains($html, 'rel="manifest"');
    $hasJs = $relPage === 'offline.html' || str_contains($html, 'b2b-api.js');
    assertTrue($hasMeta && $hasJs, "B2B page {$relPage} has viewport-fit=cover, manifest link, and b2b-api.js");
}

echo "\n=== Summary ===\n";
echo "PASSED={$passed} FAILED={$failed}\n";
exit($failed > 0 ? 1 : 0);
