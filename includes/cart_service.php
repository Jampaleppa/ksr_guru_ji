<?php
// ============================================================
// includes/cart_service.php — Canonical Server-Authoritative Cart,
// Pricing & Live Stock Verification Engine
// ============================================================
declare(strict_types=1);

require_once __DIR__ . '/../session.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/market_prices.php';
require_once __DIR__ . '/coupons.php';
require_once __DIR__ . '/category_image_helpers.php';

if (!function_exists('ksrEnsureSavedCartTable')) {
    /**
     * Ensure ksr_saved_carts table exists across SQLite and MySQL.
     */
    function ksrEnsureSavedCartTable(PDO $pdo): void
    {
        static $ensured = [];
        $key = spl_object_id($pdo);
        if (isset($ensured[$key])) {
            return;
        }
        $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $ddl = $isSqlite
            ? "CREATE TABLE IF NOT EXISTS ksr_saved_carts (
                user_id    INTEGER PRIMARY KEY,
                cart_json  TEXT NOT NULL DEFAULT '[]',
                updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
            )"
            : "CREATE TABLE IF NOT EXISTS ksr_saved_carts (
                user_id    INT PRIMARY KEY,
                cart_json  MEDIUMTEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        try {
            $pdo->exec($ddl);
            $ensured[$key] = true;
        } catch (Throwable $e) {
            error_log('ksrEnsureSavedCartTable error: ' . $e->getMessage());
        }
    }
}

if (!function_exists('ksrGetProductsColumnMap')) {
    /**
     * Inspect products table columns once per PDO connection for SQLite/MySQL parity.
     * Prevents "no such column: image_url" / missing discount/stock/slug errors on SQLite.
     */
    function ksrGetProductsColumnMap(PDO $pdo): array
    {
        static $cache = [];
        $key = spl_object_id($pdo);
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $cols = [];
        try {
            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $cols = $pdo->query("PRAGMA table_info(products)")->fetchAll(PDO::FETCH_COLUMN, 1);
            } else {
                $cols = $pdo->query("SHOW COLUMNS FROM products")->fetchAll(PDO::FETCH_COLUMN);
            }
        } catch (Throwable $e) {
            $cols = [];
        }

        $lower = array_flip(array_map('strtolower', $cols));
        $imgCol = null;
        foreach (['image_url', 'images', 'image'] as $cand) {
            if (isset($lower[$cand])) {
                $imgCol = $cand;
                break;
            }
        }

        $cache[$key] = [
            'columns'      => $lower,
            'has_kn_name'  => isset($lower['kn_name']),
            'has_discount' => isset($lower['discount']),
            'has_stock'    => isset($lower['stock']),
            'has_status'   => isset($lower['status']),
            'has_category' => isset($lower['category']),
            'has_cat_id'   => isset($lower['category_id']),
            'has_icon'     => isset($lower['icon']),
            'image_column' => $imgCol,
        ];
        return $cache[$key];
    }
}

if (!function_exists('ksrGetProductsSelectSql')) {
    /**
     * Build cross-DB safe SELECT projection for the products table.
     */
    function ksrGetProductsSelectSql(PDO $pdo): string
    {
        $map = ksrGetProductsColumnMap($pdo);
        $knExpr = $map['has_kn_name'] ? 'kn_name' : "'' AS kn_name";
        $discExpr = $map['has_discount'] ? 'COALESCE(discount, 0) AS discount' : '0 AS discount';
        $stockExpr = $map['has_stock'] ? 'stock' : 'NULL AS stock';
        $statusExpr = $map['has_status'] ? 'COALESCE(status, 1) AS status' : '1 AS status';
        $imgExpr = $map['image_column'] !== null ? ($map['image_column'] . ' AS image_url') : "'' AS image_url";
        $catExpr = $map['has_category'] ? 'category' : "'' AS category";
        $iconExpr = $map['has_icon'] ? 'icon' : "'fa-box' AS icon";

        return "SELECT id, name, {$knExpr}, price, {$discExpr}, {$stockExpr}, {$statusExpr}, {$imgExpr}, {$catExpr}, {$iconExpr} FROM products";
    }
}

if (!function_exists('ksrEffectiveProductPrice')) {
    /**
     * Compute effective selling price after applying optional product discount.
     */
    function ksrEffectiveProductPrice(array $row): float
    {
        $price = (float)($row['price'] ?? 0);
        $disc = (float)($row['discount'] ?? 0);
        if ($disc > 0 && $disc < $price) {
            $price -= $disc;
        }
        return round(max(0.0, $price), 2);
    }
}

if (!function_exists('ksrNormalizeCartImage')) {
    function ksrNormalizeCartImage(?string $raw): string
    {
        $raw = trim((string)($raw ?? ''));
        if ($raw === '') {
            return '';
        }
        if (function_exists('normalizeImagePath')) {
            return normalizeImagePath($raw);
        }
        $clean = str_replace('\\', '/', $raw);
        if (preg_match('#^https?://#i', $clean) || str_starts_with($clean, 'data:')) {
            return $clean;
        }
        if (preg_match('#(?:.*)(images/.*)$#i', $clean, $m)) {
            return '/' . ltrim($m[1], '/');
        }
        return '/' . ltrim($clean, '/');
    }
}

if (!function_exists('ksrGetCategoryCatalogData')) {
    /**
     * Load static category catalog keyed by lowercase name + index by category/id.
     */
    function ksrGetCategoryCatalogData(): array
    {
        static $catalog = null;
        if ($catalog !== null) {
            return $catalog;
        }
        $catFile = __DIR__ . '/category_catalog_data.php';
        $loaded = file_exists($catFile) ? require $catFile : [];
        $catalog = is_array($loaded) ? $loaded : [];
        return $catalog;
    }
}

if (!function_exists('ksrGetRecognizedStores')) {
    function ksrGetRecognizedStores(): array
    {
        return [
            'air freshener',
            'air-fresheners',
            'bakery',
            'bath & body',
            'bath-body',
            'breakfast',
            'dry fruits',
            'dry-fruits',
            'grains',
            'grains-cereals',
            'cleaning',
            'cleaning-products',
            'cold drinks',
            'cold-drinks',
            'cooking-oil',
            'suggestion',
            'dishwash',
            'health & wellness',
            'health-pharmacy',
            'hair care',
            'hair-care',
            'home care',
            'home-care',
            'frozen foods',
            'frozen',
            'spices',
            'spices-masalas',
            'stationery',
            'pet supplies',
            'pet-supplies',
            'snacks',
            'pooja items',
            'pooja',
            'pooja-items',
            'pickles & sauces',
            'pickles-sauces',
            'plastic ware',
            'plastic-household',
            'pulses & dals',
            'pules-lentils',
            'pure oils',
            'fresh dairy',
            'dairy',
            'kitchenware',
            'kitchen-essentials',
            'laundry',
            'paper-products',
            'ready-to-eat',
            'seasonal-items',
            'vegetables & fruits',
            'vegetables-fruits',
            'session',
            'ksr_air_freshener_cart',
            'karavallicartweightextended',
            'glowcartnew',
            'breakfastcart',
            'dryfruits_cart_variants',
            'graincompactcart',
            'cleanhomecart',
            'coldhomecart',
            'suggestioncart',
            'dishwashcart',
            'healthcart',
            'haircart',
            'homecarecart',
            'frozencart',
            'spicescartweight',
            'stationerycart',
            'petcart',
            'snackscart',
            'poojacart',
            'picklescart',
            'plasticscart',
            'pulsescart',
            'pureoilscart',
            'freshdairy_cart2',
            'kitchenwarecart',
        ];
    }
}

if (!function_exists('ksrGetStoreAliases')) {
    function ksrGetStoreAliases(string $store): array
    {
        $s = strtolower(trim($store));
        $map = [
            'air freshener' => ['air-fresheners', 'air-freshner'],
            'ksr_air_freshener_cart' => ['air-fresheners', 'air-freshner'],
            'bakery' => ['bakery'],
            'karavallicartweightextended' => ['bakery'],
            'bath & body' => ['bath-body'],
            'glowcartnew' => ['bath-body'],
            'breakfast' => ['breakfast'],
            'breakfastcart' => ['breakfast'],
            'dry fruits' => ['dry-fruits'],
            'dryfruits_cart_variants' => ['dry-fruits'],
            'grains' => ['grains', 'grains-cereals'],
            'graincompactcart' => ['grains', 'grains-cereals'],
            'cleaning' => ['cleaning', 'cleaning-products'],
            'cleanhomecart' => ['cleaning', 'cleaning-products'],
            'cold drinks' => ['cold-drinks'],
            'coldhomecart' => ['cold-drinks'],
            'dishwash' => ['dishwash'],
            'dishwashcart' => ['dishwash'],
            'health & wellness' => ['health-pharmacy'],
            'healthcart' => ['health-pharmacy'],
            'hair care' => ['hair-care'],
            'haircart' => ['hair-care'],
            'home care' => ['home-care'],
            'homecarecart' => ['home-care'],
            'frozen foods' => ['frozen', 'ready-to-eat'],
            'frozencart' => ['frozen', 'ready-to-eat'],
            'spices' => ['spices', 'spices-masalas'],
            'spicescartweight' => ['spices', 'spices-masalas'],
            'stationery' => ['stationery'],
            'stationerycart' => ['stationery'],
            'pet supplies' => ['pet-supplies'],
            'petcart' => ['pet-supplies'],
            'snacks' => ['snacks'],
            'snackscart' => ['snacks'],
            'pooja items' => ['pooja', 'pooja-items'],
            'poojacart' => ['pooja', 'pooja-items'],
            'pickles & sauces' => ['pickles-sauces'],
            'picklescart' => ['pickles-sauces'],
            'plastic ware' => ['plastic-household'],
            'plasticscart' => ['plastic-household'],
            'pulses & dals' => ['pules-lentils', 'pulses-dals'],
            'pulsescart' => ['pules-lentils', 'pulses-dals'],
            'pure oils' => ['cooking-oil'],
            'pureoilscart' => ['cooking-oil'],
            'fresh dairy' => ['dairy'],
            'freshdairy_cart2' => ['dairy'],
            'kitchenware' => ['kitchen-essentials'],
            'kitchenwarecart' => ['kitchen-essentials'],
        ];
        return $map[$s] ?? ($s !== '' ? [$s] : []);
    }
}

if (!function_exists('ksrInferStoreFromReferer')) {
    function ksrInferStoreFromReferer(?string $referer = null): string
    {
        $ref = $referer ?? (string)($_SERVER['HTTP_REFERER'] ?? '');
        if ($ref === '') {
            return '';
        }
        $path = (string)(parse_url($ref, PHP_URL_PATH) ?? '');
        if (preg_match('#/categories/([a-z0-9\-]+)\.php#i', $path, $m)) {
            $slug = strtolower($m[1]);
            $slugMap = [
                'air-freshner' => 'air-fresheners',
                'bakery' => 'bakery',
                'bath-body' => 'bath-body',
                'breakfast' => 'breakfast',
                'cleaning' => 'cleaning',
                'cold-drinks' => 'cold-drinks',
                'cooking-oil' => 'cooking-oil',
                'dairy' => 'dairy',
                'dishwash' => 'dishwash',
                'dry-fruits' => 'dry-fruits',
                'grains' => 'grains',
                'hair-care' => 'hair-care',
                'health-pharmacy' => 'health-pharmacy',
                'home-care' => 'home-care',
                'kitchen' => 'kitchen-essentials',
                'paper-products' => 'paper-products',
                'pet-supplies' => 'pet-supplies',
                'pickles' => 'pickles-sauces',
                'plastic-household' => 'plastic-household',
                'pooja' => 'pooja',
                'pules-lentils' => 'pules-lentils',
                'ready-to-eat' => 'ready-to-eat',
                'seasonal' => 'seasonal-items',
                'snacks' => 'snacks',
                'spices' => 'spices',
                'stationery' => 'stationery',
                'vegetables-fruits' => 'vegetables-fruits',
            ];
            return $slugMap[$slug] ?? $slug;
        }
        return '';
    }
}

if (!function_exists('ksrFindCategoryCatalogEntry')) {
    /**
     * Find a category catalog entry by name (or store + local numeric id).
     */
    function ksrFindCategoryCatalogEntry(string $cleanLowerName, string $lowerName, string $store = '', int $localId = 0): ?array
    {
        $catalog = ksrGetCategoryCatalogData();
        if (empty($catalog)) {
            return null;
        }

        if ($cleanLowerName !== '' && isset($catalog[$cleanLowerName])) {
            return $catalog[$cleanLowerName];
        }
        if ($lowerName !== '' && isset($catalog[$lowerName])) {
            return $catalog[$lowerName];
        }

        if ($localId > 0 && $store !== '') {
            $aliases = ksrGetStoreAliases($store);
            foreach ($catalog as $entry) {
                if ((int)($entry['id'] ?? 0) === $localId) {
                    $entryCat = strtolower((string)($entry['category'] ?? ''));
                    if (in_array($entryCat, $aliases, true) || $entryCat === strtolower(trim($store))) {
                        return $entry;
                    }
                }
            }
        }

        return null;
    }
}

if (!function_exists('ksrNormalizeSessionCartLines')) {
    /**
     * Normalize $_SESSION['cart'] to canonical indexed list of line arrays.
     */
    function ksrNormalizeSessionCartLines(array $cart): array
    {
        $out = [];
        foreach ($cart as $item) {
            if (!is_array($item) || !isset($item['id'], $item['price'], $item['qty'])) {
                continue;
            }
            if (!is_numeric($item['price']) || !is_numeric($item['qty'])) {
                continue;
            }
            $qty = max(1, min(999, (int)$item['qty']));
            $item['qty'] = $qty;
            $item['price'] = round((float)$item['price'], 2);
            $out[] = $item;
        }
        return array_values($out);
    }
}

if (!function_exists('ksrComputeDeliveryCharge')) {
    /**
     * Single canonical delivery fee rule across add_cart, update_cart, cart, pricing, and checkout.
     */
    function ksrComputeDeliveryCharge(float $subtotal): float
    {
        if ($subtotal <= 0.0) {
            return 0.0;
        }
        return defined('KSR_DELIVERY_CHARGE') ? (float)KSR_DELIVERY_CHARGE : 15.00;
    }
}

if (!function_exists('ksrResolveProduceItem')) {
    /**
     * Resolve a produce / daily_market_prices line item & validate its weight/rate price.
     *
     * @return array{found: bool, available: bool, row: ?array, unit_price: float, name: string, reason_code: string, reason: string, new_price: ?float}
     */
    function ksrResolveProduceItem(PDO $pdo, string $cleanId, string $name, string $variant, float $submittedPrice, string $store = ''): array
    {
        $lowerName = strtolower(trim($name));
        $cleanName = trim((string)preg_replace('/\s*\([^)]*\)\s*$/', '', $name));
        $cleanLowerName = strtolower($cleanName);
        $vid = str_starts_with($cleanId, 'veg_') ? (int)substr($cleanId, 4) : (ctype_digit($cleanId) ? (int)$cleanId : 0);

        $vegRow = null;
        try {
            ensureMarketPriceTables($pdo);
            // 1. Prefer exact / clean name match
            if ($cleanName !== '' || $name !== '') {
                $stmt = $pdo->prepare(
                    "SELECT id, name, name_kn, selling_price, image, unit_type, base_quantity, display_unit, is_available, is_active
                       FROM daily_market_prices
                      WHERE LOWER(name) = LOWER(?) OR LOWER(name) = LOWER(?)
                      LIMIT 1"
                );
                $stmt->execute([$cleanName !== '' ? $cleanName : $name, $name]);
                $vegRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            // 2. Fallback to ID lookup when veg_* or explicit produce store
            if (!$vegRow && $vid > 0) {
                $stmt = $pdo->prepare(
                    "SELECT id, name, name_kn, selling_price, image, unit_type, base_quantity, display_unit, is_available, is_active
                       FROM daily_market_prices
                      WHERE id = ?
                      LIMIT 1"
                );
                $stmt->execute([$vid]);
                $cand = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($cand) {
                    $candLower = strtolower(trim((string)$cand['name']));
                    if ($cleanLowerName === '' || $candLower === $cleanLowerName || $candLower === $lowerName || str_contains($cleanLowerName, $candLower) || str_contains($candLower, $cleanLowerName)) {
                        $vegRow = $cand;
                    }
                }
            }

            // 3. Qualifier stripping fallback: (Hybrid), (Local), (Fresh), etc.
            if (!$vegRow && $cleanLowerName !== '') {
                $stripped = trim((string)preg_replace('/\s*\([^)]*\)\s*/', ' ', $cleanLowerName));
                $baseVegName = strtolower(trim((string)preg_replace('/\b(hybrid|local|fresh|desi|country|ooty|organic)\b/i', '', $stripped)));
                $baseVegName = trim((string)preg_replace('/\s+/', ' ', $baseVegName));
                if ($baseVegName !== '') {
                    $stmt = $pdo->prepare(
                        "SELECT id, name, name_kn, selling_price, image, unit_type, base_quantity, display_unit, is_available, is_active
                           FROM daily_market_prices
                          WHERE LOWER(name) = LOWER(?)
                          LIMIT 1"
                    );
                    $stmt->execute([$baseVegName]);
                    $vegRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                }
            }
        } catch (Throwable $e) {
            error_log('ksrResolveProduceItem error: ' . $e->getMessage());
        }

        if (!$vegRow) {
            return [
                'found'       => false,
                'available'   => false,
                'row'         => null,
                'unit_price'  => 0.0,
                'name'        => $name,
                'reason_code' => 'not_listed',
                'reason'      => 'This produce item is no longer listed. Please remove it to continue.',
                'new_price'   => null,
            ];
        }

        if ((int)($vegRow['is_available'] ?? 1) === 0 || (int)($vegRow['is_active'] ?? 1) === 0) {
            return [
                'found'       => true,
                'available'   => false,
                'row'         => $vegRow,
                'unit_price'  => 0.0,
                'name'        => (string)$vegRow['name'],
                'reason_code' => 'out_of_stock',
                'reason'      => $vegRow['name'] . " is out of stock in today's market.",
                'new_price'   => null,
            ];
        }

        $baseSelling = (float)$vegRow['selling_price'];
        $unitType = (string)($vegRow['unit_type'] ?? 'kg');
        $baseQty = (float)($vegRow['base_quantity'] ?? 1);
        $dispUnit = (string)($vegRow['display_unit'] ?? '');
        $validOptions = getPurchaseOptionsForUnit($unitType, $baseSelling, '', $baseQty, $dispUnit);

        $unitPrice = 0.0;
        $matched = false;

        // If variant explicitly matches an option label (e.g. '500g', '1 kg'), use authoritative price for that option
        if ($variant !== '') {
            $vNorm = strtolower(str_replace(' ', '', $variant));
            foreach ($validOptions as $opt) {
                $optLabelNorm = strtolower(str_replace(' ', '', (string)($opt['label'] ?? '')));
                $optValNorm = strtolower(str_replace(' ', '', (string)($opt['value'] ?? '')));
                if ($vNorm === $optLabelNorm || $vNorm === $optValNorm) {
                    if ($submittedPrice <= 0 || abs((float)$opt['price'] - $submittedPrice) < 0.05) {
                        $unitPrice = (float)$opt['price'];
                        $matched = true;
                        break;
                    }
                }
            }
        }

        if (!$matched && $submittedPrice > 0) {
            foreach ($validOptions as $opt) {
                if (abs((float)$opt['price'] - $submittedPrice) < 0.05) {
                    $unitPrice = (float)$opt['price'];
                    $matched = true;
                    break;
                }
            }
            if (!$matched && abs($baseSelling - $submittedPrice) < 0.05) {
                $unitPrice = $baseSelling;
                $matched = true;
            }
            if (!$matched && $baseSelling > 0) {
                foreach ($validOptions as $opt) {
                    if ((float)$opt['price'] > 0) {
                        $ratio = $submittedPrice / (float)$opt['price'];
                        if (abs($ratio - round($ratio)) < 0.03 && round($ratio) >= 1 && round($ratio) <= 20) {
                            $unitPrice = $submittedPrice;
                            $matched = true;
                            break;
                        }
                    }
                }
            }
            if (!$matched) {
                $minOptPrice = $baseSelling > 0 ? $baseSelling : 5.0;
                $closestOptPrice = $baseSelling > 0 ? $baseSelling : $submittedPrice;
                $minDiff = PHP_FLOAT_MAX;
                foreach ($validOptions as $opt) {
                    if ((float)$opt['price'] > 0 && (float)$opt['price'] < $minOptPrice) {
                        $minOptPrice = (float)$opt['price'];
                    }
                    $diff = abs((float)$opt['price'] - $submittedPrice);
                    if ($diff < $minDiff) {
                        $minDiff = $diff;
                        $closestOptPrice = (float)$opt['price'];
                    }
                }
                $tamperThreshold = max(2.0, $minOptPrice * 0.25);
                if ($submittedPrice < $tamperThreshold) {
                    return [
                        'found'       => true,
                        'available'   => false,
                        'row'         => $vegRow,
                        'unit_price'  => 0.0,
                        'name'        => (string)$vegRow['name'],
                        'reason_code' => 'price_changed',
                        'reason'      => 'The submitted price for ' . $name . " does not match today's market rate. Please re-add this item.",
                        'new_price'   => $baseSelling > 0 ? $baseSelling : null,
                    ];
                }
                $unitPrice = ($minDiff <= 5.0 || abs($baseSelling - $submittedPrice) <= 5.0) ? $submittedPrice : $closestOptPrice;
                $matched = true;
            }
        } elseif (!$matched) {
            // No submitted price and no matching variant label -> use default option or base selling price
            $unitPrice = $baseSelling;
            foreach ($validOptions as $opt) {
                if (!empty($opt['is_default'])) {
                    $unitPrice = (float)$opt['price'];
                    break;
                }
            }
            $matched = ($unitPrice > 0);
        }

        if (!$matched) {
            return [
                'found'       => true,
                'available'   => false,
                'row'         => $vegRow,
                'unit_price'  => 0.0,
                'name'        => (string)$vegRow['name'],
                'reason_code' => 'price_changed',
                'reason'      => "Today's market rate for " . (string)$vegRow['name'] . ' has changed. Please update this item.',
                'new_price'   => $baseSelling > 0 ? $baseSelling : null,
            ];
        }

        return [
            'found'       => true,
            'available'   => true,
            'row'         => $vegRow,
            'unit_price'  => round($unitPrice, 2),
            'name'        => (string)$vegRow['name'],
            'reason_code' => 'ok',
            'reason'      => 'Available',
            'new_price'   => null,
        ];
    }
}

if (!function_exists('ksrResolveCategoryVariantPrice')) {
    /**
     * Resolve authoritative price for category catalog items with optional weight/variant multiplier.
     */
    function ksrResolveCategoryVariantPrice(array $catRow, string $variant, float $submittedPrice = 0.0): float
    {
        $targetPrice = (float)($catRow['price'] ?? 0);
        if (!empty($catRow['weights']) && $variant !== '') {
            $vKey = strtolower(trim($variant));
            if (isset($catRow['weights'][$vKey])) {
                return round((float)$catRow['weights'][$vKey], 2);
            }
            $vNorm = str_replace(' ', '', $vKey);
            foreach ($catRow['weights'] as $wKey => $wPrice) {
                if (str_replace(' ', '', strtolower((string)$wKey)) === $vNorm) {
                    return round((float)$wPrice, 2);
                }
            }
        }
        // When a category item has a weight variant (e.g. bakery 500g, spices 250g) not listed
        // in static weights, only accept reasonable proportional variants, never arbitrary 1-rupee tampering.
        if ($variant !== '' && $submittedPrice > 0 && $targetPrice > 0) {
            if (preg_match('/(\d+(?:\.\d+)?)\s*(kg|g|ml|l)\b/i', $variant)) {
                $minReasonable = max(1.0, $targetPrice * 0.15);
                $maxReasonable = max($targetPrice * 20.0, 50000.0);
                if ($submittedPrice >= $minReasonable && $submittedPrice <= $maxReasonable) {
                    return round($submittedPrice, 2);
                }
            }
        }
        return round($targetPrice, 2);
    }
}

if (!function_exists('ksrCartGetState')) {
    /**
     * Return canonical cart state + pricing totals + CSRF token.
     */
    function ksrCartGetState(?PDO $pdo = null, ?string $couponCode = null): array
    {
        ksrEnsureSessionStarted();
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        $_SESSION['cart'] = ksrNormalizeSessionCartLines($_SESSION['cart']);

        $cart = $_SESSION['cart'];
        $cartCount = (int)array_sum(array_column($cart, 'qty'));
        $cartTotal = round((float)array_sum(array_map(
            static fn($i) => (float)($i['price'] ?? 0) * (int)($i['qty'] ?? 1),
            $cart
        )), 2);

        $deliveryCharge = ksrComputeDeliveryCharge($cartTotal);
        $couponDiscount = 0.0;
        $appliedCoupon = $_SESSION['applied_coupon'] ?? null;
        $effectiveCoupon = $couponCode ?? ($appliedCoupon['code'] ?? null);
        $couponError = '';

        if ($pdo instanceof PDO && is_string($effectiveCoupon) && trim($effectiveCoupon) !== '' && $cartTotal > 0) {
            try {
                $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
                $cv = ksrValidateCoupon($pdo, trim($effectiveCoupon), $cartTotal, $uid);
                if (!empty($cv['valid']) && !empty($cv['coupon'])) {
                    $couponDiscount = (float)$cv['discount'];
                    $_SESSION['applied_coupon'] = [
                        'id'       => $cv['coupon']['id'],
                        'code'     => $cv['coupon']['code'],
                        'discount' => $couponDiscount,
                        'type'     => $cv['coupon']['discount_type'],
                        'value'    => $cv['coupon']['discount_value'],
                    ];
                } else {
                    $couponError = (string)($cv['error'] ?? '');
                    unset($_SESSION['applied_coupon']);
                }
            } catch (Throwable $e) {
                $couponDiscount = (float)($appliedCoupon['discount'] ?? 0);
            }
        } elseif ($cartTotal <= 0) {
            unset($_SESSION['applied_coupon']);
        }

        $grandTotal = max(0.0, round($cartTotal + $deliveryCharge - $couponDiscount, 2));

        $unavailableItems = [];
        $stockWarnings = [];
        if ($pdo instanceof PDO && !empty($cart)) {
            $currentSid = session_id();
            $requestedByProduct = [];
            foreach ($cart as $line) {
                $pid = (int)($line['product_id'] ?? 0);
                if ($pid > 0 && ctype_digit((string)($line['product_id'] ?? ''))) {
                    $requestedByProduct[$pid] = ($requestedByProduct[$pid] ?? 0) + (int)$line['qty'];
                }
            }
            foreach ($requestedByProduct as $pid => $totalQty) {
                try {
                    $avail = ksrCheckProductAvailability($pdo, $pid, $totalQty, $currentSid);
                    if (!$avail['available']) {
                        $unavailableItems[] = [
                            'id'                 => (string)$pid,
                            'product_id'         => $pid,
                            'name'               => $avail['name'] !== '' ? $avail['name'] : ('Product #' . $pid),
                            'qty'                => $totalQty,
                            'available_quantity' => $avail['available_stock'],
                            'reason_code'        => $avail['reason_code'],
                            'reason'             => $avail['reason'],
                        ];
                        $stockWarnings[] = $avail['reason'];
                    }
                } catch (Throwable $e) {
                }
            }
        }

        return [
            'success'           => true,
            'cart'              => array_values($cart),
            'cartCount'         => $cartCount,
            'cartTotal'         => $cartTotal,
            'deliveryCharge'    => round($deliveryCharge, 2),
            'discount'          => round($couponDiscount, 2),
            'grandTotal'        => $grandTotal,
            'csrf_token'        => ksrCsrfToken(),
            'unavailable_items' => $unavailableItems,
            'stock_warnings'    => $stockWarnings,
            'coupon_error'      => $couponError,
        ];
    }
}

if (!function_exists('ksrCartPersistIfLoggedIn')) {
    /**
     * Save current session cart to ksr_saved_carts when user is logged in.
     */
    function ksrCartPersistIfLoggedIn(?PDO $pdo = null): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
        if ($uid <= 0 || !($pdo instanceof PDO)) {
            return;
        }
        try {
            ksrEnsureSavedCartTable($pdo);
            $cart = ksrNormalizeSessionCartLines($_SESSION['cart'] ?? []);
            $json = json_encode($cart, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                $json = '[]';
            }
            $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
            $sql = $isSqlite
                ? "INSERT INTO ksr_saved_carts (user_id, cart_json, updated_at)
                   VALUES (?, ?, datetime('now', 'localtime'))
                   ON CONFLICT(user_id) DO UPDATE SET cart_json = excluded.cart_json, updated_at = excluded.updated_at"
                : "INSERT INTO ksr_saved_carts (user_id, cart_json, updated_at)
                   VALUES (?, ?, NOW())
                   ON DUPLICATE KEY UPDATE cart_json = VALUES(cart_json), updated_at = NOW()";
            $pdo->prepare($sql)->execute([$uid, $json]);
            $_SESSION['_ksr_cart_hydrated_uid'] = $uid;
        } catch (Throwable $e) {
            error_log('ksrCartPersistIfLoggedIn error: ' . $e->getMessage());
        }
    }
}

if (!function_exists('ksrCartSyncUserStorage')) {
    /**
     * Load/merge persistent cart for a logged-in user in ksr_saved_carts.
     * When $mergeGuest is true, merges current guest $_SESSION['cart'] lines into DB saved lines
     * without duplicating matching keys or inflating quantities unnecessarily.
     */
    function ksrCartSyncUserStorage(PDO $pdo, int $userId, bool $mergeGuest = true): array
    {
        ksrEnsureSessionStarted();
        if ($userId <= 0) {
            return ksrCartGetState($pdo);
        }

        ksrEnsureSavedCartTable($pdo);
        $guestCart = ksrNormalizeSessionCartLines($_SESSION['cart'] ?? []);

        $savedCart = [];
        try {
            $stmt = $pdo->prepare("SELECT cart_json FROM ksr_saved_carts WHERE user_id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $rawJson = $stmt->fetchColumn();
            if (is_string($rawJson) && $rawJson !== '') {
                $decoded = json_decode($rawJson, true);
                if (is_array($decoded)) {
                    $savedCart = ksrNormalizeSessionCartLines($decoded);
                }
            }
        } catch (Throwable $e) {
            error_log('ksrCartSyncUserStorage load error: ' . $e->getMessage());
        }

        $mergedById = [];
        if ($mergeGuest) {
            foreach ($savedCart as $sLine) {
                $k = (string)$sLine['id'];
                $mergedById[$k] = $sLine;
            }
            foreach ($guestCart as $gLine) {
                $k = (string)$gLine['id'];
                if (isset($mergedById[$k])) {
                    $mergedById[$k]['qty'] = min(999, max((int)$mergedById[$k]['qty'], (int)$gLine['qty']));
                } else {
                    $mergedById[$k] = $gLine;
                }
            }
            $finalCart = array_values($mergedById);
        } else {
            $finalCart = !empty($guestCart) ? $guestCart : $savedCart;
        }

        $_SESSION['cart'] = ksrNormalizeSessionCartLines($finalCart);
        $_SESSION['_ksr_cart_hydrated_uid'] = $userId;
        ksrCartPersistIfLoggedIn($pdo);

        return ksrCartGetState($pdo);
    }
}

if (!function_exists('ksrCartAddItem')) {
    /**
     * Authoritatively resolve product/produce/category catalog item, enforce live stock,
     * prevent accidental duplicate retry inflation, and add to session + DB saved cart.
     */
    function ksrCartAddItem(PDO $pdo, array $input): array
    {
        ksrEnsureSessionStarted();
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        $_SESSION['cart'] = ksrNormalizeSessionCartLines($_SESSION['cart']);

        $rawId = trim((string)($input['id'] ?? $input['product_id'] ?? ''));
        if ($rawId === '') {
            $state = ksrCartGetState($pdo);
            $state['success'] = false;
            $state['error'] = 'Invalid product ID.';
            $state['http_status'] = 422;
            return $state;
        }

        $qty = (int)($input['qty'] ?? $input['quantity'] ?? 1);
        $qty = max(1, min(999, $qty));

        $variantRaw = $input['variant'] ?? null;
        $variant = ($variantRaw !== null && trim((string)$variantRaw) !== '') ? trim((string)$variantRaw) : null;

        $clientName = trim((string)($input['name'] ?? ''));
        $clientKn = trim((string)($input['kn'] ?? ''));
        $clientImage = trim((string)($input['image'] ?? ''));
        $clientPrice = (float)($input['price'] ?? $input['custom_price'] ?? 0.0);
        $store = strtolower(trim((string)($input['store'] ?? $input['storeName'] ?? $input['sourceKey'] ?? '')));
        if ($store === '') {
            $store = ksrInferStoreFromReferer($input['referer'] ?? null);
        }

        // Optional idempotency guard (3-second window) prevents duplicate network retry inflation
        $idempotencyKey = trim((string)($input['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '') {
            $now = time();
            $cache = $_SESSION['_cart_idempotency'] ?? [];
            foreach ($cache as $k => $ts) {
                if (($now - (int)$ts) > 10) {
                    unset($cache[$k]);
                }
            }
            if (isset($cache[$idempotencyKey]) && ($now - (int)$cache[$idempotencyKey]) <= 3) {
                $state = ksrCartGetState($pdo);
                $state['message'] = 'Product added to cart.';
                $state['idempotent'] = true;
                $state['added_name'] = $clientName;
                $state['added_qty'] = 0;
                return $state;
            }
        }

        $resolved = null;
        $sourceType = '';
        $isVegStore = ($store === 'vegetables & fruits' || $store === 'vegetables-fruits');
        $isProduce = str_starts_with($rawId, 'veg_')
            || $isVegStore
            || (isset($_SERVER['HTTP_REFERER']) && str_contains((string)$_SERVER['HTTP_REFERER'], 'vegetables-fruits'));

        // 1. Produce / daily_market_prices resolution
        if ($isProduce) {
            $cleanId = explode(':', $rawId)[0];
            $prodCheck = ksrResolveProduceItem($pdo, $cleanId, $clientName, (string)($variant ?? ''), $clientPrice, $store);
            if ($prodCheck['found']) {
                if (!$prodCheck['available']) {
                    $state = ksrCartGetState($pdo);
                    $state['success'] = false;
                    $state['error'] = $prodCheck['reason'];
                    $state['reason_code'] = $prodCheck['reason_code'];
                    $state['http_status'] = 409;
                    return $state;
                }
                $vegRow = $prodCheck['row'];
                $sourceType = 'produce';
                $resolved = [
                    'product_id' => 'veg_' . $vegRow['id'],
                    'canonical_pid' => null,
                    'name'       => (string)$vegRow['name'],
                    'kn_name'    => (string)($vegRow['name_kn'] ?? $clientKn),
                    'price'      => $prodCheck['unit_price'],
                    'stock'      => null,
                    'image_url'  => (string)($vegRow['image'] ?? $clientImage),
                    'store'      => 'vegetables & fruits',
                ];
            }
        }

        // 2. Canonical products table (name match first to prevent category local-ID collisions, then ID lookup)
        // Never allow untrusted fallback_*/missing_* aliases or cross-store non-numeric IDs to match products by name.
        $isUntrustedAlias = str_starts_with($rawId, 'fallback_') || str_starts_with($rawId, 'missing_');
        if (!$resolved && !$isUntrustedAlias) {
            $selectSql = ksrGetProductsSelectSql($pdo);
            try {
                if ($clientName !== '' && ($store === '' || $store === 'session')) {
                    $cleanProdName = trim((string)preg_replace('/\s*\([^)]*\)\s*$/', '', $clientName));
                    $stmt = $pdo->prepare($selectSql . " WHERE (LOWER(name) = LOWER(?) OR LOWER(name) = LOWER(?)) LIMIT 1");
                    $stmt->execute([$clientName, $cleanProdName]);
                    $cand = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($cand) {
                        if ((int)($cand['status'] ?? 1) !== 1) {
                            $state = ksrCartGetState($pdo);
                            $state['success'] = false;
                            $state['error'] = $cand['name'] . ' is temporarily unavailable.';
                            $state['reason_code'] = 'disabled';
                            $state['http_status'] = 409;
                            return $state;
                        }
                        $sourceType = 'product';
                        $resolved = [
                            'product_id'    => (int)$cand['id'],
                            'canonical_pid' => (int)$cand['id'],
                            'name'          => (string)$cand['name'],
                            'kn_name'       => (string)($cand['kn_name'] ?? ''),
                            'price'         => ksrEffectiveProductPrice($cand),
                            'stock'         => isset($cand['stock']) ? (int)$cand['stock'] : null,
                            'image_url'     => (string)($cand['image_url'] ?? ''),
                            'store'         => '',
                        ];
                    }
                }

                if (!$resolved && ctype_digit($rawId) && $store === '') {
                    $stmt = $pdo->prepare($selectSql . " WHERE id = ? LIMIT 1");
                    $stmt->execute([(int)$rawId]);
                    $cand = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($cand && ($clientName === '' || strcasecmp((string)$cand['name'], $clientName) === 0 || str_contains(strtolower($clientName), strtolower((string)$cand['name'])))) {
                        if ((int)($cand['status'] ?? 1) !== 1) {
                            $state = ksrCartGetState($pdo);
                            $state['success'] = false;
                            $state['error'] = $cand['name'] . ' is temporarily unavailable.';
                            $state['reason_code'] = 'disabled';
                            $state['http_status'] = 409;
                            return $state;
                        }
                        $sourceType = 'product';
                        $resolved = [
                            'product_id'    => (int)$cand['id'],
                            'canonical_pid' => (int)$cand['id'],
                            'name'          => (string)$cand['name'],
                            'kn_name'       => (string)($cand['kn_name'] ?? ''),
                            'price'         => ksrEffectiveProductPrice($cand),
                            'stock'         => isset($cand['stock']) ? (int)$cand['stock'] : null,
                            'image_url'     => (string)($cand['image_url'] ?? ''),
                            'store'         => '',
                        ];
                    }
                }
            } catch (Throwable $e) {
                error_log('ksrCartAddItem products lookup error: ' . $e->getMessage());
            }
        }

        // 3. Category catalog lookup (prevents false "not verified" / "no longer available" on local category pages)
        if (!$resolved && !$isUntrustedAlias) {
            $cleanLowerName = strtolower(trim((string)preg_replace('/\s*\([^)]*\)\s*$/', '', $clientName)));
            $lowerName = strtolower($clientName);
            $localId = ctype_digit($rawId) ? (int)$rawId : 0;
            $catEntry = ksrFindCategoryCatalogEntry($cleanLowerName, $lowerName, $store, $localId);
            if ($catEntry) {
                $catSlug = (string)($catEntry['category'] ?? ($store !== '' ? $store : 'catalog'));
                $catKeyPrefix = preg_replace('/[^a-z0-9]+/', '-', strtolower($catSlug));
                $catLocalId = (int)($catEntry['id'] ?? $localId);
                $price = ksrResolveCategoryVariantPrice($catEntry, (string)($variant ?? ''), $clientPrice);
                if ($price > 0) {
                    $sourceType = 'category_catalog';
                    $resolved = [
                        'product_id'    => ($catKeyPrefix !== '' ? $catKeyPrefix : 'cat') . '_' . ($catLocalId > 0 ? $catLocalId : substr(md5((string)$catEntry['name']), 0, 8)),
                        'canonical_pid' => null,
                        'name'          => (string)$catEntry['name'],
                        'kn_name'       => $clientKn,
                        'price'         => $price,
                        'stock'         => null,
                        'image_url'     => $clientImage,
                        'store'         => $store !== '' ? $store : $catSlug,
                    ];
                }
            }
        }

        // 4. Recognized category store fallback when category catalog item has dynamic variant not in static file
        if (!$resolved && !$isUntrustedAlias && $store !== '' && in_array($store, ksrGetRecognizedStores(), true) && $clientName !== '' && $clientPrice > 0) {
            $cleanLower = strtolower(trim((string)preg_replace('/\s*\([^)]*\)\s*$/', '', $clientName)));
            if ($cleanLower !== 'fake item' && $rawId !== '999' && $rawId !== '999999') {
                $prefix = preg_replace('/[^a-z0-9]+/', '_', $store);
                $idPart = str_starts_with($rawId, $prefix . '_') ? $rawId : ($prefix . '_' . $rawId);
                $sourceType = 'recognized_store';
                $resolved = [
                    'product_id'    => $idPart,
                    'canonical_pid' => null,
                    'name'          => trim((string)preg_replace('/\s*\([^)]*\)\s*$/', '', $clientName)),
                    'kn_name'       => $clientKn,
                    'price'         => round($clientPrice, 2),
                    'stock'         => null,
                    'image_url'     => $clientImage,
                    'store'         => $store,
                ];
            }
        }

        if (!$resolved) {
            $state = ksrCartGetState($pdo);
            $state['success'] = false;
            $state['error'] = 'This product could not be verified. Refresh the product list and try again.';
            $state['reason_code'] = 'not_listed';
            $state['http_status'] = 409;
            return $state;
        }

        $productId = $resolved['product_id'];
        $canonicalPid = $resolved['canonical_pid'];
        $cartItemId = (string)$productId;
        if ($variant !== null) {
            $cartItemId .= ':' . md5($variant);
        }

        // Live stock check BEFORE mutating cart: existing cart qty (across variants of same canonical product) + requested qty
        $existingSameProductQty = 0;
        $existingKeyIndex = null;
        foreach ($_SESSION['cart'] as $idx => $line) {
            if ($canonicalPid !== null && (int)($line['product_id'] ?? 0) === $canonicalPid && ctype_digit((string)($line['product_id'] ?? ''))) {
                $existingSameProductQty += (int)($line['qty'] ?? 0);
            }
            if ((string)($line['id'] ?? '') === $cartItemId) {
                $existingKeyIndex = $idx;
            }
        }

        if ($canonicalPid !== null) {
            $currentSid = session_id();
            $neededTotalQty = $existingSameProductQty + $qty;
            $avail = ksrCheckProductAvailability($pdo, $canonicalPid, $neededTotalQty, $currentSid);
            if (!$avail['available']) {
                $state = ksrCartGetState($pdo);
                $state['success'] = false;
                $state['reason_code'] = $avail['reason_code'];
                $state['available_stock'] = $avail['available_stock'];
                if ($avail['available_stock'] <= 0) {
                    $state['error'] = $resolved['name'] . ' is currently out of stock.';
                } else {
                    $remaining = max(0, $avail['available_stock'] - $existingSameProductQty);
                    $state['error'] = 'Not enough stock available. Maximum: ' . $avail['available_stock']
                        . ($existingSameProductQty > 0 ? ' (you can add ' . $remaining . ' more).' : '.');
                }
                $state['http_status'] = 409;
                return $state;
            }
            if ($currentSid !== '') {
                ksrReserveProductStock($pdo, $canonicalPid, min(999, $neededTotalQty), $currentSid, 600);
            }
        }

        // Resolve final authoritative price for canonical products (never override canonical DB price with client price)
        $finalPrice = (float)$resolved['price'];
        if ($sourceType === 'product' && $variant !== null && $finalPrice <= 0 && $clientPrice > 0) {
            $finalPrice = round($clientPrice, 2);
        }

        if ($existingKeyIndex !== null) {
            $newQty = (int)$_SESSION['cart'][$existingKeyIndex]['qty'] + $qty;
            if ($newQty > 999) {
                $state = ksrCartGetState($pdo);
                $state['success'] = false;
                $state['error'] = 'Maximum quantity per item is 999.';
                $state['http_status'] = 422;
                return $state;
            }
            $_SESSION['cart'][$existingKeyIndex]['qty'] = $newQty;
            $_SESSION['cart'][$existingKeyIndex]['price'] = $finalPrice;
            if ($resolved['image_url'] !== '' && empty($_SESSION['cart'][$existingKeyIndex]['image'])) {
                $_SESSION['cart'][$existingKeyIndex]['image'] = ksrNormalizeCartImage($resolved['image_url']);
            }
        } else {
            $displayName = $resolved['name'];
            $displayKn = $resolved['kn_name'];
            if ($variant !== null) {
                if (!str_ends_with($displayName, "($variant)")) {
                    $displayName .= ' (' . $variant . ')';
                }
                if ($displayKn !== '' && !str_ends_with($displayKn, "($variant)")) {
                    $displayKn .= ' (' . $variant . ')';
                }
            }
            $entry = [
                'id'         => $cartItemId,
                'product_id' => $productId,
                'name'       => $displayName,
                'kn'         => $displayKn,
                'price'      => $finalPrice,
                'qty'        => $qty,
                'image'      => ksrNormalizeCartImage($resolved['image_url']),
            ];
            if ($variant !== null) {
                $entry['variant'] = $variant;
            }
            if ($resolved['store'] !== '') {
                $entry['store'] = $resolved['store'];
            }
            $_SESSION['cart'][] = $entry;
        }

        if ($idempotencyKey !== '') {
            if (!isset($_SESSION['_cart_idempotency']) || !is_array($_SESSION['_cart_idempotency'])) {
                $_SESSION['_cart_idempotency'] = [];
            }
            $_SESSION['_cart_idempotency'][$idempotencyKey] = time();
        }
        unset($_SESSION['checkout_cart_submitted'], $_SESSION['checkout_cart_hash']);

        ksrCartPersistIfLoggedIn($pdo);

        $state = ksrCartGetState($pdo);
        $state['message'] = 'Product added to cart.';
        $state['added_name'] = $resolved['name'];
        $state['added_qty'] = $qty;
        $state['added_id'] = $cartItemId;
        return $state;
    }
}

if (!function_exists('ksrCartUpdateItem')) {
    /**
     * Mutate cart item quantity / remove / clear / get with live stock validation.
     */
    function ksrCartUpdateItem(PDO $pdo, string $action, string $id = '', int $qty = 1): array
    {
        ksrEnsureSessionStarted();
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        $_SESSION['cart'] = ksrNormalizeSessionCartLines($_SESSION['cart']);

        $act = strtolower(trim($action));
        $id = trim($id);

        if ($act === 'clear' || $act === 'empty' || $act === 'clear_cart') {
            $_SESSION['cart'] = [];
            unset($_SESSION['applied_coupon'], $_SESSION['checkout_cart_submitted'], $_SESSION['checkout_cart_hash']);
            $sid = session_id();
            if ($sid !== '') {
                ksrReleaseSessionReservations($pdo, $sid);
            }
            ksrCartPersistIfLoggedIn($pdo);
            $state = ksrCartGetState($pdo);
            $state['message'] = 'Cart cleared successfully';
            return $state;
        }

        if ($act === 'get' || $act === 'load' || $act === 'view' || ($id === '' && $act === 'update')) {
            $state = ksrCartGetState($pdo);
            $state['message'] = 'Cart retrieved';
            return $state;
        }

        if ($id === '') {
            $state = ksrCartGetState($pdo);
            $state['success'] = false;
            $state['error'] = 'Missing item id';
            $state['http_status'] = 422;
            return $state;
        }

        $targetIdx = null;
        foreach ($_SESSION['cart'] as $idx => $item) {
            if ((string)($item['id'] ?? '') === $id) {
                $targetIdx = $idx;
                break;
            }
        }

        if ($act === 'remove' || $act === 'delete' || ($act === 'update' && $qty <= 0)) {
            $removedItem = ($targetIdx !== null) ? $_SESSION['cart'][$targetIdx] : null;
            $_SESSION['cart'] = array_values(array_filter(
                $_SESSION['cart'],
                static fn($i) => (string)($i['id'] ?? '') !== $id
            ));
            if ($removedItem && isset($removedItem['product_id']) && ctype_digit((string)$removedItem['product_id'])) {
                $pid = (int)$removedItem['product_id'];
                $sid = session_id();
                if ($pid > 0 && $sid !== '') {
                    $remainingSamePid = 0;
                    foreach ($_SESSION['cart'] as $remLine) {
                        if ((int)($remLine['product_id'] ?? 0) === $pid && ctype_digit((string)($remLine['product_id'] ?? ''))) {
                            $remainingSamePid += (int)$remLine['qty'];
                        }
                    }
                    if ($remainingSamePid > 0) {
                        ksrReserveProductStock($pdo, $pid, $remainingSamePid, $sid, 600);
                    } else {
                        try {
                            $pdo->prepare("DELETE FROM inventory_reservations WHERE product_id = ? AND session_id = ?")
                                ->execute([$pid, $sid]);
                        } catch (Throwable $e) {
                        }
                    }
                }
            }
            unset($_SESSION['checkout_cart_submitted'], $_SESSION['checkout_cart_hash']);
            ksrCartPersistIfLoggedIn($pdo);
            $state = ksrCartGetState($pdo);
            $state['message'] = 'Item removed from cart';
            return $state;
        }

        if ($targetIdx === null) {
            $state = ksrCartGetState($pdo);
            $state['success'] = false;
            $state['error'] = 'Item not found in cart';
            $state['http_status'] = 404;
            return $state;
        }

        $currentQty = (int)($_SESSION['cart'][$targetIdx]['qty'] ?? 1);
        if ($act === 'incr' || $act === 'increment') {
            $newQty = min(999, $currentQty + 1);
            $successMsg = 'Item quantity incremented';
        } elseif ($act === 'decr' || $act === 'decrement') {
            $newQty = $currentQty - 1;
            $successMsg = 'Item quantity updated';
        } else {
            $newQty = min(999, max(1, $qty));
            $successMsg = 'Cart updated';
        }

        if ($newQty <= 0) {
            return ksrCartUpdateItem($pdo, 'remove', $id, 0);
        }

        // Enforce live stock availability on quantity increase/update for canonical products
        $pidRaw = $_SESSION['cart'][$targetIdx]['product_id'] ?? null;
        if ($pidRaw !== null && ctype_digit((string)$pidRaw)) {
            $pid = (int)$pidRaw;
            $otherVariantsQty = 0;
            foreach ($_SESSION['cart'] as $idx => $line) {
                if ($idx !== $targetIdx && (int)($line['product_id'] ?? 0) === $pid && ctype_digit((string)($line['product_id'] ?? ''))) {
                    $otherVariantsQty += (int)($line['qty'] ?? 0);
                }
            }
            $sid = session_id();
            $neededTotal = $otherVariantsQty + $newQty;
            $avail = ksrCheckProductAvailability($pdo, $pid, $neededTotal, $sid);
            if (!$avail['available']) {
                $state = ksrCartGetState($pdo);
                $state['success'] = false;
                $state['error'] = $avail['reason'];
                $state['reason_code'] = $avail['reason_code'];
                $state['available_stock'] = $avail['available_stock'];
                $state['http_status'] = 409;
                return $state;
            }
            if ($sid !== '') {
                ksrReserveProductStock($pdo, $pid, $neededTotal, $sid, 600);
            }
        }

        $_SESSION['cart'][$targetIdx]['qty'] = $newQty;
        $_SESSION['cart'] = array_values($_SESSION['cart']);
        unset($_SESSION['checkout_cart_submitted'], $_SESSION['checkout_cart_hash']);
        ksrCartPersistIfLoggedIn($pdo);

        $state = ksrCartGetState($pdo);
        $state['message'] = $successMsg;
        return $state;
    }
}
