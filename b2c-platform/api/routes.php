<?php
declare(strict_types=1);

/**
 * KSR GURU JI B2C Consumer Marketplace - /api/* Router
 */

use B2C\Controllers\AdminB2cController;
use B2C\Controllers\CartController;
use B2C\Controllers\CatalogueController;
use B2C\Controllers\CheckoutController;
use B2C\Controllers\CustomerAuthController;
use B2C\Controllers\DeliveryController;
use B2C\Controllers\EngagementController;
use B2C\Controllers\OrderController;
use B2C\Controllers\SupportAiController;
use B2C\Controllers\WishlistController;
use B2C\Helpers\Response;
use B2C\Middleware\CsrfMiddleware;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$cleanPath = '/' . trim((string) ($path ?? '/api'), '/');

CsrfMiddleware::handle();

// 1. Health & Reference
if ($method === 'GET' && ($cleanPath === '/api' || $cleanPath === '/api/health')) {
    Response::success(['status' => 'ok', 'service' => 'KSR GURU JI B2C API'], 'B2C API is healthy.');
}
if ($method === 'GET' && $cleanPath === '/api/categories') {
    (new CatalogueController())->listCategories();
}

// 2. Customer Auth & Account
if ($method === 'POST' && $cleanPath === '/api/auth/register') {
    (new CustomerAuthController())->register();
}
if ($method === 'POST' && $cleanPath === '/api/auth/login') {
    (new CustomerAuthController())->login();
}
if ($method === 'POST' && $cleanPath === '/api/auth/logout') {
    (new CustomerAuthController())->logout();
}
if ($method === 'POST' && $cleanPath === '/api/auth/verify-otp') {
    (new CustomerAuthController())->verifyOtp();
}
if ($method === 'GET' && $cleanPath === '/api/account/me') {
    (new CustomerAuthController())->me();
}
if ($method === 'POST' && $cleanPath === '/api/account/addresses') {
    (new CustomerAuthController())->addAddress();
}

// 3. Catalogue & Shops
if ($method === 'GET' && $cleanPath === '/api/shops') {
    (new CatalogueController())->listShops();
}
if ($method === 'GET' && preg_match('#^/api/shops/(\d+)$#', $cleanPath, $m)) {
    (new CatalogueController())->getShop((int) $m[1]);
}
if ($method === 'GET' && $cleanPath === '/api/products') {
    (new CatalogueController())->listProducts();
}
if ($method === 'GET' && preg_match('#^/api/products/(\d+)$#', $cleanPath, $m)) {
    (new CatalogueController())->getProduct((int) $m[1]);
}

// 4. Multi-Shop Cart & 10-Point Validation
if ($method === 'GET' && $cleanPath === '/api/cart') {
    (new CartController())->getCart();
}
if ($method === 'POST' && $cleanPath === '/api/cart/items') {
    (new CartController())->addItem();
}
if ($method === 'PUT' && preg_match('#^/api/cart/items/(\d+)$#', $cleanPath, $m)) {
    (new CartController())->updateItem((int) $m[1]);
}
if ($method === 'DELETE' && preg_match('#^/api/cart/items/(\d+)$#', $cleanPath, $m)) {
    (new CartController())->removeItem((int) $m[1]);
}
if ($method === 'POST' && $cleanPath === '/api/cart/validate') {
    (new CartController())->validate();
}

// 5. Idempotent Checkout & Orders
if ($method === 'POST' && $cleanPath === '/api/checkout') {
    (new CheckoutController())->checkout();
}
if ($method === 'GET' && $cleanPath === '/api/orders') {
    (new OrderController())->listOrders();
}
if ($method === 'GET' && preg_match('#^/api/orders/(\d+)$#', $cleanPath, $m)) {
    (new OrderController())->getOrder((int) $m[1]);
}

// 6. Wishlist
if ($method === 'GET' && $cleanPath === '/api/wishlist') {
    (new WishlistController())->getWishlist();
}
if ($method === 'POST' && $cleanPath === '/api/wishlist/items') {
    (new WishlistController())->addItem();
}
if ($method === 'DELETE' && preg_match('#^/api/wishlist/items/(\d+)$#', $cleanPath, $m)) {
    (new WishlistController())->removeItem((int) $m[1]);
}

// 7. Stage 2: Delivery Tracking & Seller Fulfillment
if ($method === 'GET' && preg_match('#^/api/orders/(\d+)/tracking$#', $cleanPath, $m)) {
    (new DeliveryController())->getOrderTracking((int) $m[1]);
}
if ($method === 'GET' && $cleanPath === '/api/seller/orders') {
    (new DeliveryController())->listSellerOrders();
}
if ($method === 'POST' && preg_match('#^/api/seller/orders/(\d+)/status$#', $cleanPath, $m)) {
    (new DeliveryController())->updateSellerOrderStatus((int) $m[1]);
}
if ($method === 'POST' && $cleanPath === '/api/delivery/assign') {
    (new DeliveryController())->assignDelivery();
}

// 8. Stage 2: Coupons, Loyalty, Reviews, Returns, Tickets & Notifications
if ($method === 'POST' && $cleanPath === '/api/coupons/apply') {
    (new EngagementController())->applyCoupon();
}
if ($method === 'GET' && $cleanPath === '/api/loyalty/me') {
    (new EngagementController())->getMyLoyalty();
}
if ($method === 'GET' && $cleanPath === '/api/reviews') {
    (new EngagementController())->listReviews();
}
if ($method === 'POST' && $cleanPath === '/api/reviews') {
    (new EngagementController())->createReview();
}
if ($method === 'POST' && $cleanPath === '/api/returns') {
    (new EngagementController())->createReturn();
}
if ($method === 'GET' && $cleanPath === '/api/support-tickets') {
    (new EngagementController())->listTickets();
}
if ($method === 'POST' && $cleanPath === '/api/support-tickets') {
    (new EngagementController())->createTicket();
}
if ($method === 'GET' && $cleanPath === '/api/notifications') {
    (new EngagementController())->listNotifications();
}
if ($method === 'POST' && preg_match('#^/api/notifications/(\d+)/read$#', $cleanPath, $m)) {
    (new EngagementController())->markNotificationRead((int) $m[1]);
}

// 9. Stage 2: B2C Admin Operations
if ($method === 'GET' && $cleanPath === '/api/admin/overview') {
    (new AdminB2cController())->overview();
}
if ($method === 'GET' && $cleanPath === '/api/admin/orders') {
    (new AdminB2cController())->listOrders();
}
if ($method === 'POST' && preg_match('#^/api/admin/refunds/(\d+)/approve$#', $cleanPath, $m)) {
    (new AdminB2cController())->approveRefund((int) $m[1]);
}
if ($method === 'POST' && $cleanPath === '/api/admin/coupons') {
    (new AdminB2cController())->createCoupon();
}

// 10. Stage 3: AI Support, WhatsApp Preview & B2B Bridge
if ($method === 'POST' && $cleanPath === '/api/ai/assist') {
    (new SupportAiController())->assist();
}
if ($method === 'POST' && $cleanPath === '/api/whatsapp/preview') {
    (new SupportAiController())->previewWhatsApp();
}
if ($method === 'GET' && $cleanPath === '/api/b2b-bridge/catalogue') {
    (new CatalogueController())->b2bBridgeCatalogue();
}

Response::error('B2C API endpoint not found.', 404, ['method' => $method, 'path' => $cleanPath], 'NOT_FOUND');
