<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/session.php';
require_once dirname(__DIR__) . '/includes/b2b_marketplace.php';

$pdo = getDBConnection();
$userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$buyerShop = $userId > 0 ? ksrB2bFindOwnerShop($pdo, $userId) : null;
$csrf = (string)($_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)));

$notice = (string)($_SESSION['_b2b_market_notice'] ?? '');
$error = (string)($_SESSION['_b2b_market_error'] ?? '');
$lastOrder = is_array($_SESSION['_b2b_market_order'] ?? null) ? $_SESSION['_b2b_market_order'] : null;
unset($_SESSION['_b2b_market_notice'], $_SESSION['_b2b_market_error'], $_SESSION['_b2b_market_order']);

function b2bMarketH(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function b2bMarketUrl(array $changes = []): string
{
    $allowed = [];
    foreach (['q', 'tag', 'sort', 'shop_id', 'page', 'product_id', 'category'] as $key) {
        if (isset($_GET[$key]) && is_scalar($_GET[$key]) && (string)$_GET[$key] !== '') {
            $allowed[$key] = (string)$_GET[$key];
        }
    }
    $params = array_merge($allowed, $changes);
    foreach ($params as $k => $v) {
        if ($v === null || $v === '' || (($k === 'shop_id' || $k === 'product_id') && (int)$v <= 0)) {
            unset($params[$k]);
        }
    }
    return '/b2b/marketplace.php' . ($params !== [] ? '?' . http_build_query($params) : '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'order_shop_product') {
        $postedProductId = max(0, (int)($_POST['shop_product_id'] ?? 0));
        $returnUrl = b2bMarketUrl($postedProductId > 0 ? ['product_id' => $postedProductId] : []);

        if ($userId <= 0) {
            header('Location: /login.php?redirect=' . urlencode($returnUrl));
            exit;
        }

        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            $_SESSION['_b2b_market_error'] = 'Your session token expired. Reload this page and try again.';
            header('Location: ' . $returnUrl);
            exit;
        }

        $qty = (int)($_POST['qty'] ?? 0);
        $buyerShopId = $buyerShop ? (int)$buyerShop['id'] : null;
        $buyerMeta = [
            'buyer_name'       => trim((string)($_POST['buyer_name'] ?? ($_SESSION['user_name'] ?? ($buyerShop['contact_name'] ?? '')))),
            'buyer_phone'      => trim((string)($_POST['buyer_phone'] ?? ($_SESSION['user_phone'] ?? ($buyerShop['phone'] ?? '')))),
            'delivery_address' => trim((string)($_POST['delivery_address'] ?? ($buyerShop['address'] ?? ''))),
            'notes'            => trim((string)($_POST['notes'] ?? '')),
        ];

        $orderRes = ksrB2bPlaceShopOrder($pdo, $userId, $buyerShopId, $postedProductId, $qty, $buyerMeta);
        if (empty($orderRes['ok'])) {
            $_SESSION['_b2b_market_error'] = (string)($orderRes['error'] ?? 'Could not place order.');
        } else {
            $_SESSION['_b2b_market_order'] = $orderRes;
            $_SESSION['_b2b_market_notice'] = sprintf(
                'Order %s placed! %d unit(s) at ₹%s = Total ₹%s',
                (string)($orderRes['order_number'] ?? ''),
                (int)($orderRes['qty'] ?? $qty),
                number_format((float)($orderRes['unit_price'] ?? 0), 2),
                number_format((float)($orderRes['total'] ?? 0), 2)
            );
        }

        header('Location: ' . $returnUrl);
        exit;
    }
}

$q = is_scalar($_GET['q'] ?? null) ? trim((string)$_GET['q']) : '';
$tag = is_scalar($_GET['tag'] ?? null) ? (string)$_GET['tag'] : 'all';
$sort = is_scalar($_GET['sort'] ?? null) ? (string)$_GET['sort'] : 'newest';
$category = is_scalar($_GET['category'] ?? null) ? trim((string)$_GET['category']) : '';
$shopIdFilter = max(0, (int)($_GET['shop_id'] ?? 0));
$page = max(1, (int)($_GET['page'] ?? 1));
$selectedProductId = max(0, (int)($_GET['product_id'] ?? 0));

$selectedProduct = null;
if ($selectedProductId > 0) {
    $detailStmt = $pdo->prepare(
        "SELECT p.`id`, p.`b2b_customer_id`, p.`catalogue_product_id`, p.`product_name`, p.`slug`,
                p.`sku`, p.`barcode`, p.`brand`, p.`category`, p.`description`, p.`unit`,
                p.`selling_price`, p.`mrp`, p.`wholesale_min_qty`, p.`wholesale_price`,
                p.`stock`, p.`low_stock_threshold`, p.`image_path`, p.`listing_tag`,
                p.`is_unique`, p.`is_best_seller`, p.`sales_count`, p.`views_count`,
                p.`approval_status`, p.`status`, p.`created_at`, p.`updated_at`,
                s.`business_name` AS `shop_name`,
                s.`shop_slug`,
                s.`city` AS `shop_city`,
                s.`state` AS `shop_state`,
                s.`pincode` AS `shop_pincode`,
                s.`shop_category`,
                s.`shop_type`,
                s.`shop_logo`,
                s.`shop_banner`,
                s.`shop_description`,
                s.`opening_hours`,
                s.`min_order_amount` AS `shop_min_order_amount`,
                s.`delivery_radius_km` AS `shop_delivery_radius_km`
         FROM `b2b_shop_products` p
         INNER JOIN `b2b_customers` s ON s.`id` = p.`b2b_customer_id`
         WHERE p.`id` = ?
           AND p.`approval_status` = 'approved'
           AND p.`status` = 'active'
           AND s.`approved` = 1
         LIMIT 1"
    );
    _ksrB2bExecute($detailStmt, [$selectedProductId]);
    $row = $detailStmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $selectedProduct = _ksrB2bSanitizePublicShop($row);
        unset($selectedProduct['rejection_reason']);
        ksrB2bRecordShopProductView($pdo, $selectedProductId);
        $selectedProduct['views_count'] = (int)($selectedProduct['views_count'] ?? 0) + 1;
    }
}

$filters = [
    'q'        => $q,
    'tag'      => $tag,
    'sort'     => $sort,
    'category' => $category,
    'shop_id'  => $shopIdFilter,
];
$products = ksrB2bListPublicShopProducts($pdo, $filters, $page, 24);
$shops = ksrB2bListApprovedShops($pdo, ['q' => $q], 1, 8);

$buyerDefaultName = trim((string)($_SESSION['user_name'] ?? ($buyerShop['contact_name'] ?? '')));
$buyerDefaultPhone = trim((string)($_SESSION['user_phone'] ?? ($buyerShop['phone'] ?? '')));
$buyerDefaultAddress = trim((string)($buyerShop['address'] ?? ''));
$loginRedirectUrl = '/login.php?redirect=' . urlencode(b2bMarketUrl());
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Local Shop Marketplace | KSR GURU JI</title>
<style>
:root{--blue:#17447a;--ink:#17243a;--muted:#64748b;--line:#e2e8f0;--bg:#f4f7fb;--green:#137547}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}header{background:var(--blue);color:#fff;padding:18px max(20px,calc((100% - 1160px)/2));display:flex;justify-content:space-between;align-items:center;gap:20px;flex-wrap:wrap}header a{color:#fff}.wrap{max-width:1160px;margin:22px auto;padding:0 16px 55px}.hero,.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:20px;margin:16px 0}.hero h1{margin:0 0 5px;font-size:1.45rem}.muted{color:var(--muted);font-size:.9rem}form.search{display:grid;grid-template-columns:1fr auto auto auto;gap:9px;margin-top:18px}input,select,textarea{padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;background:#fff;width:100%}.btn{display:inline-block;background:var(--blue);color:#fff;border:0;border-radius:8px;padding:10px 15px;font-weight:700;text-decoration:none;cursor:pointer;font-size:.9rem}.btn.secondary{background:#e8eef6;color:var(--blue)}.btn.green{background:var(--green)}.btn.sm{padding:7px 11px;font-size:.82rem}.alert{padding:12px 15px;border-radius:10px;margin:14px 0}.ok{background:#e9f8ef;color:#145b34;border:1px solid #b7e4c7}.err{background:#fff0f0;color:#8f2020;border:1px solid #f5c2c7}.receipt{margin-top:8px;padding:10px 12px;border-radius:8px;background:#fff;border:1px solid #b7e4c7;color:var(--ink);font-size:.9rem}.detail-panel{display:grid;grid-template-columns:minmax(220px,320px) 1fr;gap:22px;align-items:start;border:2px solid #cbdcf3}.detail-panel img{width:100%;max-height:300px;object-fit:cover;border-radius:10px;background:#e9eef5}.order-box{margin-top:14px;padding:14px;border:1px solid var(--line);border-radius:10px;background:#f8fafc}.order-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:10px}.order-grid .wide{grid-column:1/-1}.order-grid label{display:block;font-size:.82rem;font-weight:650;margin-bottom:4px}.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px}.prod{background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden;display:flex;flex-direction:column}.prod img{width:100%;height:165px;object-fit:cover;background:#e9eef5;display:block}.prod .body{padding:14px;display:flex;flex-direction:column;flex:1}.prod h3{font-size:.98rem;margin:0 0 5px}.prod h3 a{color:inherit;text-decoration:none}.price{font-weight:800;font-size:1.08rem;color:var(--blue)}.mrp{text-decoration:line-through;color:var(--muted);font-weight:500;font-size:.85rem;margin-left:6px}.tier{font-size:.82rem;color:var(--green);font-weight:650;margin:4px 0}.tag{display:inline-block;background:#edf4ff;color:#164675;border-radius:20px;padding:2px 8px;font-size:.76rem;margin:4px 4px 4px 0}.card-actions{display:flex;gap:8px;align-items:center;margin-top:auto;padding-top:12px;flex-wrap:wrap}.quick-order{display:flex;gap:6px;align-items:center;flex:1}.quick-order input[type=number]{width:70px;padding:6px 8px}.shops{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px}.shop{border:1px solid var(--line);border-radius:10px;padding:13px;background:#fff}.shop strong{display:block}.pagination{display:flex;justify-content:center;gap:10px;margin:20px;align-items:center}.empty{padding:24px;text-align:center;color:var(--muted)}@media(max-width:700px){.detail-panel,.order-grid{grid-template-columns:1fr}form.search{grid-template-columns:1fr 1fr}form.search input{grid-column:1/-1}header{align-items:flex-start}}
</style></head><body>
<header>
    <strong>KSR GURU JI · Local Shop Marketplace</strong>
    <nav>
        <a href="/b2b/">Wholesale</a> &nbsp;·&nbsp;
        <a href="/b2b/owner.php">Shop Owner Portal</a> &nbsp;·&nbsp;
        <a href="/index.php">Store</a>
        <?php if ($userId > 0): ?>
            &nbsp;·&nbsp; <span>Signed in<?= $buyerShop ? ' (' . b2bMarketH($buyerShop['business_name']) . ')' : '' ?></span>
        <?php else: ?>
            &nbsp;·&nbsp; <a href="<?= b2bMarketH($loginRedirectUrl) ?>">Login</a>
        <?php endif; ?>
    </nav>
</header>
<main class="wrap">
<?php if ($notice !== ''): ?>
<div class="alert ok">
    <strong><?= b2bMarketH($notice) ?></strong>
    <?php if ($lastOrder !== null): ?>
    <div class="receipt">
        Order <strong><?= b2bMarketH($lastOrder['order_number'] ?? '') ?></strong> ·
        Qty: <strong><?= (int)($lastOrder['qty'] ?? 0) ?></strong> ·
        Unit price: <strong>₹<?= number_format((float)($lastOrder['unit_price'] ?? 0), 2) ?></strong> ·
        Subtotal: <strong>₹<?= number_format((float)($lastOrder['subtotal'] ?? 0), 2) ?></strong> ·
        Total: <strong>₹<?= number_format((float)($lastOrder['total'] ?? 0), 2) ?></strong> ·
        Status: <strong>Pending</strong>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($error !== ''): ?><div class="alert err"><?= b2bMarketH($error) ?></div><?php endif; ?>

<section class="hero">
    <h1>Discover products from local shops</h1>
    <div class="muted">Explore approved shop catalogues, unique finds, best sellers, and wholesale B2B pricing.</div>
    <form class="search" method="get">
        <?php if ($shopIdFilter > 0): ?><input type="hidden" name="shop_id" value="<?= $shopIdFilter ?>"><?php endif; ?>
        <input name="q" value="<?= b2bMarketH($q) ?>" placeholder="Search products, brands, categories or shops">
        <select name="tag">
            <option value="all" <?= $tag === 'all' ? 'selected' : '' ?>>All products</option>
            <option value="unique" <?= $tag === 'unique' ? 'selected' : '' ?>>Unique</option>
            <option value="best_selling" <?= $tag === 'best_selling' ? 'selected' : '' ?>>Best sellers</option>
            <option value="new_arrival" <?= $tag === 'new_arrival' ? 'selected' : '' ?>>New arrivals</option>
        </select>
        <select name="sort">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
            <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Popular</option>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
        </select>
        <button class="btn">Search</button>
    </form>
    <?php if ($shopIdFilter > 0): ?>
    <div class="muted" style="margin-top:10px">Filtering by Shop #<?= $shopIdFilter ?> · <a href="<?= b2bMarketH(b2bMarketUrl(['shop_id' => null, 'page' => 1])) ?>">Show all shops</a></div>
    <?php endif; ?>
</section>

<?php if ($selectedProductId > 0 && $selectedProduct === null): ?>
<div class="alert err">Requested product is unavailable or pending approval. <a href="<?= b2bMarketH(b2bMarketUrl(['product_id' => null])) ?>">Back to marketplace</a></div>
<?php elseif ($selectedProduct !== null):
    $selStock = (int)($selectedProduct['stock'] ?? 0);
    $selWholesaleMin = (int)($selectedProduct['wholesale_min_qty'] ?? 0);
    $selWholesalePrice = (float)($selectedProduct['wholesale_price'] ?? 0);
?>
<section class="card detail-panel" id="product-detail">
    <div>
        <?php if (!empty($selectedProduct['image_path'])): ?>
            <img src="/<?= b2bMarketH(ltrim((string)$selectedProduct['image_path'], '/')) ?>" alt="<?= b2bMarketH($selectedProduct['product_name']) ?>">
        <?php else: ?>
            <img alt="" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='320' height='220'%3E%3Crect width='100%25' height='100%25' fill='%23e9eef5'/%3E%3C/svg%3E">
        <?php endif; ?>
    </div>
    <div>
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
            <div>
                <h2 style="margin:0 0 4px"><?= b2bMarketH($selectedProduct['product_name']) ?></h2>
                <div class="muted">
                    <?php if (!empty($selectedProduct['brand'])): ?><?= b2bMarketH($selectedProduct['brand']) ?> · <?php endif; ?>
                    <?php if (!empty($selectedProduct['category'])): ?><?= b2bMarketH($selectedProduct['category']) ?> · <?php endif; ?>
                    <?php if (!empty($selectedProduct['sku'])): ?>SKU <?= b2bMarketH($selectedProduct['sku']) ?><?php endif; ?>
                </div>
            </div>
            <a class="btn secondary sm" href="<?= b2bMarketH(b2bMarketUrl(['product_id' => null])) ?>">Close detail</a>
        </div>

        <div style="margin:10px 0">
            <span class="price" style="font-size:1.35rem">₹<?= number_format((float)$selectedProduct['selling_price'], 2) ?> <small class="muted">/ <?= b2bMarketH($selectedProduct['unit']) ?></small></span>
            <?php if ((float)($selectedProduct['mrp'] ?? 0) > (float)$selectedProduct['selling_price']): ?>
                <span class="mrp">₹<?= number_format((float)$selectedProduct['mrp'], 2) ?></span>
            <?php endif; ?>
        </div>

        <?php if ($selWholesaleMin > 0 && $selWholesalePrice > 0): ?>
            <div class="tier">Wholesale tier: ₹<?= number_format($selWholesalePrice, 2) ?> / <?= b2bMarketH($selectedProduct['unit']) ?> when ordering <?= $selWholesaleMin ?>+ units</div>
        <?php endif; ?>

        <div style="margin:6px 0">
            <?php if ((int)($selectedProduct['is_unique'] ?? 0) === 1): ?><span class="tag">Unique</span><?php endif; ?>
            <?php if ((int)($selectedProduct['is_best_seller'] ?? 0) === 1): ?><span class="tag">Best seller</span><?php endif; ?>
            <?php if (($selectedProduct['listing_tag'] ?? '') === 'new_arrival'): ?><span class="tag">New arrival</span><?php endif; ?>
        </div>

        <div class="muted" style="margin:8px 0">
            <strong>Stock:</strong> <?= $selStock > 0 ? $selStock . ' available' : 'Out of stock' ?> ·
            <strong><?= (int)($selectedProduct['views_count'] ?? 0) ?></strong> views ·
            <strong><?= (int)($selectedProduct['sales_count'] ?? 0) ?></strong> sold
        </div>

        <?php if (!empty($selectedProduct['description'])): ?>
            <p style="margin:8px 0"><?= nl2br(b2bMarketH($selectedProduct['description'])) ?></p>
        <?php endif; ?>

        <div class="muted" style="margin:8px 0">
            Sold by <strong><?= b2bMarketH($selectedProduct['shop_name']) ?></strong>
            (<?= b2bMarketH($selectedProduct['shop_city']) ?><?= !empty($selectedProduct['shop_state']) ? ', ' . b2bMarketH($selectedProduct['shop_state']) : '' ?>)
            <?php if ((float)($selectedProduct['shop_min_order_amount'] ?? 0) > 0): ?>
                · Min. shop order ₹<?= number_format((float)$selectedProduct['shop_min_order_amount'], 2) ?>
            <?php endif; ?>
            · <a href="<?= b2bMarketH(b2bMarketUrl(['shop_id' => (int)$selectedProduct['b2b_customer_id'], 'product_id' => null, 'page' => 1])) ?>">View shop catalogue</a>
        </div>

        <div class="order-box">
            <strong>Order from <?= b2bMarketH($selectedProduct['shop_name']) ?></strong>
            <?php if ($userId <= 0): ?>
                <p class="muted" style="margin:8px 0">Sign in to place a B2B order directly with server-verified pricing and stock reservation.</p>
                <a class="btn" href="<?= b2bMarketH($loginRedirectUrl) ?>">Login to place B2B order</a>
            <?php elseif ($selStock <= 0): ?>
                <p class="muted" style="margin:8px 0 0">Currently out of stock. Check back soon.</p>
            <?php else: ?>
                <form method="post" action="<?= b2bMarketH(b2bMarketUrl(['product_id' => (int)$selectedProduct['id']])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= b2bMarketH($csrf) ?>">
                    <input type="hidden" name="action" value="order_shop_product">
                    <input type="hidden" name="shop_product_id" value="<?= (int)$selectedProduct['id'] ?>">
                    <div class="order-grid">
                        <div>
                            <label>Quantity (max <?= min(5000, $selStock) ?>)</label>
                            <input type="number" name="qty" min="1" max="<?= min(5000, $selStock) ?>" value="<?= $selWholesaleMin > 1 && $selWholesaleMin <= $selStock ? $selWholesaleMin : 1 ?>" required>
                        </div>
                        <div>
                            <label>Buyer / contact name</label>
                            <input name="buyer_name" value="<?= b2bMarketH($buyerDefaultName) ?>" placeholder="Contact name">
                        </div>
                        <div>
                            <label>Phone</label>
                            <input name="buyer_phone" value="<?= b2bMarketH($buyerDefaultPhone) ?>" placeholder="Phone number">
                        </div>
                        <div>
                            <label>Delivery address</label>
                            <input name="delivery_address" value="<?= b2bMarketH($buyerDefaultAddress) ?>" placeholder="Shop / delivery address">
                        </div>
                        <div class="wide">
                            <label>Order notes</label>
                            <input name="notes" placeholder="Packaging or delivery note (optional)">
                        </div>
                    </div>
                    <p style="margin:12px 0 0"><button class="btn green" type="submit">Place B2B Order</button></p>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($shops['items'])): ?>
<section class="card">
    <h2>Shops<?= $q !== '' ? ' matching “' . b2bMarketH($q) . '”' : '' ?></h2>
    <div class="shops">
        <?php foreach ($shops['items'] as $shop): ?>
        <article class="shop">
            <strong><?= b2bMarketH($shop['business_name']) ?></strong>
            <span class="muted"><?= b2bMarketH($shop['shop_category'] ?? '') ?> · <?= b2bMarketH($shop['city']) ?></span><br>
            <small><?= (int)($shop['products_count'] ?? 0) ?> approved products</small><br>
            <a href="<?= b2bMarketH(b2bMarketUrl(['q' => '', 'tag' => 'all', 'shop_id' => (int)$shop['id'], 'product_id' => null, 'page' => 1])) ?>">View products</a>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section>
    <h2>Products <span class="muted" style="font-size:.9rem;font-weight:400">(<?= (int)$products['total'] ?>)</span></h2>
    <div class="grid">
        <?php foreach ($products['items'] as $product):
            $product = _ksrB2bSanitizePublicShop($product);
            unset($product['rejection_reason']);
            $pid = (int)$product['id'];
            $pStock = (int)($product['stock'] ?? 0);
            $pwMin = (int)($product['wholesale_min_qty'] ?? 0);
            $pwPrice = (float)($product['wholesale_price'] ?? 0);
            $detailUrl = b2bMarketUrl(['product_id' => $pid]);
        ?>
        <article class="prod">
            <a href="<?= b2bMarketH($detailUrl) ?>">
                <?php if (!empty($product['image_path'])): ?>
                    <img src="/<?= b2bMarketH(ltrim((string)$product['image_path'], '/')) ?>" alt="<?= b2bMarketH($product['product_name']) ?>" loading="lazy">
                <?php else: ?>
                    <img alt="" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='320' height='180'%3E%3Crect width='100%25' height='100%25' fill='%23e9eef5'/%3E%3C/svg%3E">
                <?php endif; ?>
            </a>
            <div class="body">
                <h3><a href="<?= b2bMarketH($detailUrl) ?>"><?= b2bMarketH($product['product_name']) ?></a></h3>
                <?php if (!empty($product['brand'])): ?><div class="muted"><?= b2bMarketH($product['brand']) ?></div><?php endif; ?>
                <div class="price">
                    ₹<?= number_format((float)$product['selling_price'], 2) ?>
                    <small class="muted">/ <?= b2bMarketH($product['unit']) ?></small>
                    <?php if ((float)($product['mrp'] ?? 0) > (float)$product['selling_price']): ?>
                        <span class="mrp">₹<?= number_format((float)$product['mrp'], 2) ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($pwMin > 0 && $pwPrice > 0): ?>
                    <div class="tier">Wholesale ₹<?= number_format($pwPrice, 2) ?> (<?= $pwMin ?>+ qty)</div>
                <?php endif; ?>
                <div>
                    <?php if ((int)($product['is_unique'] ?? 0) === 1): ?><span class="tag">Unique</span><?php endif; ?>
                    <?php if ((int)($product['is_best_seller'] ?? 0) === 1): ?><span class="tag">Best seller</span><?php endif; ?>
                    <?php if (($product['listing_tag'] ?? '') === 'new_arrival'): ?><span class="tag">New arrival</span><?php endif; ?>
                </div>
                <div class="muted" style="margin-top:5px"><?= b2bMarketH($product['shop_name']) ?> · <?= b2bMarketH($product['shop_city']) ?></div>
                <small class="muted">Stock: <?= $pStock ?> · <?= (int)($product['views_count'] ?? 0) ?> views · <?= (int)($product['sales_count'] ?? 0) ?> sold</small>
                <?php if ((float)($product['shop_min_order_amount'] ?? 0) > 0): ?>
                    <small class="muted">Min. shop order ₹<?= number_format((float)$product['shop_min_order_amount'], 2) ?></small>
                <?php endif; ?>
                <div class="card-actions">
                    <a class="btn secondary sm" href="<?= b2bMarketH($detailUrl) ?>">View</a>
                    <?php if ($pStock <= 0): ?>
                        <span class="muted">Out of stock</span>
                    <?php elseif ($userId <= 0): ?>
                        <a class="btn sm" href="<?= b2bMarketH('/login.php?redirect=' . urlencode($detailUrl)) ?>">Login to order</a>
                    <?php else: ?>
                        <form method="post" action="<?= b2bMarketH($detailUrl) ?>" class="quick-order">
                            <input type="hidden" name="csrf_token" value="<?= b2bMarketH($csrf) ?>">
                            <input type="hidden" name="action" value="order_shop_product">
                            <input type="hidden" name="shop_product_id" value="<?= $pid ?>">
                            <input type="number" name="qty" min="1" max="<?= min(5000, $pStock) ?>" value="1" aria-label="Quantity">
                            <button class="btn green sm" type="submit">Order</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if (empty($products['items'])): ?><div class="card empty">No approved products found. Try a different search, or check back soon.</div><?php endif; ?>
    <div class="pagination">
        <?php if ($page > 1): ?><a class="btn" href="<?= b2bMarketH(b2bMarketUrl(['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
        <span class="muted">Page <?= (int)$products['page'] ?> of <?= (int)$products['total_pages'] ?></span>
        <?php if ($page < (int)$products['total_pages']): ?><a class="btn" href="<?= b2bMarketH(b2bMarketUrl(['page' => $page + 1])) ?>">Next</a><?php endif; ?>
    </div>
</section>
</main></body></html>
