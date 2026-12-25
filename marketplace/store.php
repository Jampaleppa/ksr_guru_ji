<?php
// Stage 2 — KSR GURU JI Marketplace storefront listing
// Category filter, keyword search, pagination, product cards.
require __DIR__ . '/init.php';

$category_id = isset($_GET['category']) ? (int) $_GET['category'] : 0;
$search      = isset($_GET['q']) ? trim($_GET['q']) : '';
$page        = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
$limit       = 12;
$offset      = ($page - 1) * $limit;

$db      = marketplace_conn();
$where   = 'WHERE p.is_active = 1';
$params  = [];

if ($category_id) {
    $where .= ' AND p.category_id = ?';
    $params[] = $category_id;
}

if ($search !== '') {
    $where .= ' AND (p.name LIKE ? OR p.name_kn LIKE ? OR p.sku LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

// Total count
$countSql = "SELECT COUNT(*) FROM products p $where";
$stmt     = $db->prepare($countSql);
$stmt->execute($params);
$total    = (int) $stmt->fetchColumn();
$pages    = max(1, (int) ceil($total / $limit));

// Products with seller, shop and category names
$sql = "SELECT p.id, p.slug, p.name, p.name_kn, p.sku, p.selling_price, p.mrp,
               COALESCE(pi.image_path, '') AS thumbnail_path,
               COALESCE(i.stock_qty, 0) AS stock_qty,
               s.business_name AS seller_name,
               sh.shop_name,
               c.name AS category_name
        FROM products p
        JOIN sellers s ON s.id = p.seller_id
        JOIN shops sh ON sh.id = p.shop_id
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.is_primary = 1
        LEFT JOIN inventory i ON i.product_id = p.id
        $where
        ORDER BY p.created_at DESC
        LIMIT ? OFFSET ?";
$stmt = $db->prepare($sql);
foreach ($params as $i => $p) {
    $stmt->bindValue($i + 1, $p);
}
$stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// All categories for the filter sidebar
$cats = $db->query("SELECT id, name, name_kn, slug FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Seller session for add-to-cart buttons
$is_logged_in = !empty($_SESSION['mkt_user_id']);

require __DIR__ . '/header.php';
?>
<main class="container store page">
  <header class="store-header">
    <h1><?= htmlspecialchars($search ? 'Search results for &ldquo;' . $search . '&rdquo;' : 'Marketplace') ?></h1>
    <p class="store-sub"><?= $total ?> product<?= $total !== 1 ? 's' : '' ?> found</p>
  </header>

  <div class="store-grid">
    <!-- Sidebar: categories -->
    <aside class="store-sidebar">
      <div class="filter-card">
        <h2 class="filter-title">Categories</h2>
        <ul class="category-list">
          <li class="<?= !$category_id ? 'active' : '' ?>">
            <a href="store.php<?= $search ? '?q=' . urlencode($search) : '' ?>">All categories</a>
          </li>
          <?php foreach ($cats as $cat): ?>
            <li class="<?= $category_id == $cat['id'] ? 'active' : '' ?>">
              <a href="store.php?category=<?= $cat['id'] . ($search ? '&q=' . urlencode($search) : '') ?>">
                <?= htmlspecialchars($cat['name_kn'] ?? $cat['name']) ?>
                <?php if (!empty($cat['name_kn']) && empty($cat['name'])): ?>
                  (<?= htmlspecialchars($cat['name']) ?>)
                <?php endif ?>
              </a>
            </li>
          <?php endforeach ?>
        </ul>
      </div>
    </aside>

    <!-- Product grid -->
    <section class="product-grid">
      <?php if ($products): ?>
        <?php foreach ($products as $prod): ?>
          <article class="product-card">
            <div class="product-media">
              <?php if (!empty($prod['thumbnail_path'])): ?>
                <img src="<?= htmlspecialchars($prod['thumbnail_path']) ?>" alt="<?= htmlspecialchars($prod['name']) ?>" loading="lazy">
              <?php else: ?>
                <div class="product-placeholder">&#128214;</div>
              <?php endif ?>
              <a href="product.php?id=<?= (int) $prod['id'] ?>" class="product-link"></a>
            </div>
            <div class="product-body">
              <span class="product-category"><?= htmlspecialchars($prod['category_name'] ?? '') ?></span>
              <h3 class="product-name">
                <a href="product.php?id=<?= (int) $prod['id'] ?>">
                  <?= htmlspecialchars($prod['name_kn'] ?? $prod['name']) ?>
                </a>
              </h3>
              <div class="product-seller"><?= htmlspecialchars($prod['seller_name']) ?> &bull; <?= htmlspecialchars($prod['shop_name']) ?></div>
              <div class="product-price">
                <span class="price"><?= number_format($prod['selling_price'], 2) ?></span>
                <?php if (!empty($prod['mrp']) && $prod['mrp'] > $prod['selling_price']): ?>
                  <span class="mrp">&#8377; <?= number_format($prod['mrp'], 2) ?></span>
                <?php endif ?>
              </div>
              <div class="product-actions">
                <?php if ($is_logged_in): ?>
                  <form action="cart/add_cart.php" method="post" class="add-form" data-product-id="<?= (int) $prod['id'] ?>">
                    <input type="hidden" name="product_id" value="<?= (int) $prod['id'] ?>">
                    <input type="hidden" name="quantity" value="1">
                    <button type="submit" class="btn btn-primary add-btn">Add to cart</button>
                  </form>
                <?php else: ?>
                  <a href="auth/login.php?next=store.php" class="btn btn-primary add-btn">Sign in to buy</a>
                <?php endif ?>
              </div>
              <?php if (!empty($prod['stock_qty']) && $prod['stock_qty'] <= 5): ?>
                <span class="stock-low">Only <?= (int) $prod['stock_qty'] ?> left</span>
              <?php endif ?>
            </div>
          </article>
        <?php endforeach ?>
      <?php else: ?>
        <div class="empty-state">
          <p>No products found.</p>
          <a href="store.php" class="btn btn-primary">Clear filters</a>
        </div>
      <?php endif ?>
    </section>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="pagination">
      <?php if ($page > 1): ?>
        <a href="store.php?category=<?= $category_id ?><?= $search ? '&q=' . urlencode($search) : '' ?>&page=<?= $page - 1 ?>">&larr; Prev</a>
      <?php endif ?>
      <span class="page-info">Page <?= $page ?> of <?= $pages ?></span>
      <?php if ($page < $pages): ?>
        <a href="store.php?category=<?= $category_id ?><?= $search ? '&q=' . urlencode($search) : '' ?>&page=<?= $page + 1 ?>">Next &rarr;</a>
      <?php endif ?>
    </nav>
  <?php endif ?>
</main>

<?php require __DIR__ . '/footer.php'; ?>
