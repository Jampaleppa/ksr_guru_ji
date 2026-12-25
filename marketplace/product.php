<?php
// ============================================================================
// marketplace/product.php
// Product detail page — gallery, price, variants, stock, add-to-cart
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/init.php';

$db = marketplace_conn();

$id  = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null) {
    http_response_code(400);
    require __DIR__ . '/header.php';
    echo '<main class="container"><p>Invalid product id.</p></main>';
    require __DIR__ . '/footer.php';
    exit;
}

// Product row with seller, shop, category names and primary image
$stmt = $db->prepare("
    SELECT p.id, p.slug, p.name, p.name_kn, p.sku, p.barcode,
           p.description, p.description_kn,
           p.selling_price, p.mrp, p.wholesale_price, p.wholesale_min_qty,
           p.unit, p.offer_label, p.offer_percent, p.is_trending,
           p.sales_count, p.rating_avg,
           s.business_name AS seller_name,
           sh.shop_name,
           sh.id AS shop_id,
           c.name AS category_name,
           c.slug AS category_slug,
           i.stock_qty, i.reserved_qty
    FROM products p
    JOIN sellers s ON s.id = p.seller_id
    JOIN shops sh ON sh.id = p.shop_id
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN inventory i ON i.product_id = p.id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if ($product === false) {
    http_response_code(404);
    require __DIR__ . '/header.php';
    echo '<main class="container"><p>Product not found.</p></main>';
    require __DIR__ . '/footer.php';
    exit;
}

// Gallery images
$images = $db->prepare("
    SELECT image_path, is_primary, sort_order
    FROM product_images
    WHERE product_id = ?
    ORDER BY is_primary DESC, sort_order ASC, id ASC
");
$images->execute([$id]);
$gallery = $images->fetchAll(PDO::FETCH_ASSOC);

// Variants (R21, R22)
$variants = $db->prepare("
    SELECT name, value, price_adjust, stock_qty, sku
    FROM product_variants
    WHERE product_id = ?
    ORDER BY id ASC
");
$variants->execute([$id]);
$variantList = $variants->fetchAll(PDO::FETCH_ASSOC);

// In-stock flag for quick labels
$in_stock = (int) ($product['stock_qty'] ?? 0) > 0;

// Handle add-to-cart (POST)
$cart_message = null;
$cart_message_type = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && filter_input(INPUT_POST, 'action') === 'add_to_cart') {
    $qty   = (int) filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_INT);
    $qty   = ($qty > 0) ? $qty : 1;
    $pid   = (int) $product['id'];
    if (!isset($_SESSION['mkt_cart'])) {
        $_SESSION['mkt_cart'] = [];
    }
    if (!isset($_SESSION['mkt_cart'][$pid])) {
        $_SESSION['mkt_cart'][$pid] = ['qty' => 0, 'added_at' => date('Y-m-d H:i:s')];
    }
    $_SESSION['mkt_cart'][$pid]['qty'] += $qty;
    $_SESSION['mkt_cart'][$pid]['updated_at'] = date('Y-m-d H:i:s');
    $cart_message = htmlspecialchars((string) $product['name'], ENT_QUOTES) . ' added to cart (×' . $qty . ')';
}

// Cart count for header badge
$cart_count = 0;
if (!empty($_SESSION['mkt_cart'])) {
    foreach ($_SESSION['mkt_cart'] as $item) {
        $cart_count += (int) $item['qty'];
    }
}

$is_logged_in = !empty($_SESSION['mkt_user_id']);

require __DIR__ . '/header.php';
?>
<main class="container product-page" role="main" aria-label="Product details">
    <?php if ($cart_message): ?>
        <div class="flash flash--<?= htmlspecialchars($cart_message_type) ?>" role="alert" aria-live="polite">
            <?= $cart_message ?>
        </div>
    <?php endif; ?>

    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <a href="store.php">Marketplace</a>
        &gt;
        <a href="store.php?category=<?= htmlspecialchars($product['category_slug']) ?>"><?= htmlspecialchars($product['category_name']) ?></a>
        &gt;
        <span><?= htmlspecialchars($product['name']) ?></span>
    </nav>

    <div class="product-grid">
        <!-- Gallery -->
        <section class="product-gallery" aria-label="Product images">
            <?php if (!empty($gallery)): ?>
                <?php foreach ($gallery as $i => $img): ?>
                    <img
                        src="<?= htmlspecialchars($img['image_path']) ?>"
                        alt="<?= htmlspecialchars($product['name']) . ' image ' . ($i + 1) ?>"
                        class="gallery-img <?= $img['is_primary'] ? 'gallery-img--primary' : '' ?>"
                        loading="lazy"
                    >
                <?php endforeach; ?>
            <?php else: ?>
                <img
                    src="/assets/js/logo-ksr-guru-ji.jpeg"
                    alt="<?= htmlspecialchars($product['name']) ?>"
                    class="gallery-img gallery-img--primary gallery-img--placeholder"
                    loading="lazy"
                >
            <?php endif; ?>
        </section>

        <!-- Details -->
        <article class="product-details">
            <h1><?= htmlspecialchars($product['name']) ?></h1>
            <?php if ($product['name_kn']): ?>
                <p class="product-name-kn"><?= htmlspecialchars($product['name_kn']) ?></p>
            <?php endif; ?>

            <div class="product-meta">
                <p class="product-sku">SKU: <?= htmlspecialchars($product['sku']) ?></p>
                <?php if ($product['barcode']): ?>
                    <p class="product-barcode">Barcode: <?= htmlspecialchars($product['barcode']) ?></p>
                <?php endif; ?>
                <p class="product-seller">
                    By <a href="shop.php?id=<?= (int) $product['shop_id'] ?>"><?= htmlspecialchars($product['shop_name']) ?></a>
                    <span class="seller-sep">·</span>
                    <?= htmlspecialchars($product['seller_name']) ?>
                </p>
                <p class="product-category">
                    Category:
                    <a href="store.php?category=<?= htmlspecialchars($product['category_slug']) ?>"><?= htmlspecialchars($product['category_name']) ?></a>
                </p>
            </div>

            <div class="product-pricing">
                <span class="price"><?= number_format((float) $product['selling_price'], 2) ?></span>
                <?php if ($product['mrp'] && (float) $product['mrp'] > (float) $product['selling_price']): ?>
                    <span class="mrp">₹<?= number_format((float) $product['mrp'], 2) ?></span>
                <?php endif; ?>
                <?php if ($product['offer_label']): ?>
                    <span class="offer-badge"><?= htmlspecialchars($product['offer_label']) ?></span>
                <?php endif; ?>
                <span class="unit">/ <?= htmlspecialchars($product['unit']) ?></span>
            </div>

            <p class="product-description">
                <?= nl2br(htmlspecialchars($product['description'])) ?>
            </p>

            <div class="stock-badge <?= $in_stock ? 'stock--in' : 'stock--out' ?>">
                <?= $in_stock ? 'In stock' : 'Out of stock' ?>
            </div>

            <?php if ($in_stock): ?>
                <form method="post" action="product.php?id=<?= (int) $id ?>" class="add-to-cart-form">
                    <input type="hidden" name="action" value="add_to_cart">
                    <label for="qty">Quantity</label>
                    <input type="number" name="qty" id="qty" min="1" max="<?= (int) ($product['stock_qty'] ?? 99) ?>" value="1" required>

                    <?php if (!empty($variantList)): ?>
                        <fieldset class="variant-select">
                            <legend>Choose variant</legend>
                            <?php foreach ($variantList as $variant): ?>
                                <label class="variant-chip">
                                    <input type="radio" name="variant" value="<?= htmlspecialchars($variant['name']) ?>:<?= htmlspecialchars($variant['value']) ?>">
                                    <?= htmlspecialchars($variant['name']) ?>: <?= htmlspecialchars($variant['value']) ?>
                                    <?php if ((float) $variant['price_adjust'] > 0): ?>
                                        (+₹<?= number_format((float) $variant['price_adjust'], 2) ?>)
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endif; ?>

                    <button type="submit" class="btn btn--primary btn--add">
                        Add to cart
                    </button>
                </form>
            <?php else: ?>
                <p class="stock-note">This item is currently unavailable.</p>
            <?php endif; ?>
        </article>
    </div>
</main>
<?php require __DIR__ . '/footer.php'; ?>

<tool_call>
<function=run_command>