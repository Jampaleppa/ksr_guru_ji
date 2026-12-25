<?php
// ============================================================================
// marketplace/shop.php
// Shop page — seller profile + their listed products
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/init.php';

$db = marketplace_conn();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null) {
    http_response_code(400);
    require __DIR__ . '/header.php';
    echo '<main class="container"><p>Invalid shop id.</p></main>';
    require __DIR__ . '/footer.php';
    exit;
}

// Shop row + seller details
$stmt = $db->prepare("
    SELECT sh.id, sh.shop_name, sh.slug, sh.tagline, sh.description,
           sh.logo_path, sh.banner_path, sh.address, sh.city, sh.pincode,
           sh.rating_avg, sh.created_at,
           s.business_name AS seller_name, s.mobile, s.email
    FROM shops sh
    JOIN sellers s ON s.id = sh.seller_id
    WHERE sh.id = ?
");
$stmt->execute([$id]);
$shop = $stmt->fetch(PDO::FETCH_ASSOC);

if ($shop === false) {
    http_response_code(404);
    require __DIR__ . '/header.php';
    echo '<main class="container"><p>Shop not found.</p></main>';
    require __DIR__ . '/footer.php';
    exit;
}

// Products of this shop
$page    = max(1, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1);
$limit   = 12;
$offset  = ($page - 1) * $limit;

$where   = 'WHERE p.shop_id = ? AND p.is_active = 1 AND p.approval_status = ?';
$params  = [$id, 'approved'];

$countSql = "SELECT COUNT(*) FROM products p $where";
$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$pages = max(1, (int) ceil($total / $limit));

$productsSql = "
    SELECT p.id, p.slug, p.name, p.name_kn, p.sku, p.selling_price, p.mrp,
           COALESCE(pi.image_path, '') AS thumbnail_path,
           COALESCE(i.stock_qty, 0) AS stock_qty,
           c.name AS category_name
    FROM products p
    LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.is_primary = 1
    LEFT JOIN inventory i ON i.product_id = p.id
    LEFT JOIN categories c ON c.id = p.category_id
    $where
    ORDER BY p.created_at DESC
    LIMIT ? OFFSET ?";
$productsStmt = $db->prepare($productsStmt);
foreach ($params as $i => $p) {
    $productsStmt->bindValue($i + 1, $p);
}
$productsStmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
$productsStmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$productsStmt->execute();
$products = $productsStmt->fetchAll(PDO::FETCH_ASSOC);

// Cart count badge
$cart_count = 0;
if (!empty($_SESSION['mkt_cart'])) {
    foreach ($_SESSION['mkt_cart'] as $item) {
        $cart_count += (int) $item['qty'];
    }
}

$is_logged_in = !empty($_SESSION['mkt_user_id']);

require __DIR__ . '/header.php';
?>
<main class="container shop-page" role="main" aria-label="Shop details">
    <header class="shop-header">
        <?php if ($shop['logo_path']): ?>
            <img src="<?= htmlspecialchars($shop['logo_path']) ?>" alt="<?= htmlspecialchars($shop['shop_name']) ?> logo" class="shop-logo">
        <?php endif; ?>
        <div class="shop-info">
            <h1><?= htmlspecialchars($shop['shop_name']) ?></h1>
            <?php if ($shop['tagline']): ?>
                <p class="shop-tagline"><?= htmlspecialchars($shop['tagline']) ?></p>
            <?php endif; ?>
            <p class="shop-seller">By <?= htmlspecialchars($shop['seller_name']) ?></p>
            <div class="shop-meta">
                <span class="shop-city"><?= htmlspecialchars($shop['city']) ?>, <?= htmlspecialchars($shop['pincode']) ?></span>
                <?php if ($shop['rating_avg']): ?>
                    <span class="shop-rating"><?= number_format((float) $shop['rating_avg'], 1) ?> ★</span>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <?php if ($shop['description']): ?>
        <div class="shop-description">
            <p><?= nl2br(htmlspecialchars($shop['description'])) ?></p>
        </div>
    <?php endif; ?>

    <div class="shop-products-header">
        <h2>Products (<?= $total ?>)</h2>
        <?php if ($is_logged_in): ?>
            <a href="seller-dashboard.php" class="btn btn--outline">Manage your shop</a>
        <?php endif; ?>
    </div>

    <?php if (empty($products)): ?>
        <div class="empty-state">
            <p>No products listed yet.</p>
        </div>
    <?php else: ?>
        <div class="product-grid">
            <?php foreach ($products as $p): ?>
                <article class="product-card">
                    <a href="product.php?id=<?= (int) $p['id'] ?>" class="product-card__link">
                        <?php if ($p['thumbnail_path']): ?>
                            <img src="<?= htmlspecialchars($p['thumbnail_path']) ?>" alt="<?= htmlspecialchars($p['name']) ?>" class="product-card__img" loading="lazy">
                        <?php else: ?>
                            <img src="/assets/js/logo-ksr-guru-ji.jpeg" alt="<?= htmlspecialchars($p['name']) ?>" class="product-card__img product-card__img--placeholder" loading="lazy">
                        <?php endif; ?>
                        <div class="product-card__body">
                            <h3 class="product-card__name"><?= htmlspecialchars($p['name']) ?></h3>
                            <?php if ($p['name_kn']): ?>
                                <p class="product-card__name-kn"><?= htmlspecialchars($p['name_kn']) ?></p>
                            <?php endif; ?>
                            <span class="product-card__price">₹<?= number_format((float) $p['selling_price'], 2) ?></span>
                            <?php if ($p['mrp'] && (float) $p['mrp'] > (float) $p['selling_price']): ?>
                                <span class="product-card__mrp">₹<?= number_format((float) $p['mrp'], 2) ?></span>
                            <?php endif; ?>
                            <span class="stock-badge <?= ($p['stock_qty'] > 0) ? 'stock--in' : 'stock--out' ?>">
                                <?= ($p['stock_qty'] > 0) ? 'In stock' : 'Out of stock' ?>
                            </span>
                        </div>
                    </a>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pagination" aria-label="Product pagination">
                <?php if ($page > 1): ?>
                    <a href="shop.php?id=<?= (int) $id ?>&page=<?= $page - 1 ?>" class="pagination__link pagination__link--prev">Previous</a>
                <?php endif; ?>
                <span class="pagination__current">Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a href="shop.php?id=<?= (int) $id ?>&page=<?= $page + 1 ?>" class="pagination__link pagination__link--next">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/footer.php'; ?>
