<?php
declare(strict_types=1);

/**
 * KSR GURU JI B2C Stage 1 - Automated Verification & Unit Test Suite
 * Run: php b2c-platform/tests/run_tests.php
 */

define('B2C_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'B2C\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = B2C_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use B2C\Controllers\AdminB2cController;
use B2C\Controllers\SupportAiController;
use B2C\Models\AiSupportLog;
use B2C\Models\Cart;
use B2C\Models\Order;
use B2C\Models\Product;
use B2C\Models\Promotion;
use B2C\Models\ReturnRefund;
use B2C\Services\CartValidationService;
use B2C\Services\LoyaltyCouponService;
use B2C\Services\RefundReturnService;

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

echo "=== 1. B2C Schema (31 Tables) & Seed Verification ===\n";
$schemaPath = B2C_ROOT . '/database/schema.sql';
$seedPath = B2C_ROOT . '/database/seeds/seed_b2c_initial.sql';
assertTrue(is_file($schemaPath), 'b2c-platform/database/schema.sql exists');
assertTrue(is_file($seedPath), 'b2c-platform/database/seeds/seed_b2c_initial.sql exists');

$schemaSql = (string) file_get_contents($schemaPath);
preg_match_all('/CREATE TABLE(?:\s+IF NOT EXISTS)?\s+`?([a-zA-Z0-9_]+)`?\s*\(/i', $schemaSql, $m);
$foundTables = $m[1] ?? [];
$expectedTables = [
    'customers', 'customer_addresses', 'customer_preferences', 'shops', 'sellers',
    'categories', 'products', 'product_variants', 'product_images', 'inventory',
    'carts', 'cart_items', 'wishlists', 'wishlist_items', 'orders', 'seller_orders',
    'order_items', 'payments', 'payment_transactions', 'refunds',
    'delivery_assignments', 'delivery_tracking', 'coupons', 'loyalty_accounts',
    'loyalty_transactions', 'referrals', 'reviews', 'support_tickets',
    'notifications', 'customer_devices', 'audit_logs',
];
$missing = array_diff($expectedTables, $foundTables);
assertEquals(31, count($foundTables), 'B2C schema.sql defines all 31 tables');
assertEquals([], array_values($missing), 'No missing B2C blueprint tables in schema.sql');
assertTrue(str_contains($schemaSql, 'idempotency_key'), 'B2C schema.sql includes idempotency_key columns');
assertTrue(
    str_contains($schemaSql, 'b2b_seller_id') && str_contains($schemaSql, 'b2b_product_id'),
    'B2C schema.sql includes b2b_seller_id and b2b_product_id bridge columns'
);

$seedSql = (string) file_get_contents($seedPath);
$expectedCategories = [
    'Grocery & Food', 'Fruits & Vegetables', 'Dairy & Bakery', 'Household',
    'Fashion', 'Electronics', 'Books & Education', 'Hardware',
    'Home & Kitchen', 'Beauty & Personal Care', 'Pet Supplies', 'Agriculture',
];
$missingCats = array_filter($expectedCategories, static fn (string $c): bool => stripos($seedSql, $c) === false);
assertEquals([], array_values($missingCats), 'seed_b2c_initial.sql covers all 12 B2C categories');

echo "\n=== 2. CartValidationService (10-Point Error Prevention) ===\n";

class StubCartModel extends Cart
{
    public function __construct() {}
}

$cartSvc = new CartValidationService(new StubCartModel());

$sampleItems = [
    // Valid item from Shop 1 (below free delivery threshold 499 -> 29 delivery fee)
    [
        'id' => 1,
        'shop_id' => 1,
        'seller_id' => 1,
        'shop_name' => 'Gajendragad Kirana',
        'seller_name' => 'KSR Retail',
        'product_id' => 101,
        'product_name' => 'Basmati Rice 5kg',
        'product_sku' => 'B2C-RICE-5KG',
        'qty' => 1,
        'unit_price_snapshot' => 10.00, // tampered browser price should be ignored
        'live_price' => 400.00,
        'variant_price' => null,
        'tax_rate' => 5.0,
        'product_status' => 'active',
        'product_deleted_at' => null,
        'shop_status' => 'active',
        'shop_deleted_at' => null,
        'seller_status' => 'active',
        'seller_verification_status' => 'approved',
        'variant_id' => null,
        'available_stock' => 10,
    ],
    // Valid item from Shop 2 (above free delivery threshold 499 -> 0 delivery fee)
    [
        'id' => 2,
        'shop_id' => 2,
        'seller_id' => 2,
        'shop_name' => 'Gadag Fresh Dairy',
        'seller_name' => 'Nandini Hub',
        'product_id' => 102,
        'product_name' => 'Pure Ghee 1L',
        'product_sku' => 'B2C-GHEE-1L',
        'qty' => 1,
        'unit_price_snapshot' => 600.00,
        'live_price' => 600.00,
        'variant_price' => null,
        'tax_rate' => 12.0,
        'product_status' => 'active',
        'product_deleted_at' => null,
        'shop_status' => 'active',
        'shop_deleted_at' => null,
        'seller_status' => 'active',
        'seller_verification_status' => 'approved',
        'variant_id' => null,
        'available_stock' => 5,
    ],
    // Unavailable item: unverified seller (must be isolated without wiping valid items)
    [
        'id' => 3,
        'shop_id' => 3,
        'seller_id' => 3,
        'shop_name' => 'Unverified Shop',
        'seller_name' => 'Pending Seller',
        'product_id' => 103,
        'product_name' => 'Unverified Masala',
        'product_sku' => 'B2C-MAS-1',
        'qty' => 2,
        'live_price' => 100.00,
        'variant_price' => null,
        'tax_rate' => 5.0,
        'product_status' => 'active',
        'product_deleted_at' => null,
        'shop_status' => 'active',
        'shop_deleted_at' => null,
        'seller_status' => 'active',
        'seller_verification_status' => 'pending',
        'variant_id' => null,
        'available_stock' => 20,
    ],
    // Unavailable item: insufficient stock
    [
        'id' => 4,
        'shop_id' => 1,
        'seller_id' => 1,
        'shop_name' => 'Gajendragad Kirana',
        'seller_name' => 'KSR Retail',
        'product_id' => 104,
        'product_name' => 'Limited Oil Tin',
        'product_sku' => 'B2C-OIL-1',
        'qty' => 5,
        'live_price' => 200.00,
        'variant_price' => null,
        'tax_rate' => 5.0,
        'product_status' => 'active',
        'product_deleted_at' => null,
        'shop_status' => 'active',
        'shop_deleted_at' => null,
        'seller_status' => 'active',
        'seller_verification_status' => 'approved',
        'variant_id' => null,
        'available_stock' => 2,
    ],
];

$eval = $cartSvc->evaluateItems($sampleItems);
assertEquals(false, $eval['valid'], 'Partial failure sets valid = false');
assertEquals(2, count($eval['valid_items']), 'Preserves both valid items when 2 others fail');
assertEquals(2, count($eval['unavailable_items']), 'Isolates 2 unavailable items individually');
assertEquals(2, count($eval['shop_groups']), 'Groups valid items into 2 separate shop groups');
assertEquals(400.0, $eval['valid_items'][0]['unit_price'], 'Recalculates live price server-side (ignores tampered 10.00 snapshot)');
assertEquals(1000.0, $eval['summary']['subtotal'], 'Subtotal = 400 + 600 = 1000.00');
assertEquals(29.0, $eval['summary']['delivery_fee'], 'Delivery fee = 29.00 (Shop 1 < 499) + 0.00 (Shop 2 >= 499)');
assertEquals(10.0, $eval['summary']['platform_fee'], 'Platform fee = 1% of 400 (4.00) + 1% of 600 (6.00) = 10.00');
assertEquals(92.0, $eval['summary']['tax'], 'Tax = 5% of 400 (20.00) + 12% of 600 (72.00) = 92.00');
assertEquals(1131.0, $eval['summary']['final_payable'], 'Final payable = 1000 + 10 + 29 + 92 = 1131.00');

echo "\n=== 3. CheckoutService & Security Checks ===\n";
$checkoutCode = (string) file_get_contents(B2C_ROOT . '/app/Services/CheckoutService.php');
assertTrue(
    str_contains($checkoutCode, 'findByIdempotencyKey') && str_contains($checkoutCode, 'idempotent_replay'),
    'CheckoutService enforces idempotency_key replay protection'
);
assertTrue(
    str_contains($checkoutCode, 'createParentOrder') && str_contains($checkoutCode, 'createSellerOrder'),
    'CheckoutService splits parent order into seller-wise seller_orders'
);
assertTrue(
    str_contains($checkoutCode, 'reserveInventoryForItems'),
    'CheckoutService reserves inventory transactionally'
);
assertTrue(
    str_contains($checkoutCode, "\$initialPaymentStatus = 'pending'"),
    'CheckoutService keeps initial UPI/COD payment status pending (never auto-marks paid)'
);

echo "\n=== 4. B2C Route / Controller / UI Consistency ===\n";
$routesCode = (string) file_get_contents(B2C_ROOT . '/api/routes.php');
$jsCode = (string) file_get_contents(B2C_ROOT . '/public/assets/js/b2c-api.js');

$b2cRoutes = [
    '/api/health' => 'Response::success',
    '/api/categories' => 'CatalogueController',
    '/api/auth/register' => 'CustomerAuthController',
    '/api/auth/login' => 'CustomerAuthController',
    '/api/auth/logout' => 'CustomerAuthController',
    '/api/auth/verify-otp' => 'CustomerAuthController',
    '/api/account/me' => 'CustomerAuthController',
    '/api/account/addresses' => 'CustomerAuthController',
    '/api/shops' => 'CatalogueController',
    '/api/products' => 'CatalogueController',
    '/api/cart' => 'CartController',
    '/api/cart/validate' => 'CartController',
    '/api/checkout' => 'CheckoutController',
    '/api/orders' => 'OrderController',
    '/api/wishlist' => 'WishlistController',
];
foreach ($b2cRoutes as $ep => $ctrl) {
    assertTrue(
        str_contains($routesCode, $ep) && str_contains($routesCode, $ctrl) && str_contains($jsCode, $ep),
        "B2C route {$ep} wired to {$ctrl} and present in b2c-api.js"
    );
}

assertTrue(
    str_contains($jsCode, 'kn: {') && str_contains($jsCode, 'nav_cart:'),
    'b2c-api.js includes English/Kannada (kn) i18n dictionary and mobile bottom nav'
);

$indexHtml = (string) file_get_contents(B2C_ROOT . '/public/index.html');
assertTrue(
    str_contains($indexHtml, 'b2b-platform/public/customer/index.html'),
    'b2c-platform/public/index.html links to Wholesale B2B portal'
);

echo "\n=== 5. B2C Stage 2 LoyaltyCouponService, RefundReturnService, Admin Metrics & Endpoints ===\n";

$stage2Seed = B2C_ROOT . '/database/seeds/seed_b2c_stage2.sql';
assertTrue(is_file($stage2Seed), 'seed_b2c_stage2.sql exists');

class StubPromotionModel extends Promotion
{
    public function __construct() {}
}
class StubReturnRefundModel extends ReturnRefund
{
    public function __construct() {}
}
class StubOrderModel extends Order
{
    public function __construct() {}
}

// 5a. LoyaltyCouponService evaluation
$loyaltySvc = new LoyaltyCouponService(new StubPromotionModel());
$percentCoupon = [
    'code' => 'KSR10',
    'discount_type' => 'percent',
    'discount_value' => 10,
    'max_discount' => 150,
    'min_order_amount' => 500,
    'usage_limit' => 100,
    'used_count' => 10,
    'is_active' => 1,
    'deleted_at' => null,
];
$cOk = $loyaltySvc->evaluateCoupon($percentCoupon, 2000.0);
assertEquals(true, $cOk['valid'], 'KSR10 coupon valid for INR 2000 subtotal');
assertEquals(150.0, $cOk['discount_amount'], 'Percent coupon caps discount at max_discount 150.00');
assertEquals(1850.0, $cOk['final_subtotal'], 'Final subtotal = 2000 - 150 = 1850.00');

$cBelowMin = $loyaltySvc->evaluateCoupon($percentCoupon, 300.0);
assertEquals(false, $cBelowMin['valid'], 'Coupon rejected below min_order_amount 500');

$cExhausted = $loyaltySvc->evaluateCoupon(array_merge($percentCoupon, ['used_count' => 100]), 1000.0);
assertEquals(false, $cExhausted['valid'], 'Coupon rejected when usage_limit reached');

// 5b. RefundReturnService eligibility & manual approval rule
$refundSvc = new RefundReturnService(new StubReturnRefundModel(), new StubOrderModel());
$rEligible = $refundSvc->validateReturnEligibility(['status' => 'delivered', 'final_payable' => 1200.0], 500.0);
assertEquals(true, $rEligible['eligible'], 'Delivered order is eligible for partial refund');

$rIneligible = $refundSvc->validateReturnEligibility(['status' => 'placed', 'final_payable' => 1200.0], 500.0);
assertEquals(false, $rIneligible['eligible'], 'Placed order is not eligible for return/refund');

$rOverMax = $refundSvc->validateReturnEligibility(['status' => 'delivered', 'final_payable' => 1200.0], 1500.0);
assertEquals(false, $rOverMax['eligible'], 'Refund exceeding final_payable is rejected');

$refundCode = (string) file_get_contents(B2C_ROOT . '/app/Services/RefundReturnService.php');
assertTrue(
    str_contains($refundCode, "'auto_approved' => false"),
    'RefundReturnService enforces auto_approved => false (never auto-approves refunds)'
);

// 5c. AdminB2cController separates 10M target goal from live active metrics
$adminCode = (string) file_get_contents(B2C_ROOT . '/app/Controllers/AdminB2cController.php');
assertTrue(
    str_contains($adminCode, 'TARGET_CUSTOMER_GOAL = 10000000') &&
    str_contains($adminCode, "'target_customer_goal'") &&
    str_contains($adminCode, "'active_customers'") &&
    str_contains($adminCode, "'completed_orders'"),
    'AdminB2cController keeps 10M target_customer_goal separate from active_customers and completed_orders'
);

// 5d. Stage 2 Route / Controller / UI endpoint consistency
$stage2Routes = [
    '/api/coupons/apply' => 'EngagementController',
    '/api/loyalty/me' => 'EngagementController',
    '/api/reviews' => 'EngagementController',
    '/api/returns' => 'EngagementController',
    '/api/support-tickets' => 'EngagementController',
    '/api/notifications' => 'EngagementController',
    '/api/seller/orders' => 'DeliveryController',
    '/api/delivery/assign' => 'DeliveryController',
    '/api/admin/overview' => 'AdminB2cController',
    '/api/admin/orders' => 'AdminB2cController',
    '/api/admin/coupons' => 'AdminB2cController',
];
foreach ($stage2Routes as $ep => $ctrl) {
    assertTrue(
        str_contains($routesCode, $ep) && str_contains($routesCode, $ctrl) && str_contains($jsCode, $ep),
        "B2C Stage 2 route {$ep} wired to {$ctrl} and present in b2c-api.js"
    );
}

echo "\n=== 6. Stage 3 AI Support Guardrails, B2B Bridge & Endpoints ===\n";

class StubAiSupportLogModel extends AiSupportLog
{
    public function __construct() {}
}
class StubProductModel extends Product
{
    public function __construct() {}
    public function searchCatalogue(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return ['items' => [['id' => 1, 'name' => 'Sona Masoori Rice', 'sale_price' => 580.00]]];
    }
}

$aiCtrl = new SupportAiController(new StubAiSupportLogModel(), new StubOrderModel(), new StubProductModel());

$returnAdv = $aiCtrl->buildAdvisoryResponse('return_ai', 'I want a refund', 'en');
assertEquals(false, $returnAdv['auto_approved'], 'Return AI NEVER auto-approves refunds (auto_approved === false)');
assertEquals(true, $returnAdv['requires_human_review'], 'Return AI requires human review');

$emergAdv = $aiCtrl->buildAdvisoryResponse('emergency_services', 'Need ambulance', 'kn');
assertEquals(false, $emergAdv['auto_approved'], 'Emergency AI sets auto_approved === false');
assertTrue(is_array($emergAdv['emergency_contacts']) && count($emergAdv['emergency_contacts']) >= 3, 'Emergency AI returns 112/108/101 contacts');

$searchAdv = $aiCtrl->buildAdvisoryResponse('product_search_ai', 'rice', 'en');
assertEquals(false, $searchAdv['auto_approved'], 'Product Search AI sets auto_approved === false');
assertTrue(count($searchAdv['links']) >= 1, 'Product Search AI returns verified product links');

$supportCode = (string) file_get_contents(B2C_ROOT . '/app/Controllers/SupportAiController.php');
assertTrue(
    str_contains($supportCode, "'auto_approve' => false"),
    'SupportAiController WhatsApp preview sets auto_approve => false'
);

$stage3Routes = [
    '/api/ai/assist' => 'SupportAiController',
    '/api/whatsapp/preview' => 'SupportAiController',
    '/api/b2b-bridge/catalogue' => 'CatalogueController',
];
foreach ($stage3Routes as $ep => $ctrl) {
    assertTrue(
        str_contains($routesCode, $ep) && str_contains($routesCode, $ctrl) && str_contains($jsCode, $ep),
        "B2C Stage 3 route {$ep} wired to {$ctrl} and present in b2c-api.js"
    );
}

echo "\n=== 7. PWA Manifest, Service Worker & Mobile Responsiveness ===\n";

$b2cPublic = B2C_ROOT . '/public';
$b2cManifestPath = $b2cPublic . '/manifest.json';
assertTrue(is_file($b2cManifestPath), 'b2c-platform/public/manifest.json exists');
$b2cManifest = json_decode((string) file_get_contents($b2cManifestPath), true);
assertTrue(is_array($b2cManifest) && !empty($b2cManifest['name']) && !empty($b2cManifest['icons']), 'B2C manifest.json is valid JSON with name and icons');
assertTrue(is_file($b2cPublic . '/sw.js'), 'b2c-platform/public/sw.js exists');
assertTrue(is_file($b2cPublic . '/offline.html'), 'b2c-platform/public/offline.html exists');
assertTrue(is_file($b2cPublic . '/assets/icons/icon-192.svg'), 'B2C icon-192.svg exists');
assertTrue(is_file($b2cPublic . '/assets/icons/icon-512.svg'), 'B2C icon-512.svg exists');

$b2cCss = (string) file_get_contents($b2cPublic . '/assets/css/b2c.css');
assertTrue(str_contains($b2cCss, '768px') && str_contains($b2cCss, '480px'), 'b2c.css defines 768px and 480px mobile breakpoints');
assertTrue(str_contains($jsCode, 'initPwaInstaller') && str_contains($jsCode, 'beforeinstallprompt'), 'b2c-api.js implements initPwaInstaller and beforeinstallprompt');

$b2cHtmlPages = [
    'index.html',
    'product.html',
    'cart.html',
    'account.html',
    'seller-orders.html',
    'admin.html',
    'offline.html',
];
foreach ($b2cHtmlPages as $relPage) {
    $html = (string) file_get_contents($b2cPublic . '/' . $relPage);
    $hasMeta = str_contains($html, 'name="viewport"') && str_contains($html, 'viewport-fit=cover') && str_contains($html, 'rel="manifest"');
    $hasJs = $relPage === 'offline.html' || str_contains($html, 'b2c-api.js');
    assertTrue($hasMeta && $hasJs, "B2C page {$relPage} has viewport-fit=cover, manifest link, and b2c-api.js");
}

echo "\n=== Summary ===\n";
echo "PASSED={$passed} FAILED={$failed}\n";
exit($failed > 0 ? 1 : 0);
