<?php
// ============================================================================
// marketplace/compare.php
// Compare up to 3 products side by side
// ============================================================================
declare(strict_types=1);

require __DIR__ . '/init.php';

$db = marketplace_conn();

$ids_raw = $_GET['ids'] ?? [];
if (!is_array($ids_raw)) {
    $ids_raw = [$ids_raw];
}

$product_ids = array_slice(array_unique(array_filter($ids_raw, fn($v) => $v !== '' && $v !== null)), 0, 3);
$product_ids = array_map('intval', $product_ids);

$products = [];
if ($product_ids !== []) {
    $placeholders = implode(',', array_fill(0, count($product_ids), '?'));
    $sql = "
        SELECT p.id, p.slug, p.name, p.name_kn, p.sku, p.selling_price, p.mrp,
               p.short_description, p.description, p.specifications,
               COALESCE(i.stock_qty, 0) AS stock_qty,
               COALESCE(pi.image_path, '') AS image_path,
               s.business_name AS seller_name,
               sh.shop_name,
               c.name AS category_name
        FROM products p
        JOIN sellers s ON s.id = p.seller_id
        JOIN shops sh ON sh.id = p.shop_id
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.is_primary = 1
        LEFT JOIN inventory i ON i.product_id = p.id
        WHERE p.id IN ($placeholders) AND p.is_active = 1 AND p.approval_status = 'approved'
        ORDER BY FIELD(p.id, $placeholders)
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge($product_ids, $product_ids));
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$fields = [
    'name'          => 'Product',
    'seller_name'   => 'Seller',
    'shop_name'     => 'Shop',
    'category_name' => 'Category',
    'selling_price' => 'Price',
    'mrp'           => 'MRP',
    'stock_qty'     => 'In stock',
    'short_description' => 'Short description',
];

require __DIR__ . '/header.php';
?>
<main class="container compare-page" role="main" aria-label="Compare products">
    <h1>Compare products</h1>

    <form action="compare.php" method="get" class="compare-form" novalidate>
        <div class="field">
            <label>Select products to compare</label>
            <select name="ids[]" multiple size="3">
                <?php foreach ($products as $p): ?>
                    <option value="<?= (int) $p['id'] ?>" <?= in_array((int) $p['id'], $product_ids, true) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($p['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="hint">Pick up to 3 products.</p>
        </div>
        <button type="submit" class="btn btn--primary">Compare</button>
    </form>

    <?php if (count($products) < 2): ?>
        <p class="hint">Select at least 2 products to see a comparison.</p>
    <?php else: ?>
        <div class="compare-table-wrap">
            <table class="compare-table">
                <thead>
                    <tr>
                        <th class="col-label">Attribute</th>
                        <?php foreach ($products as $p): ?>
                            <th class="col-product">
                                <div class="compare-thumb">
                                    <?php if ($p['image_path'] !== ''): ?>
                                        <img src="<?= htmlspecialchars($p['image_path']) ?>" alt="<?= htmlspecialchars($p['name']) ?>">
                                    <?php else: ?>
                                        <span class="thumb-placeholder">–</span>
                                    <?php endif; ?>
                                </div>
                                <a href="product.php?id=<?= (int) $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></a>
                                <p class="seller"><?= htmlspecialchars($p['seller_name']) ?> · <?= htmlspecialchars($p['shop_name']) ?></p>
                                <a class="btn btn--outline btn--small" href="compare.php?ids[]=<?= (int) $p['id'] ?>&amp;remove=1">Remove</a>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fields as $key => $label): ?>
                        <tr>
                            <th class="col-label"><?= htmlspecialchars($label) ?></th>
                            <?php foreach ($products as $p): ?>
                                <td>
                                    <?php
                                    $value = $p[$key] ?? '';
                                    if ($key === 'selling_price' || $key === 'mrp') {
                                        echo $value === '' ? '–' : '₹' . number_format((float) $value, 2);
                                    } elseif ($key === 'stock_qty') {
                                        echo (int) $value > 0 ? 'In stock (' . (int) $value . ')' : 'Out of stock';
                                    } else {
                                        echo $value !== '' ? htmlspecialchars((string) $value) : '–';
                                    }
                                    ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/footer.php'; ?>
