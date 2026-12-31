<?php
declare(strict_types=1);

/**
 * KSR GURU JI B2B Marketplace - /api/* Router
 * Loaded by public/index.php with $path and $appConfig in scope.
 */

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\BusinessController;
use App\Controllers\DeliveryController;
use App\Controllers\InventoryController;
use App\Controllers\InvoiceController;
use App\Controllers\PaymentController;
use App\Controllers\PricingController;
use App\Controllers\ProductController;
use App\Controllers\PromotionController;
use App\Controllers\PurchaseOrderController;
use App\Controllers\QuotationController;
use App\Controllers\ReportController;
use App\Controllers\RfqController;
use App\Controllers\SettlementController;
use App\Controllers\SupplierController;
use App\Controllers\SupportController;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Middleware\CsrfMiddleware;
use App\Models\Category;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$cleanPath = '/' . trim((string) ($path ?? '/api'), '/');

// Enforce CSRF on cookie-session state-changing requests (Bearer token requests bypass automatically)
CsrfMiddleware::handle();

// Health check
if ($method === 'GET' && ($cleanPath === '/api' || $cleanPath === '/api/health')) {
    Response::success(['status' => 'ok', 'service' => 'KSR GURU JI B2B API'], 'API is healthy.');
}

// Reference endpoints: Categories & Units
if ($method === 'GET' && $cleanPath === '/api/categories') {
    $categories = (new Category())->getAllActive();
    Response::success(['items' => $categories]);
}

if ($method === 'GET' && $cleanPath === '/api/units') {
    $pdo = Database::getInstance()->getConnection();
    $units = $pdo->query('SELECT * FROM product_units WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    Response::success(['items' => $units]);
}

// 1. Auth routes
if ($method === 'POST' && $cleanPath === '/api/auth/register') {
    (new AuthController())->register();
}
if ($method === 'POST' && $cleanPath === '/api/auth/login') {
    (new AuthController())->login();
}
if ($method === 'POST' && $cleanPath === '/api/auth/logout') {
    (new AuthController())->logout();
}
if ($method === 'POST' && $cleanPath === '/api/auth/verify-otp') {
    (new AuthController())->verifyOtp();
}

// 2. Business & Verification routes
if ($method === 'POST' && ($cleanPath === '/api/businesses' || $cleanPath === '/api/business/register')) {
    (new BusinessController())->register();
}
if ($method === 'GET' && ($cleanPath === '/api/businesses/me' || $cleanPath === '/api/business/profile')) {
    (new BusinessController())->getProfile();
}
if ($method === 'PUT' && preg_match('#^/api/businesses/(\d+)$#', $cleanPath, $m)) {
    (new BusinessController())->updateProfile((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/businesses/(\d+)/documents$#', $cleanPath, $m)) {
    (new BusinessController())->uploadDocuments((int) $m[1]);
}
if ($method === 'GET' && preg_match('#^/api/businesses/(\d+)/verification-status$#', $cleanPath, $m)) {
    (new BusinessController())->getVerificationStatus((int) $m[1]);
}

// 3. Admin Verification routes (RBAC)
if ($method === 'GET' && $cleanPath === '/api/admin/businesses') {
    (new AdminController())->listBusinesses();
}
if ($method === 'POST' && preg_match('#^/api/admin/businesses/(\d+)/approve$#', $cleanPath, $m)) {
    (new AdminController())->approveBusiness((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/admin/businesses/(\d+)/reject$#', $cleanPath, $m)) {
    (new AdminController())->rejectBusiness((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/admin/businesses/(\d+)/suspend$#', $cleanPath, $m)) {
    (new AdminController())->suspendBusiness((int) $m[1]);
}

// 4. Supplier routes
if ($method === 'GET' && $cleanPath === '/api/suppliers') {
    (new SupplierController())->listSuppliers();
}
if ($method === 'POST' && $cleanPath === '/api/suppliers/register') {
    (new SupplierController())->registerSupplier();
}
if ($method === 'GET' && preg_match('#^/api/suppliers/(\d+)$#', $cleanPath, $m)) {
    (new SupplierController())->getSupplier((int) $m[1]);
}

// 5. Product routes
if ($method === 'GET' && $cleanPath === '/api/products') {
    (new ProductController())->listProducts();
}
if ($method === 'POST' && $cleanPath === '/api/products') {
    (new ProductController())->createProduct();
}
if ($method === 'GET' && preg_match('#^/api/products/(\d+)$#', $cleanPath, $m)) {
    (new ProductController())->getProduct((int) $m[1]);
}
if ($method === 'PUT' && preg_match('#^/api/products/(\d+)$#', $cleanPath, $m)) {
    (new ProductController())->updateProduct((int) $m[1]);
}

// 6. Pricing routes
if ($method === 'GET' && preg_match('#^/api/products/(\d+)/prices$#', $cleanPath, $m)) {
    (new PricingController())->getPrices((int) $m[1]);
}
if ($method === 'PUT' && preg_match('#^/api/products/(\d+)/prices$#', $cleanPath, $m)) {
    (new PricingController())->upsertPriceTiers((int) $m[1]);
}

// 7. Inventory routes
if ($method === 'GET' && $cleanPath === '/api/inventory') {
    (new InventoryController())->getInventory();
}
if ($method === 'POST' && $cleanPath === '/api/inventory/adjust') {
    (new InventoryController())->adjustInventory();
}

// 8. Phase 2: RFQs & Quotations
if ($method === 'POST' && $cleanPath === '/api/rfqs') {
    (new RfqController())->createRfq();
}
if ($method === 'GET' && $cleanPath === '/api/rfqs') {
    (new RfqController())->listRfqs();
}
if ($method === 'GET' && preg_match('#^/api/rfqs/(\d+)$#', $cleanPath, $m)) {
    (new RfqController())->getRfq((int) $m[1]);
}
if ($method === 'POST' && $cleanPath === '/api/quotations') {
    (new QuotationController())->createQuotation();
}
if ($method === 'GET' && preg_match('#^/api/quotations/(\d+)$#', $cleanPath, $m)) {
    (new QuotationController())->getQuotation((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/quotations/(\d+)/accept$#', $cleanPath, $m)) {
    (new QuotationController())->acceptQuotation((int) $m[1]);
}

// 9. Phase 2: Purchase Orders
if ($method === 'POST' && $cleanPath === '/api/purchase-orders') {
    (new PurchaseOrderController())->createPo();
}
if ($method === 'GET' && $cleanPath === '/api/purchase-orders') {
    (new PurchaseOrderController())->listPos();
}
if ($method === 'GET' && preg_match('#^/api/purchase-orders/(\d+)$#', $cleanPath, $m)) {
    (new PurchaseOrderController())->getPo((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/purchase-orders/(\d+)/approve$#', $cleanPath, $m)) {
    (new PurchaseOrderController())->approvePo((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/purchase-orders/(\d+)/status$#', $cleanPath, $m)) {
    (new PurchaseOrderController())->updatePoStatus((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/purchase-orders/(\d+)/cancel$#', $cleanPath, $m)) {
    (new PurchaseOrderController())->cancelPo((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/purchase-orders/(\d+)/invoice$#', $cleanPath, $m)) {
    (new InvoiceController())->generateForPo((int) $m[1]);
}

// 10. Phase 2: GST Tax Invoices
if ($method === 'GET' && $cleanPath === '/api/invoices') {
    (new InvoiceController())->listInvoices();
}
if ($method === 'GET' && preg_match('#^/api/invoices/(\d+)$#', $cleanPath, $m)) {
    (new InvoiceController())->getInvoice((int) $m[1]);
}

// 11. Phase 2: Payments & B2B Credit
if ($method === 'POST' && $cleanPath === '/api/payments') {
    (new PaymentController())->createPayment();
}
if ($method === 'GET' && preg_match('#^/api/payments/(\d+)$#', $cleanPath, $m)) {
    (new PaymentController())->getPayment((int) $m[1]);
}
if ($method === 'GET' && $cleanPath === '/api/credit-accounts/me') {
    (new PaymentController())->getMyCreditAccount();
}

// 12. Phase 2: Shipments, Goods Receipts, Returns & Disputes
if ($method === 'GET' && $cleanPath === '/api/shipments') {
    (new DeliveryController())->listShipments();
}
if ($method === 'POST' && $cleanPath === '/api/shipments') {
    (new DeliveryController())->createShipment();
}
if ($method === 'GET' && preg_match('#^/api/shipments/(\d+)$#', $cleanPath, $m)) {
    (new DeliveryController())->getShipment((int) $m[1]);
}
if ($method === 'POST' && preg_match('#^/api/shipments/(\d+)/goods-receipt$#', $cleanPath, $m)) {
    (new DeliveryController())->createGoodsReceipt((int) $m[1]);
}
if ($method === 'POST' && $cleanPath === '/api/returns') {
    (new DeliveryController())->createReturn();
}
if ($method === 'GET' && $cleanPath === '/api/disputes') {
    (new DeliveryController())->listDisputes();
}
if ($method === 'POST' && $cleanPath === '/api/disputes') {
    (new DeliveryController())->createDispute();
}

// 13. Phase 3: Analytics, Reports & CSV Export
if ($method === 'GET' && $cleanPath === '/api/reports/buyer') {
    (new ReportController())->buyerReport();
}
if ($method === 'GET' && $cleanPath === '/api/reports/seller') {
    (new ReportController())->sellerReport();
}
if ($method === 'GET' && $cleanPath === '/api/reports/admin') {
    (new ReportController())->adminReport();
}
if ($method === 'GET' && $cleanPath === '/api/reports/export') {
    (new ReportController())->exportCsv();
}

// 14. Phase 3: Seller Settlements
if ($method === 'GET' && $cleanPath === '/api/settlements') {
    (new SettlementController())->listSettlements();
}
if ($method === 'POST' && $cleanPath === '/api/settlements') {
    (new SettlementController())->createSettlement();
}
if ($method === 'POST' && preg_match('#^/api/settlements/(\d+)/release$#', $cleanPath, $m)) {
    (new SettlementController())->releaseSettlement((int) $m[1]);
}

// 15. Phase 3: Notifications, Support Tickets & WhatsApp Preview
if ($method === 'GET' && $cleanPath === '/api/notifications') {
    (new SupportController())->listNotifications();
}
if ($method === 'POST' && preg_match('#^/api/notifications/(\d+)/read$#', $cleanPath, $m)) {
    (new SupportController())->markNotificationRead((int) $m[1]);
}
if ($method === 'GET' && $cleanPath === '/api/support-tickets') {
    (new SupportController())->listTickets();
}
if ($method === 'POST' && $cleanPath === '/api/support-tickets') {
    (new SupportController())->createTicket();
}
if ($method === 'POST' && $cleanPath === '/api/whatsapp/preview') {
    (new SupportController())->previewWhatsApp();
}

// 16. Phase 3: Bulk CSV Product Import
if ($method === 'POST' && $cleanPath === '/api/products/bulk-csv') {
    (new ProductController())->bulkImportCsv();
}

// 17. Stage 3: B2B Sponsored Promotions
if ($method === 'GET' && $cleanPath === '/api/promotions') {
    (new PromotionController())->listPromotions();
}
if ($method === 'POST' && $cleanPath === '/api/promotions') {
    (new PromotionController())->createPromotion();
}
if ($method === 'POST' && preg_match('#^/api/promotions/(\d+)/event$#', $cleanPath, $m)) {
    (new PromotionController())->recordEvent((int) $m[1]);
}

Response::error('API endpoint not found.', 404, ['method' => $method, 'path' => $cleanPath], 'NOT_FOUND');
