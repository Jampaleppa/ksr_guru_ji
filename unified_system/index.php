<?php
/**
 * KSR GURU JI - Unified Suggestions & Smart Multi-Item Ordering System
 * Main customer-facing page with category-wise product display
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/helpers.php';

session_start();

// Get cart count
$cartCount = 0;
if (function_exists('get_cart_count')) {
    $cartCount = get_cart_count();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KSR GURU JI - Unified Ordering System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/unified.css" rel="stylesheet">
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-custom sticky-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="index.php">
                <img src="../assets/logo-ksr-guru-ji.jpeg" alt="KSR GURU JI" height="40" class="me-2 rounded">
                <span class="fw-bold text-primary">KSR GURU JI</span>
            </a>
            
            <div class="collapse navbar-collapse">
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item">
                        <a class="nav-link" href="#categories">Categories</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#products">Products</a>
                    </li>
                    <li class="nav-item">
                        <button class="btn btn-primary position-relative" id="cartBtn" aria-label="Shopping Cart">
                            <i class="bi bi-cart3"></i>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="cartCount"><?= $cartCount ?></span>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Category Filter Pills -->
    <section class="py-4 bg-white border-bottom" id="categories">
        <div class="container">
            <h2 class="h5 mb-3">Shop by Category</h2>
            <div class="d-flex flex-wrap gap-2" id="categoryPills" role="tablist">
                <button class="category-pill active" data-category="all" role="tab" aria-selected="true">All Categories</button>
            </div>
        </div>
    </section>

    <!-- Products Grid -->
    <section class="py-5" id="products">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="h4 mb-0">Products</h2>
                <div class="d-flex gap-2">
                    <select class="form-select form-select-sm" id="sortSelect" style="width: auto;">
                        <option value="name">Sort by Name</option>
                        <option value="price_asc">Price: Low to High</option>
                        <option value="price_desc">Price: High to Low</option>
                        <option value="newest">Newest First</option>
                    </select>
                    <input type="search" class="form-control form-control-sm" id="searchInput" placeholder="Search products..." style="width: 250px;">
                </div>
            </div>
            
            <div class="row g-3" id="productsGrid">
                <!-- Products loaded via JS -->
            </div>
            
            <div class="text-center mt-4" id="loadMoreContainer" style="display: none;">
                <button class="btn btn-outline-primary" id="loadMoreBtn">Load More</button>
            </div>
        </div>
    </section>

    <!-- Cart Sidebar -->
    <div class="cart-backdrop" id="cartBackdrop"></div>
    <aside class="cart-sidebar" id="cartSidebar" aria-label="Shopping Cart">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Your Cart</h5>
            <button class="btn btn-sm btn-link text-muted" id="closeCartBtn">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="flex-grow-1 overflow-auto p-3" id="cartItems">
            <div class="text-center text-muted py-5" id="emptyCartMsg">
                <i class="bi bi-cart-x display-1"></i>
                <p class="mt-2">Your cart is empty</p>
            </div>
        </div>
        <div class="p-3 border-top" id="cartSummary" style="display: none;">
            <div class="d-flex justify-content-between mb-2">
                <span>Subtotal</span>
                <span id="cartSubtotal">₹0.00</span>
            </div>
            <div class="d-flex justify-content-between mb-2">
                <span>Delivery</span>
                <span id="cartDelivery">₹15.00</span>
            </div>
            <div class="d-flex justify-content-between mb-2 fw-bold">
                <span>Total</span>
                <span id="cartTotal">₹0.00</span>
            </div>
            <a href="checkout.php" class="btn btn-primary w-100 mt-3" id="checkoutBtn">Proceed to Checkout</a>
        </div>
    </aside>

    <!-- Product Quick View Modal -->
    <div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Product Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="modalBody">
                    <!-- Filled by JS -->
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastContainer">
        <div class="toast" role="alert" aria-live="assertive" aria-atomic="true" id="toastEl">
            <div class="toast-header">
                <strong class="me-auto" id="toastTitle">Notification</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
            </div>
            <div class="toast-body" id="toastBody"></div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/unified.js"></script>
</body>
</html>