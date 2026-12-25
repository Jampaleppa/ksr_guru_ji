<?php
// ============================================================
// pet-supplies.php - Dynamic Pet Supplies page
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../session.php';
require_once __DIR__ . '/../functions.php';
// Start session
ksrEnsureSessionStarted();
// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
  $_SESSION['cart'] = [];
}
// Get cart count
$cartCount = array_sum(array_column($_SESSION['cart'], 'qty'));
$cartTotal = array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $_SESSION['cart']));
// User info
$isLoggedIn = isset($_SESSION['user_id']);
$userName = $isLoggedIn ? $_SESSION['user_name'] : 'Guest';
// ============================================================
// FETCH PRODUCTS - Try from DB first, fallback to static data
// ============================================================
$categorySlug = 'pet-supplies';
$petCategory = getCategoryBySlug($categorySlug);
$productsData = []; // will hold the final product array
if ($petCategory) {
  // Fetch products from this category
  $dbProducts = getProductsByCategory($petCategory['id']);
  if (!empty($dbProducts)) {
    foreach ($dbProducts as $p) {
      // Build description from DB fields
      $description = $p['description_en'] ?? ($p['weight'] ?? 'Premium pet product');
      $productsData[] = [
        'id' => $p['id'],
        'name' => $p['name'],
        'kn' => $p['kn_name'] ?? $p['name'] . ' (ಸಾಕುಪ್ರಾಣಿ)',
        'category' => $p['category_slug'] ?? 'other',
        'price' => $p['price'],
        'image' => $p['image_url'] ?? '',
        'description' => $description,
        'weight' => $p['weight'] ?? ''
      ];
    }
  }
}
// Fallback to static data if no DB products found
if (empty($productsData)) {
  // Embedded static product data (same as original HTML)
  $staticProducts = [
    ['id' => 1, 'name' => 'Dog Dry Food', 'kn' => 'ನಾಯಿ ಒಣ ಆಹಾರ', 'category' => 'dog', 'price' => 550, 'image' => "images\\Dog Dry Food.jpg", 'desc' => 'High-protein dry kibble for adult dogs, supports healthy coat and digestion.'],
    ['id' => 2, 'name' => 'Cat Wet Food', 'kn' => 'ಬೆಕ್ಕು ಒದ್ದೆ ಆಹಾರ', 'category' => 'cat', 'price' => 320, 'image' => "images\\Cat Wet Food.jpg", 'desc' => 'Tender chunks in gravy, complete nutrition for feline friends.'],
    ['id' => 3, 'name' => 'Dog Treats', 'kn' => 'ನಾಯಿ ಟ್ರೀಟ್ಸ್', 'category' => 'treats', 'price' => 980, 'image' => "images\\Dog Treats.jpg", 'desc' => 'Crunchy, vitamin-enriched treats ideal for training and reward.'],
    ['id' => 4, 'name' => 'Cat Treats', 'kn' => 'ಬೆಕ್ಕು ಟ್ರೀಟ್ಸ್', 'category' => 'treats', 'price' => 160, 'image' => "images\\Cat Treats.jpg", 'desc' => 'Soft, irresistible creamy treats with chicken flavour.'],
    ['id' => 5, 'name' => 'Chew Toy', 'kn' => 'ಚೂಯಿಂಗ್ ಆಟಿಕೆ', 'category' => 'toys', 'price' => 680, 'image' => "images\\Chew Toy.jpg", 'desc' => 'Non-toxic, heavy-duty rubber toy that keeps dogs engaged and reduces anxiety.'],
    ['id' => 6, 'name' => 'Cat Toy', 'kn' => 'ಬೆಕ್ಕಿನ ಆಟಿಕೆ', 'category' => 'toys', 'price' => 580, 'image' => "images\\Cat Toy.jpg", 'desc' => 'Interactive feather wand with bell, stimulates natural hunting instincts.'],
    ['id' => 7, 'name' => 'Pet Leash', 'kn' => 'ಸಾಕುಪ್ರಾಣಿ ಪಟ್ಟಿ', 'category' => 'accessories', 'price' => 600, 'image' => "images\\Pet Leash.jpg", 'desc' => 'Nylon leash with padded handle, 4ft length, reflective stitching for night walks.'],
    ['id' => 8, 'name' => 'Pet Bed', 'kn' => 'ಸಾಕುಪ್ರಾಣಿ ಹಾಸಿಗೆ', 'category' => 'accessories', 'price' => 890, 'image' => "images\\Pet Bed.jpg", 'desc' => 'Plush, washable bed with memory foam, perfect for dogs and cats.'],
    ['id' => 9, 'name' => 'Cat Litter', 'kn' => 'ಬೆಕ್ಕು ಲಿಟ್ಟರ್', 'category' => 'cat', 'price' => 1050, 'image' => "images\\Cat Litter.jpg", 'desc' => 'Odour-control, clumping clay litter, low dust – 10kg bag.'],
    ['id' => 10, 'name' => 'Pet Grooming Brush', 'kn' => 'ಸಾಕುಪ್ರಾಣಿ ಅಂದಗೊಳಿಸುವ ಬ್ರಷ್', 'category' => 'accessories', 'price' => 450, 'image' => "images\\Pet Leash.jpg", 'desc' => 'Slicker brush for removing loose hair and mats, comfortable grip.'],
    ['id' => 11, 'name' => 'Dog Bowl Set', 'kn' => 'ನಾಯಿ ಬೌಲ್ ಸೆಟ್', 'category' => 'accessories', 'price' => 340, 'image' => "images\\Pet Bed.jpg", 'desc' => 'Two-pack anti-skid stainless steel bowls, dishwasher safe.'],
    ['id' => 12, 'name' => 'Puppy Training Pads', 'kn' => 'ಪಪ್ಪಿ ತರಬೇತಿ ಪ್ಯಾಡ್ಗಳು', 'category' => 'dog', 'price' => 590, 'image' => "images\\Dog Dry Food.jpg", 'desc' => 'Leak-proof, quick-absorbent pads (50 pcs) for housebreaking puppies.']
  ];
  foreach ($staticProducts as $item) {
    $productsData[] = [
      'id' => $item['id'],
      'name' => $item['name'],
      'kn' => $item['kn'],
      'category' => $item['category'],
      'price' => $item['price'],
      'image' => $item['image'],
      'description' => $item['desc'],
      'weight' => ''
    ];
  }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
  <title>Pet Supplies · ಪಿಇಟಿ ಸರಬರಾಜು</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700&display=swap" rel="stylesheet">
  <style>
    /* ===== SAME CSS AS STATIC VERSION ===== */
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Inter', sans-serif;
    }

    body {
      display: block;
    }

    #app {
      max-width: 1280px;
      width: 100%;
      background: white;
      border-radius: 2rem;
      box-shadow: 0 12px 28px rgba(0, 0, 0, 0.05);
      padding: 1.5rem;
    }

    .brand-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      margin-bottom: 2rem;
      border-bottom: 3px solid #ffdfc4;
      padding-bottom: 0.5rem;
    }

    .title h1 {
      font-size: 2rem;
      font-weight: 700;
      color: #c25e2a;
    }

    .title .kannada {
      font-size: 0.9rem;
      color: #e07c3c;
      margin-top: 0.2rem;
    }

    .cart-link {
      background: #ffede0;
      padding: 0.7rem 1.3rem;
      border-radius: 60px;
      display: inline-flex;
      align-items: center;
      gap: 12px;
      border: 1px solid #ffd9ba;
      text-decoration: none;
      font-weight: 600;
      color: #c25e2a;
    }

    .cart-link i {
      font-size: 1.4rem;
      color: #e07c3c;
    }

    .cart-link .cart-count {
      background: #e07c3c;
      color: white;
      padding: 0.1rem 0.7rem;
      border-radius: 40px;
      font-weight: 700;
    }

    .search-section {
      margin-bottom: 2rem;
    }

    .search-wrapper {
      display: flex;
      align-items: center;
      background: #fef6ef;
      border-radius: 80px;
      padding: 0.2rem 0.2rem 0.2rem 1.8rem;
      border: 1px solid #ffdcc2;
    }

    .search-wrapper i {
      color: #e07c3c;
      font-size: 1.1rem;
    }

    .search-wrapper input {
      flex: 1;
      border: none;
      background: transparent;
      padding: 1rem 0.8rem;
      font-size: 1rem;
      outline: none;
    }

    .search-wrapper button {
      background: #e07c3c;
      border: none;
      color: white;
      padding: 0.7rem 1.8rem;
      border-radius: 60px;
      cursor: pointer;
      font-weight: 600;
    }

    .filter-pills {
      display: flex;
      flex-wrap: wrap;
      gap: 0.7rem;
      margin: 1.5rem 0 0.5rem;
    }

    .pill {
      background: #ffede0;
      color: #c25e2a;
      padding: 0.5rem 1.3rem;
      border-radius: 40px;
      font-size: 0.85rem;
      font-weight: 600;
      border: 1px solid #ffdcbf;
      cursor: pointer;
    }

    .pill.active {
      background: #e07c3c;
      color: white;
    }

    .product-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
      gap: 1.8rem;
      margin: 2rem 0;
    }

    .product-card {
      background: white;
      border-radius: 28px;
      padding: 1.2rem;
      border: 1px solid #fae1ce;
      transition: all 0.2s;
    }

    .product-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 12px 24px rgba(224, 124, 60, 0.1);
    }

    .product-img {
      width: 70px;
      height: 70px;
      object-fit: cover;
      border-radius: 20px;
      background: #fef3ea;
      margin-bottom: 1rem;
      border: 1px solid #ffdfcb;
    }

    .product-name {
      font-weight: 700;
      font-size: 1.2rem;
      color: #3e2a21;
    }

    .product-name-kn {
      font-size: 0.8rem;
      color: #9b7b64;
      margin-bottom: 0.3rem;
    }

    .product-desc {
      font-size: 0.75rem;
      color: #ad886e;
      background: #fff7f0;
      padding: 6px 10px;
      border-radius: 40px;
      margin: 8px 0;
    }

    .price-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-top: 8px;
    }

    .price {
      font-weight: 800;
      font-size: 1.4rem;
      color: #e07c3c;
    }

    .add-btn {
      background: #ffede0;
      border: none;
      padding: 8px 16px;
      border-radius: 50px;
      font-weight: 700;
      font-size: 0.8rem;
      color: #c25e2a;
      display: flex;
      align-items: center;
      gap: 8px;
      cursor: pointer;
      border: 1px solid #ffd2b5;
    }

    .add-btn:hover {
      background: #e07c3c;
      color: white;
    }

    .no-results {
      text-align: center;
      padding: 3rem;
      background: #fff9f2;
      border-radius: 60px;
      display: none;
    }

    footer {
      text-align: center;
      color: #cfb9a7;
      border-top: 1px solid #ffebdd;
      padding-top: 1.5rem;
      margin-top: 1rem;
    }

    @media (max-width: 640px) {
      #app {
        padding: 1rem;
      }

      .product-grid {
        gap: 1rem;
      }
    }
  </style>
  <link rel="stylesheet" href="category-style.css">
  <link rel="stylesheet" href="../index.css">
    <link rel="stylesheet" href="../mobile-app.css?v=3.0" />
</head>

<body>
  <div id="app">
    <?php
    $base_url = '../';
    include __DIR__ . '/../includes/global-header.php';
    ?>
  </div>
  <div class="search-section">
    <div class="search-wrapper">
      <i class="fa-solid fa-magnifying-glass"></i>
      <input type="text" id="searchInput" placeholder="Search product / ಹುಡುಕಿ">
      <button id="searchBtn">🔍 Search</button>
    </div>
    <div class="filter-pills" id="filterPills">
      <div class="pill active" data-category="all">All / ಎಲ್ಲ</div>
      <div class="pill" data-category="dog">Dog Food / ನಾಯಿ ಆಹಾರ</div>
      <div class="pill" data-category="cat">Cat Food / ಬೆಕ್ಕು ಆಹಾರ</div>
      <div class="pill" data-category="treats">Treats / ಟ್ರೀಟ್ಸ್</div>
      <div class="pill" data-category="toys">Toys / ಆಟಿಕೆಗಳು</div>
      <div class="pill" data-category="accessories">Accessories / ಉಪಕರಣಗಳು</div>
    </div>
  </div>
  <div class="product-grid" id="productGrid"></div>
  <div class="no-results" id="noResultsMsg">😕 No items found · ದಯವಿಟ್ಟು ಬೇರೆ ಹುಡುಕಿ</div>
  </div>
  <script>
    // ============================================================
    // JAVASCRIPT – SESSION-BASED CART VIA AJAX + LOCALSTORAGE FALLBACK
    // ============================================================
    (function() {
      // ----- PRODUCT DATA FROM PHP (embedded) -----
      const products = <?php echo json_encode($productsData); ?>;
      // Normalize product images
      if (typeof products !== 'undefined' && Array.isArray(products)) {
        products.forEach(p => {
          let imgUrl = p.imageUrl || p.image || p.imageurl || '';
          if (imgUrl && !imgUrl.startsWith('http') && !imgUrl.startsWith('data:')) {
            const idx = imgUrl.toLowerCase().indexOf('images');
            if (idx !== -1) {
              imgUrl = '../' + imgUrl.substring(idx).replace(/\\/g, '/');
            } else if (!imgUrl.startsWith('../') && !imgUrl.startsWith('images/')) {
              const cleanUrl = imgUrl.startsWith('/') ? imgUrl.substring(1) : imgUrl;
              imgUrl = '../' + cleanUrl;
            }
          }
          if (p.imageUrl !== undefined) p.imageUrl = imgUrl;
          if (p.image !== undefined) p.image = imgUrl;
          if (p.imageurl !== undefined) p.imageurl = imgUrl;
        });
      }
      // ----- CART STATE -----
      let cart = [];
      const _pendingAdds = new Set();
      let activeCategory = 'all';
      let searchTerm = '';
      const productGrid = document.getElementById('productGrid');
      const cartCountSpan = document.getElementById('cartCount');
      const cartLink = document.getElementById('cartLink');
      const searchInput = document.getElementById('searchInput');
      const searchBtn = document.getElementById('searchBtn');
      const filterPills = document.querySelectorAll('.pill');
      const noResultsMsg = document.getElementById('noResultsMsg');
      // ----- CART HELPERS -----
      function applyCartState(data) {
        if (!data) return;
        if (data.csrf_token) window.KSR_CSRF_TOKEN = data.csrf_token;
        const cartArr = Array.isArray(data)
          ? data
          : (Array.isArray(data.cart) ? data.cart : Object.values(data.cart || {}));
        cart = cartArr;
        updateCartBadge(typeof data.cartCount === 'number' ? data.cartCount : undefined);
      }
      function loadCart() {
        if (window.KSRCart && typeof window.KSRCart.hydrateFromServer === 'function') {
          window.KSRCart.hydrateFromServer(true).then(applyCartState).catch(console.error);
          return;
        }
        fetch('/update_cart.php?action=get', { credentials: 'same-origin', cache: 'no-store' })
          .then(res => res.json())
          .then(applyCartState)
          .catch(console.error);
      }
      function updateCartBadge(serverCount) {
        if (window.KSRCart && typeof window.KSRCart.syncBadges === 'function') {
          window.KSRCart.syncBadges(serverCount, cart);
          return;
        }
        const totalQty = (typeof serverCount === 'number')
          ? serverCount
          : cart.reduce((sum, i) => sum + (Number(i.qty || i.quantity || 1) || 0), 0);
        document.querySelectorAll('#cartCount, .cart-count, .cart-badge, #cartBadgeCount, #bottomNavCartBadge').forEach(b => {
          if (b.id === 'bottomNavCartBadge') {
            b.innerText = totalQty;
            b.style.display = totalQty > 0 ? 'flex' : 'none';
          } else {
            b.innerText = totalQty;
          }
        });
        if (cartCountSpan) cartCountSpan.innerText = totalQty;
      }
      function openCart() {
        if (typeof window.openCartDrawer === 'function') {
          window.openCartDrawer();
        } else {
          window.location.href = '/cart.php';
        }
      }
      function closeCart() {
        if (typeof window.closeCartDrawer === 'function') {
          window.closeCartDrawer();
        }
      }
      // ----- ADD TO CART -----
      function addToCart(productId, triggerBtn) {
        const ev = (typeof window !== 'undefined' ? window.event : null);
        const activeBtn = triggerBtn
          || (ev && ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('button') : null)
          || document.querySelector(`button.add-btn[data-id="${productId}"]`);

        let product = null;
        if (typeof products !== 'undefined' && Array.isArray(products)) {
          product = products.find(p => String(p.id) === String(productId));
        } else if (typeof productsData !== 'undefined' && Array.isArray(productsData)) {
          product = productsData.find(p => String(p.id) === String(productId));
        } else if (typeof productDatabase !== 'undefined' && Array.isArray(productDatabase)) {
          product = productDatabase.find(p => String(p.id) === String(productId));
        }

        const payload = {
          id: productId,
          qty: 1,
          store: 'pet supplies',
          variant: '',
          price: product ? (product.price || 0) : 0,
          name: product ? (product.name || product.nameEn || '') : '',
          image: product ? (product.image || product.imageUrl || product.image_url || '') : '',
          kn: product ? (product.kn || product.nameKn || product.knName || product.kn_name || '') : '',
          button: activeBtn,
          openDrawer: true
        };

        if (window.KSRCart && typeof window.KSRCart.add === 'function') {
          window.KSRCart.add(payload)
            .then(data => {
              if (data && data.in_flight) return;
              if (data && data.success) {
                applyCartState(data);
              } else {
                alert((data && data.error) || 'Failed to add product to cart');
              }
            })
            .catch(err => {
              console.error(err);
              alert('Error adding product to cart.');
            });
          return;
        }

        const lockKey = `${productId}||pet supplies`;
        if (_pendingAdds.has(lockKey) || (activeBtn && activeBtn.dataset && activeBtn.dataset.ksrAddBusy === '1')) {
          return;
        }
        _pendingAdds.add(lockKey);
        if (activeBtn && activeBtn.dataset) {
          activeBtn.dataset.ksrAddBusy = '1';
          activeBtn.disabled = true;
        }

        const formData = new FormData();
        formData.append('id', productId);
        formData.append('qty', 1);
        formData.append('store', 'pet supplies');
        if (product) {
          formData.append('name', payload.name);
          formData.append('kn', payload.kn);
          formData.append('price', payload.price);
          formData.append('image', payload.image);
        }
        const csrf = window.KSR_CSRF_TOKEN || (document.querySelector('meta[name="ksr-csrf-token"]')?.getAttribute('content') || '');
        if (csrf) formData.append('csrf_token', csrf);

        fetch('/add_cart.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
              'X-Requested-With': 'XMLHttpRequest',
              ...(csrf ? { 'X-CSRF-Token': csrf } : {})
            }
          })
          .then(res => res.text())
          .then(text => {
            let data;
            try {
              const jsonStart = text.indexOf('{');
              if (jsonStart !== -1) {
                data = JSON.parse(text.substring(jsonStart));
              }
            } catch(e) {
              console.warn("Cart response parse warning:", text);
            }
            if (!data) {
              console.error("Invalid cart response:", text);
              return;
            }
            if (data.success) {
              applyCartState(data);
              openCart();
            } else {
              alert(data.error || 'Failed to add product to cart');
            }
          })
          .catch(err => {
            console.error(err);
            alert("Error adding product to cart.");
          })
          .finally(() => {
            _pendingAdds.delete(lockKey);
            if (activeBtn && activeBtn.dataset) {
              setTimeout(() => {
                activeBtn.disabled = false;
                delete activeBtn.dataset.ksrAddBusy;
              }, 320);
            }
          });
      }
      // ----- RENDER PRODUCTS -----
      function renderProducts() {
        let filtered = products.filter(p => {
          if (activeCategory !== 'all' && p.category !== activeCategory) return false;
          const term = searchTerm.trim().toLowerCase();
          if (term) {
            return p.name.toLowerCase().includes(term) || p.kn.toLowerCase().includes(term);
          }
          return true;
        });
        if (filtered.length === 0) {
          productGrid.innerHTML = '';
          noResultsMsg.style.display = 'block';
          return;
        }
        noResultsMsg.style.display = 'none';
        productGrid.innerHTML = filtered.map(prod => `
            <div class="product-card">
                <img class="product-img" src="${prod.image}" alt="${prod.name}" loading="lazy" onerror="this.src='https://placehold.co/70x70/fef3ea/e07c3c?text=🐾'">
                <div class="product-name">${prod.name}</div>
                <div class="product-name-kn">${prod.kn}</div>
                <div class="product-desc"><i class="fa-regular fa-comment-dots"></i> ${prod.description}</div>
                <div class="price-row">
                    <span class="price">₹${prod.price}</span>
                    <button class="add-btn" data-id="${prod.id}" title="Add to cart · ಕಾರ್ಟ್‌ಗೆ ಸೇರಿಸಿ">
                        <i class="fa-solid fa-cart-plus"></i> Add to cart
                    </button>
                </div>
            </div>
        `).join('');
        document.querySelectorAll('.add-btn').forEach(btn => {
          btn.addEventListener('click', () => addToCart(parseInt(btn.dataset.id, 10), btn));
        });
      }
      // ----- SEARCH -----
      function performSearch() {
        searchTerm = searchInput.value;
        renderProducts();
      }
      // ----- EVENT BINDING -----
      filterPills.forEach(pill => {
        pill.addEventListener('click', () => {
          filterPills.forEach(p => p.classList.remove('active'));
          pill.classList.add('active');
          activeCategory = pill.dataset.category;
          renderProducts();
        });
      });
      searchBtn.addEventListener('click', performSearch);
      searchInput.addEventListener('keyup', e => {
        if (e.key === 'Enter') performSearch();
      });
      if (cartLink && !cartLink.dataset.ksrDrawerBound) {
        cartLink.dataset.ksrDrawerBound = '1';
        cartLink.addEventListener('click', function(e) {
          if (typeof window.openCartDrawer === 'function') {
            e.preventDefault();
            window.openCartDrawer();
          }
        });
      }
      document.addEventListener('ksr:cart-updated', function(e) {
        if (e && e.detail) applyCartState(e.detail);
      });
      window.addToCart = addToCart;
      window.changeQty = function(productId, qty) {
        if (typeof window.updateGlobalCartQty === 'function') {
          window.updateGlobalCartQty(productId, qty);
        } else if (window.KSRCart && typeof window.KSRCart.update === 'function') {
          window.KSRCart.update(qty <= 0 ? 'remove' : 'update', productId, qty).then(applyCartState);
        }
      };
      window.removeItem = function(productId) {
        if (typeof window.removeGlobalCartItem === 'function') {
          window.removeGlobalCartItem(productId);
        } else if (window.KSRCart && typeof window.KSRCart.remove === 'function') {
          window.KSRCart.remove(productId).then(applyCartState);
        }
      };
      // ----- INIT -----
      renderProducts();
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadCart);
      } else {
        loadCart();
      }
    })();
  </script>
  <?php include __DIR__ . '/../includes/user-footer.php'; ?>
  <script src="sorting.js"></script>

    <!-- Mobile Bottom Navigation -->
    <?php if (file_exists(__DIR__ . '/../mobile-bottom-nav.php')) require_once __DIR__ . '/../mobile-bottom-nav.php'; ?>
    <script src="/assets/js/mobile-app.js?v=3.0" defer></script>
</body>

</html>