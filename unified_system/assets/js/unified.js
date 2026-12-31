// Unified System Frontend JavaScript
(function() {
    'use strict';

    // State
    let state = {
        products: [],
        filteredProducts: [],
        categories: [],
        currentCategory: 'all',
        searchTerm: '',
        sortBy: 'name',
        currentPage: 1,
        pageSize: 20,
        cart: { items: [], summary: null }
    };

    // DOM Elements
    const elements = {
        categoryPills: document.getElementById('categoryPills'),
        productsGrid: document.getElementById('productsGrid'),
        searchInput: document.getElementById('searchInput'),
        sortSelect: document.getElementById('sortSelect'),
        loadMoreBtn: document.getElementById('loadMoreBtn'),
        loadMoreContainer: document.getElementById('loadMoreContainer'),
        cartBtn: document.getElementById('cartBtn'),
        cartSidebar: document.getElementById('cartSidebar'),
        cartBackdrop: document.getElementById('cartBackdrop'),
        closeCartBtn: document.getElementById('closeCartBtn'),
        cartItems: document.getElementById('cartItems'),
        cartSummary: document.getElementById('cartSummary'),
        emptyCartMsg: document.getElementById('emptyCartMsg'),
        cartCount: document.getElementById('cartCount'),
        cartSubtotal: document.getElementById('cartSubtotal'),
        cartDelivery: document.getElementById('cartDelivery'),
        cartTotal: document.getElementById('cartTotal'),
        checkoutBtn: document.getElementById('checkoutBtn'),
        productModal: new bootstrap.Modal(document.getElementById('productModal')),
        modalTitle: document.getElementById('modalTitle'),
        modalBody: document.getElementById('modalBody'),
        toastEl: document.getElementById('toastEl'),
        toastTitle: document.getElementById('toastTitle'),
        toastBody: document.getElementById('toastBody'),
        toast: new bootstrap.Toast(document.getElementById('toastEl'))
    };

    // API Base URL
    const API_BASE = 'api/';

    // Utility Functions
    function showToast(title, message, type = 'info') {
        elements.toastTitle.textContent = title;
        elements.toastBody.textContent = message;
        elements.toastEl.className = 'toast';
        elements.toastEl.classList.add(`bg-${type}`, 'text-white');
        elements.toast.show();
    }

    function formatPrice(price) {
        return '₹' + Number(price).toFixed(2);
    }

    function debounce(fn, delay) {
        let timeoutId;
        return (...args) => {
            clearTimeout(timeoutId);
            timeoutId = setTimeout(() => fn(...args), delay);
        };
    }

    // API Functions
    async function fetchCategories() {
        try {
            const response = await fetch(`${API_BASE}categories.php`);
            const data = await response.json();
            if (data.success) {
                state.categories = data.data;
                renderCategoryPills();
            }
        } catch (error) {
            console.error('Failed to fetch categories:', error);
        }
    }

    async function fetchProducts() {
        try {
            const response = await fetch(`${API_BASE}products.php?limit=1000`);
            const data = await response.json();
            if (data.success) {
                state.products = data.data;
                applyFilters();
            }
        } catch (error) {
            console.error('Failed to fetch products:', error);
            showToast('Error', 'Failed to load products', 'danger');
        }
    }

    async function fetchCart() {
        try {
            const response = await fetch(`${API_BASE}cart.php`);
            const data = await response.json();
            if (data.success) {
                state.cart = data.data;
                renderCart();
            }
        } catch (error) {
            console.error('Failed to fetch cart:', error);
        }
    }

    async function addToCart(productId, quantity = 1) {
        try {
            const response = await fetch(`${API_BASE}cart.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ product_id: productId, quantity })
            });
            const data = await response.json();
            if (data.success) {
                showToast('Added to Cart', `${data.data.item.name} added to cart`, 'success');
                fetchCart();
            } else {
                showToast('Error', data.message || 'Failed to add to cart', 'danger');
            }
        } catch (error) {
            console.error('Failed to add to cart:', error);
            showToast('Error', 'Failed to add to cart', 'danger');
        }
    }

    async function updateCartQuantity(cartItemId, quantity) {
        try {
            const response = await fetch(`${API_BASE}cart.php`, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ cart_item_id: cartItemId, quantity })
            });
            const data = await response.json();
            if (data.success) {
                fetchCart();
            } else {
                showToast('Error', data.message || 'Failed to update cart', 'danger');
            }
        } catch (error) {
            console.error('Failed to update cart:', error);
        }
    }

    async function removeFromCart(cartItemId) {
        try {
            const response = await fetch(`${API_BASE}cart.php`, {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ cart_item_id: cartItemId })
            });
            const data = await response.json();
            if (data.success) {
                showToast('Removed', 'Item removed from cart', 'info');
                fetchCart();
            } else {
                showToast('Error', data.message || 'Failed to remove item', 'danger');
            }
        } catch (error) {
            console.error('Failed to remove from cart:', error);
        }
    }

    // Render Functions
    function renderCategoryPills() {
        const container = elements.categoryPills;
        const allPill = container.querySelector('[data-category="all"]');
        container.innerHTML = '';
        container.appendChild(allPill);

        state.categories.forEach(cat => {
            const btn = document.createElement('button');
            btn.className = 'category-pill';
            btn.dataset.category = cat.id;
            btn.role = 'tab';
            btn.textContent = cat.name;
            if (cat.product_count > 0) {
                const badge = document.createElement('span');
                badge.className = 'badge bg-secondary ms-1';
                badge.textContent = cat.product_count;
                btn.appendChild(badge);
            }
            container.appendChild(btn);
        });

        // Event listeners
        container.querySelectorAll('.category-pill').forEach(pill => {
            pill.addEventListener('click', () => {
                container.querySelectorAll('.category-pill').forEach(p => p.classList.remove('active'));
                pill.classList.add('active');
                state.currentCategory = pill.dataset.category;
                state.currentPage = 1;
                applyFilters();
            });
        });
    }

    function applyFilters() {
        let filtered = [...state.products];

        // Category filter
        if (state.currentCategory !== 'all') {
            filtered = filtered.filter(p => p.category_id == state.currentCategory);
        }

        // Search filter
        if (state.searchTerm) {
            const term = state.searchTerm.toLowerCase();
            filtered = filtered.filter(p => 
                p.name.toLowerCase().includes(term) ||
                p.description?.toLowerCase().includes(term) ||
                p.category_name?.toLowerCase().includes(term)
            );
        }

        // Sort
        switch (state.sortBy) {
            case 'price_asc':
                filtered.sort((a, b) => a.price - b.price);
                break;
            case 'price_desc':
                filtered.sort((a, b) => b.price - a.price);
                break;
            case 'newest':
                filtered.sort((a, b) => new Date(b.created_at) - new Date(a.created_at));
                break;
            default:
                filtered.sort((a, b) => a.name.localeCompare(b.name));
        }

        state.filteredProducts = filtered;
        state.currentPage = 1;
        renderProducts();
    }

    function renderProducts() {
        const container = elements.productsGrid;
        const start = 0;
        const end = state.currentPage * state.pageSize;
        const productsToShow = state.filteredProducts.slice(start, end);

        if (state.currentPage === 1) {
            container.innerHTML = '';
        }

        if (productsToShow.length === 0 && state.currentPage === 1) {
            container.innerHTML = `
                <div class="col-12 text-center py-5">
                    <i class="bi bi-search display-1 text-muted"></i>
                    <p class="text-muted mt-3">No products found</p>
                </div>
            `;
            elements.loadMoreContainer.style.display = 'none';
            return;
        }

        productsToShow.forEach(product => {
            const col = document.createElement('div');
            col.className = 'col-6 col-md-4 col-lg-3';
            col.innerHTML = `
                <div class="product-card h-100" data-product-id="${product.id}">
                    <img src="${product.image_url || 'https://via.placeholder.com/300x200?text=No+Image'}" 
                         alt="${escapeHtml(product.name)}" class="product-image"
                         onerror="this.src='https://via.placeholder.com/300x200?text=No+Image'">
                    <div class="card-body d-flex flex-column p-3">
                        <span class="badge bg-primary mb-2">${escapeHtml(product.category_name || 'General')}</span>
                        <h6 class="card-title mb-1">${escapeHtml(product.name)}</h6>
                        ${product.description ? `<p class="card-text text-muted small flex-grow-1">${escapeHtml(product.description.substring(0, 80))}${product.description.length > 80 ? '...' : ''}</p>` : ''}
                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <span class="fw-bold text-primary fs-5">${formatPrice(product.price)}</span>
                            <span class="badge ${product.stock_quantity > 0 ? 'bg-success' : 'bg-danger'}">
                                ${product.stock_quantity > 0 ? 'In Stock' : 'Out of Stock'}
                            </span>
                        </div>
                        <button class="btn btn-primary btn-sm w-100 mt-2 add-to-cart-btn" 
                                data-product-id="${product.id}"
                                ${product.stock_quantity <= 0 ? 'disabled' : ''}>
                            <i class="bi bi-cart-plus"></i> Add to Cart
                        </button>
                    </div>
                </div>
            `;
            container.appendChild(col);
        });

        // Load more button
        elements.loadMoreContainer.style.display = (end < state.filteredProducts.length) ? 'block' : 'none';

        // Add event listeners
        container.querySelectorAll('.add-to-cart-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const productId = parseInt(btn.dataset.productId);
                addToCart(productId);
            });
        });

        container.querySelectorAll('.product-card').forEach(card => {
            card.addEventListener('click', () => {
                const productId = parseInt(card.dataset.productId);
                showProductModal(productId);
            });
        });
    }

    function renderCart() {
        const { items, summary } = state.cart;
        
        // Update cart count
        const totalItems = items.reduce((sum, item) => sum + item.quantity, 0);
        elements.cartCount.textContent = totalItems;

        if (items.length === 0) {
            elements.emptyCartMsg.style.display = 'block';
            elements.cartSummary.style.display = 'none';
            return;
        }

        elements.emptyCartMsg.style.display = 'none';
        elements.cartSummary.style.display = 'block';

        elements.cartItems.innerHTML = items.map(item => `
            <div class="d-flex gap-2 mb-3 p-2 border rounded bg-light cart-item" data-cart-item-id="${item.id}">
                <img src="${item.image_url || 'https://via.placeholder.com/60x60'}" 
                     alt="${escapeHtml(item.name)}" width="60" height="60" class="rounded object-fit-cover">
                <div class="flex-grow-1">
                    <h6 class="mb-1 small">${escapeHtml(item.name)}</h6>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-primary fw-bold small">${formatPrice(item.price * item.quantity)}</span>
                        <div class="input-group input-group-sm" style="width: 100px;">
                            <button class="btn btn-outline-secondary btn-qty-decrease" data-cart-item-id="${item.id}" type="button">-</button>
                            <input type="number" class="form-control text-center cart-qty-input" 
                                   value="${item.quantity}" min="1" max="${item.stock_quantity}" 
                                   data-cart-item-id="${item.id}" readonly>
                            <button class="btn btn-outline-secondary btn-qty-increase" data-cart-item-id="${item.id}" type="button">+</button>
                        </div>
                    </div>
                </div>
                <button class="btn btn-sm btn-link text-danger remove-cart-item" data-cart-item-id="${item.id}">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        `).join('');

        if (summary) {
            elements.cartSubtotal.textContent = formatPrice(summary.subtotal);
            elements.cartDelivery.textContent = formatPrice(summary.delivery_charge);
            elements.cartTotal.textContent = formatPrice(summary.total);
        }

        // Event listeners
        elements.cartItems.querySelectorAll('.btn-qty-increase').forEach(btn => {
            btn.addEventListener('click', () => {
                const cartItemId = parseInt(btn.dataset.cartItemId);
                const item = items.find(i => i.id === cartItemId);
                if (item && item.quantity < item.stock_quantity) {
                    updateCartQuantity(cartItemId, item.quantity + 1);
                }
            });
        });

        elements.cartItems.querySelectorAll('.btn-qty-decrease').forEach(btn => {
            btn.addEventListener('click', () => {
                const cartItemId = parseInt(btn.dataset.cartItemId);
                const item = items.find(i => i.id === cartItemId);
                if (item && item.quantity > 1) {
                    updateCartQuantity(cartItemId, item.quantity - 1);
                }
            });
        });

        elements.cartItems.querySelectorAll('.remove-cart-item').forEach(btn => {
            btn.addEventListener('click', () => {
                const cartItemId = parseInt(btn.dataset.cartItemId);
                removeFromCart(cartItemId);
            });
        });
    }

    function showProductModal(productId) {
        const product = state.products.find(p => p.id === productId);
        if (!product) return;

        elements.modalTitle.textContent = product.name;
        elements.modalBody.innerHTML = `
            <div class="row">
                <div class="col-md-6">
                    <img src="${product.image_url || 'https://via.placeholder.com/400x300'}" 
                         alt="${escapeHtml(product.name)}" class="img-fluid rounded">
                </div>
                <div class="col-md-6">
                    <span class="badge bg-primary mb-2">${escapeHtml(product.category_name || 'General')}</span>
                    <h5>${formatPrice(product.price)}</h5>
                    <p class="text-muted">${escapeHtml(product.description || 'No description available')}</p>
                    <div class="mb-3">
                        <label class="form-label">Quantity</label>
                        <input type="number" class="form-control" id="modalQuantity" value="1" min="1" max="${product.stock_quantity}">
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary flex-grow-1" id="modalAddToCart">
                            <i class="bi bi-cart-plus"></i> Add to Cart
                        </button>
                    </div>
                    <div class="mt-3 small text-muted">
                        <div>Stock: <span class="${product.stock_quantity > 0 ? 'text-success' : 'text-danger'}">${product.stock_quantity} available</span></div>
                        ${product.unit ? `<div>Unit: ${escapeHtml(product.unit)}</div>` : ''}
                        ${product.brand ? `<div>Brand: ${escapeHtml(product.brand)}</div>` : ''}
                    </div>
                </div>
            </div>
        `;

        document.getElementById('modalAddToCart').addEventListener('click', () => {
            const qty = parseInt(document.getElementById('modalQuantity').value) || 1;
            addToCart(productId, qty);
            elements.productModal.hide();
        });

        elements.productModal.show();
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Event Listeners
    elements.searchInput.addEventListener('input', debounce((e) => {
        state.searchTerm = e.target.value.trim();
        applyFilters();
    }, 300));

    elements.sortSelect.addEventListener('change', (e) => {
        state.sortBy = e.target.value;
        applyFilters();
    });

    elements.loadMoreBtn.addEventListener('click', () => {
        state.currentPage++;
        renderProducts();
    });

    elements.cartBtn.addEventListener('click', () => {
        elements.cartSidebar.classList.add('open');
        elements.cartBackdrop.classList.add('show');
        fetchCart();
    });

    elements.closeCartBtn.addEventListener('click', () => {
        elements.cartSidebar.classList.remove('open');
        elements.cartBackdrop.classList.remove('show');
    });

    elements.cartBackdrop.addEventListener('click', () => {
        elements.cartSidebar.classList.remove('open');
        elements.cartBackdrop.classList.remove('show');
    });

    elements.checkoutBtn.addEventListener('click', () => {
        window.location.href = 'checkout.php';
    });

    // Initialize
    async function init() {
        await Promise.all([
            fetchCategories(),
            fetchProducts()
        ]);
        fetchCart();
    }

    // Start when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();