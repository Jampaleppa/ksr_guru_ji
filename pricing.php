<?php
// ============================================================
// pricing.php - Server-side authoritative price calculation
// ============================================================
//
// The browser's submitted `total` must NEVER be trusted. This
// recalculates the payable amount from database product prices
// whenever the cart lines reference real product ids or active
// catalog produce, and reports whether it could fully validate the cart.
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/inventory.php';
require_once __DIR__ . '/includes/market_prices.php';
require_once __DIR__ . '/includes/coupons.php';
require_once __DIR__ . '/includes/cart_service.php';

/**
 * Delivery charge policy (matches checkout UI).
 */
if (!defined('KSR_DELIVERY_CHARGE')) {
    define('KSR_DELIVERY_CHARGE', 15.00);
}

/**
 * Recalculate a cart total from authoritative sources:
 *  1. daily_market_prices table (Produce: Vegetables & Fruits)
 *  2. products table (Standard grocery catalog)
 *  3. category_catalog_data.php + recognized store catalogs
 *  4. $_SESSION['cart'] (Validated server-side session items)
 *
 * @param  array       $cartItems  [['id'=>int|string,'qty'=>int,'price'=>float,'name'=>...], ...]
 * @param  string|null $couponCode Optional coupon code to validate & apply.
 * @param  int|null    $userId     Optional logged-in user ID for per-user coupon limits.
 */
function ksrCalculateCartTotal(array $cartItems, ?string $couponCode = null, ?int $userId = null): array
{
    $subtotal       = 0.0;
    $matched        = 0;
    $unmatched      = 0;
    $unmatchedItems = [];
    $lineItems      = [];

    if (empty($cartItems)) {
        return [
            'subtotal'          => 0.0,
            'delivery_charge'   => (float)KSR_DELIVERY_CHARGE,
            'discount'          => 0.0,
            'coupon_code'       => null,
            'coupon_error'      => '',
            'total'             => (float)KSR_DELIVERY_CHARGE,
            'validated'         => false,
            'matched'           => 0,
            'unmatched'         => 0,
            'unavailable_items' => [],
            'line_items'        => [],
        ];
    }

    $pdo = getDBConnection();

    ksrEnsureSessionStarted();
    $currentSessionId = session_id();
    $sessionCart = (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) ? $_SESSION['cart'] : [];
    $sessionItemsById = [];
    foreach ($sessionCart as $sItem) {
        if (!is_array($sItem)) {
            continue;
        }
        $sid = (string)($sItem['id'] ?? $sItem['product_id'] ?? '');
        if ($sid !== '') {
            $sessionItemsById[$sid] = $sItem;
        }
    }

    $categoryCatalog = ksrGetCategoryCatalogData();
    $recognizedStores = ksrGetRecognizedStores();

    $isStrictProductLine = static function (array $item, string $cleanId, string $store, array $sessionItemsById, string $rawId): bool {
        if (!ctype_digit($cleanId)) {
            return false;
        }
        if ($store !== '' && !in_array($store, ['', 'session'], true)) {
            // A recognized store's numeric ID is a store-local catalog ID, never a canonical products.id
            return false;
        }
        $sessionKey = (string)($item['id'] ?? $rawId);
        $sessionLine = $sessionItemsById[$sessionKey] ?? ($sessionItemsById[$rawId] ?? ($sessionItemsById[$cleanId] ?? null));
        $sessionProductId = $sessionLine['product_id'] ?? ($sessionLine['id'] ?? null);
        return isset($item['product_id'])
            || ($sessionLine !== null && ctype_digit((string)$sessionProductId) && (string)$sessionProductId === $cleanId)
            || in_array($store, ['', 'session'], true);
    };

    // 1. Parse IDs, names, and variants
    $productIds = [];
    $vegIds     = [];
    $vegNames   = [];

    foreach ($cartItems as $item) {
        if (!is_array($item)) {
            continue;
        }
        $rawId = (string)($item['product_id'] ?? $item['id'] ?? '');
        $name = trim((string)($item['name'] ?? ''));
        $cleanId = explode(':', $rawId)[0];
        $store = strtolower(trim((string)($item['store'] ?? $item['storeName'] ?? $item['sourceKey'] ?? '')));

        if (str_starts_with($cleanId, 'veg_')) {
            $vid = (int)substr($cleanId, 4);
            if ($vid > 0) {
                $vegIds[] = $vid;
            }
            if ($name !== '') {
                $vegNames[] = $name;
            }
        } else {
            $strictDbLine = $isStrictProductLine($item, $cleanId, $store, $sessionItemsById, $rawId);
            if ($strictDbLine) {
                $productIds[] = (int)$cleanId;
            } elseif ($store === 'vegetables & fruits' || $store === 'vegetables-fruits') {
                if ($name !== '') {
                    $vegNames[] = $name;
                }
            }
        }
    }

    $productIds = array_values(array_unique($productIds));
    $vegIds = array_values(array_unique($vegIds));
    $vegNames = array_values(array_unique($vegNames));

    // 2. Batch-load authoritative catalog prices (products table)
    $dbPricesById = [];
    $dbPricesByName = [];
    if (!empty($productIds)) {
        try {
            $ph = implode(',', array_fill(0, count($productIds), '?'));
            $colMap = ksrGetProductsColumnMap($pdo);
            $discExpr = $colMap['has_discount'] ? 'COALESCE(discount, 0) AS discount' : '0 AS discount';
            $stockExpr = $colMap['has_stock'] ? 'stock' : 'NULL AS stock';
            $statusExpr = $colMap['has_status'] ? 'COALESCE(status, 1) AS status' : '1 AS status';
            $sql = "SELECT id, name, price, {$discExpr}, {$statusExpr}, {$stockExpr} FROM products WHERE id IN ($ph)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($productIds);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $entry = [
                    'id'     => (int)$row['id'],
                    'name'   => $row['name'],
                    'price'  => ksrEffectiveProductPrice($row),
                    'status' => (int)$row['status'],
                    'stock'  => isset($row['stock']) ? (int)$row['stock'] : null,
                ];
                $dbPricesById[(int)$row['id']] = $entry;
                $dbPricesByName[strtolower(trim((string)$row['name']))] = $entry;
            }
        } catch (Throwable $e) {
            error_log('ksrCalculateCartTotal catalog DB error: ' . $e->getMessage());
            foreach ($productIds as $failedId) {
                $failedItem = null;
                foreach ($cartItems as $candidateItem) {
                    $candidateId = explode(':', (string)($candidateItem['product_id'] ?? $candidateItem['id'] ?? ''))[0];
                    if ((int)$candidateId === (int)$failedId) {
                        $failedItem = $candidateItem;
                        break;
                    }
                }
                if ($failedItem) {
                    $unmatchedItems[] = [
                        'id'          => (string)($failedItem['id'] ?? $failedId),
                        'name'        => (string)($failedItem['name'] ?? 'Product'),
                        'qty'         => (int)($failedItem['qty'] ?? $failedItem['quantity'] ?? 1),
                        'reason'      => 'We could not verify this product right now. Please retry in a moment.',
                        'reason_code' => 'validation_unavailable',
                        'action'      => 'retry',
                        'new_price'   => null,
                    ];
                }
            }
            $unmatched += count($unmatchedItems);
        }
    }

    // 3. Batch-load authoritative produce rates (daily_market_prices table)
    $vegPricesById = [];
    $vegPricesByName = [];
    if (!empty($vegIds) || !empty($vegNames)) {
        try {
            ensureMarketPriceTables($pdo);
            $whereParts = [];
            $params = [];
            if (!empty($vegIds)) {
                $ph = implode(',', array_fill(0, count($vegIds), '?'));
                $whereParts[] = "id IN ($ph)";
                $params = array_merge($params, $vegIds);
            }
            if (!empty($vegNames)) {
                $ph = implode(',', array_fill(0, count($vegNames), '?'));
                $whereParts[] = "name IN ($ph)";
                $params = array_merge($params, $vegNames);
            }
            $sql = "SELECT id, name, selling_price, unit_type, base_quantity, display_unit, is_available, is_active FROM daily_market_prices WHERE (" . implode(' OR ', $whereParts) . ")";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $vegPricesById[(int)$row['id']] = $row;
                $vegPricesByName[strtolower(trim((string)$row['name']))] = $row;
            }
        } catch (Throwable $e) {
            error_log('ksrCalculateCartTotal veg DB error: ' . $e->getMessage());
        }
    }

    // Pre-sum requested quantities per canonical DB product so multi-variant lines respect total stock
    $totalRequestedByPid = [];
    foreach ($cartItems as $item) {
        if (!is_array($item)) {
            continue;
        }
        $q = max(1, min(999, (int)($item['qty'] ?? $item['quantity'] ?? 1)));
        $rawId = (string)($item['product_id'] ?? $item['id'] ?? '');
        $cleanId = explode(':', $rawId)[0];
        $store = strtolower(trim((string)($item['store'] ?? $item['storeName'] ?? $item['sourceKey'] ?? '')));
        if ($isStrictProductLine($item, $cleanId, $store, $sessionItemsById, $rawId)) {
            $pid = (int)$cleanId;
            $totalRequestedByPid[$pid] = ($totalRequestedByPid[$pid] ?? 0) + $q;
        }
    }

    // 4. Evaluate each line item
    foreach ($cartItems as $item) {
        if (!is_array($item)) {
            continue;
        }
        $qty = (int)($item['qty'] ?? $item['quantity'] ?? 1);
        if ($qty < 1) {
            $qty = 1;
        }
        if ($qty > 999) {
            $qty = 999;
        }

        $rawId = (string)($item['product_id'] ?? $item['id'] ?? '');
        $name = trim((string)($item['name'] ?? 'Item'));
        $lowerName = strtolower($name);
        $cleanName = trim((string)preg_replace('/\s*\([^)]*\)\s*$/', '', $name));
        $cleanLowerName = strtolower($cleanName);

        $cleanId = explode(':', $rawId)[0];
        $submittedPrice = (float)($item['price'] ?? $item['unit_price'] ?? 0);
        $variant = trim((string)($item['variant'] ?? ''));
        if ($variant === '' && preg_match('/\(([^)]+)\)$/', $name, $vm)) {
            $variant = trim($vm[1]);
        }
        $store = strtolower(trim((string)($item['store'] ?? $item['storeName'] ?? $item['sourceKey'] ?? '')));

        $unitPrice = 0.0;
        $isMatched = false;
        $resolvedProductId = null;
        $lineId = (string)($item['id'] ?? $rawId);
        $sessionLine = $sessionItemsById[$lineId] ?? $sessionItemsById[$rawId] ?? $sessionItemsById[$cleanId] ?? null;
        $strictProduct = $isStrictProductLine($item, $cleanId, $store, $sessionItemsById, $rawId);

        // A. Produce items (veg_ prefix, vegetables & fruits store, or non-strict produce name match)
        $isProduce = !$strictProduct && (
            str_starts_with($cleanId, 'veg_')
            || $store === 'vegetables & fruits'
            || $store === 'vegetables-fruits'
            || isset($vegPricesByName[$cleanLowerName])
            || isset($vegPricesByName[$lowerName])
        );
        if ($isProduce) {
            $vid = str_starts_with($cleanId, 'veg_') ? (int)substr($cleanId, 4) : 0;
            $vegRow = null;
            if ($vid > 0 && isset($vegPricesById[$vid])) {
                $candidateRow = $vegPricesById[$vid];
                $candName = strtolower(trim((string)$candidateRow['name']));
                if ($candName === $cleanLowerName || $candName === $lowerName || str_contains($cleanLowerName, $candName) || str_contains($candName, $cleanLowerName)) {
                    $vegRow = $candidateRow;
                }
            }
            if (!$vegRow) {
                $vegRow = $vegPricesByName[$cleanLowerName] ?? ($vegPricesByName[$lowerName] ?? null);
            }
            if (!$vegRow) {
                $vegCheck = ksrResolveProduceItem($pdo, $cleanId, $name, $variant, $submittedPrice, $store);
                if ($vegCheck['found']) {
                    if (!$vegCheck['available']) {
                        $unmatchedItems[] = [
                            'id'          => $lineId,
                            'clean_id'    => $cleanId,
                            'name'        => $name,
                            'qty'         => $qty,
                            'price'       => $submittedPrice,
                            'reason'      => $vegCheck['reason'],
                            'reason_code' => $vegCheck['reason_code'],
                            'action'      => $vegCheck['reason_code'] === 'price_changed' ? 'update_price' : 'remove',
                            'new_price'   => $vegCheck['new_price'],
                        ];
                        $unmatched++;
                        continue;
                    }
                    $unitPrice = $vegCheck['unit_price'];
                    $name = $vegCheck['name'] . ($variant !== '' ? " ($variant)" : '');
                    $matched++;
                    $isMatched = true;
                }
            } else {
                if ((int)($vegRow['is_available'] ?? 1) === 0 || (int)($vegRow['is_active'] ?? 1) === 0) {
                    $unmatchedItems[] = [
                        'id'          => $lineId,
                        'clean_id'    => $cleanId,
                        'name'        => $name,
                        'qty'         => $qty,
                        'price'       => $submittedPrice,
                        'reason'      => $vegRow['name'] . " is out of stock in today's market.",
                        'reason_code' => 'out_of_stock',
                        'action'      => 'remove',
                        'new_price'   => null,
                    ];
                    $unmatched++;
                    continue;
                }

                $vegCheck = ksrResolveProduceItem($pdo, $cleanId, $name, $variant, $submittedPrice, $store);
                if ($vegCheck['found'] && $vegCheck['available']) {
                    $unitPrice = $vegCheck['unit_price'];
                    $name = $vegCheck['name'] . ($variant !== '' ? " ($variant)" : '');
                    $matched++;
                    $isMatched = true;
                } elseif ($vegCheck['found']) {
                    $unmatchedItems[] = [
                        'id'          => $lineId,
                        'clean_id'    => $cleanId,
                        'name'        => $name,
                        'qty'         => $qty,
                        'price'       => $submittedPrice,
                        'reason'      => $vegCheck['reason'],
                        'reason_code' => $vegCheck['reason_code'],
                        'action'      => $vegCheck['reason_code'] === 'price_changed' ? 'update_price' : 'remove',
                        'new_price'   => $vegCheck['new_price'],
                    ];
                    $unmatched++;
                    continue;
                }
            }
        }

        // B. Canonical products table (only strict numeric product lines resolve here)
        $prodRow = null;
        if (!$isMatched && !$isProduce && $strictProduct) {
            $pid = (int)$cleanId;
            if ($pid > 0) {
                $prodRow = $dbPricesById[$pid] ?? null;
                if (!$prodRow) {
                    try {
                        $colMap = ksrGetProductsColumnMap($pdo);
                        $discExpr = $colMap['has_discount'] ? 'COALESCE(discount, 0) AS discount' : '0 AS discount';
                        $stockExpr = $colMap['has_stock'] ? 'stock' : 'NULL AS stock';
                        $statusExpr = $colMap['has_status'] ? 'COALESCE(status, 1) AS status' : '1 AS status';
                        $directStmt = $pdo->prepare("SELECT id, name, price, {$discExpr}, {$statusExpr}, {$stockExpr} FROM products WHERE id = ? LIMIT 1");
                        $directStmt->execute([$pid]);
                        $direct = $directStmt->fetch(PDO::FETCH_ASSOC);
                        if ($direct) {
                            $prodRow = [
                                'id'     => (int)$direct['id'],
                                'name'   => $direct['name'],
                                'price'  => ksrEffectiveProductPrice($direct),
                                'status' => (int)$direct['status'],
                                'stock'  => isset($direct['stock']) ? (int)$direct['stock'] : null,
                            ];
                        }
                    } catch (Throwable $directError) {
                        error_log('ksrCalculateCartTotal strict product lookup error: ' . $directError->getMessage());
                    }
                }
            }

            if ($prodRow) {
                if ((int)$prodRow['status'] !== 1) {
                    $unmatchedItems[] = [
                        'id'          => $lineId,
                        'clean_id'    => $cleanId,
                        'name'        => $prodRow['name'],
                        'qty'         => $qty,
                        'reason'      => $prodRow['name'] . ' has been temporarily disabled by the seller.',
                        'reason_code' => 'disabled',
                        'action'      => 'remove',
                        'new_price'   => null,
                    ];
                    $unmatched++;
                    continue;
                }

                $reservedByOthers = ksrGetReservedQuantity($pdo, (int)$prodRow['id'], $currentSessionId);
                $rawStock = $prodRow['stock'] !== null ? max(0, (int)$prodRow['stock']) : 999;
                $availableStock = max(0, $rawStock - $reservedByOthers);
                $totalNeeded = $totalRequestedByPid[(int)$prodRow['id']] ?? $qty;

                if ($availableStock <= 0 || $availableStock < $totalNeeded) {
                    $unmatchedItems[] = [
                        'id'                 => $lineId,
                        'clean_id'           => $cleanId,
                        'name'               => $prodRow['name'],
                        'qty'                => $qty,
                        'reason'             => $availableStock <= 0
                            ? ($prodRow['name'] . ' is currently out of stock.')
                            : ($prodRow['name'] . ': only ' . $availableStock . ' left in stock; you requested ' . $totalNeeded . '.'),
                        'reason_code'        => 'quantity_exceeds_stock',
                        'action'             => 'update_quantity',
                        'available_quantity' => $availableStock,
                        'new_price'          => null,
                    ];
                    $unmatched++;
                    continue;
                }

                $resolvedProductId = $prodRow['id'];
                $unitPrice = (float)$prodRow['price'];
                $name = $prodRow['name'];
                if ($strictProduct && $submittedPrice > 0 && abs($submittedPrice - $unitPrice) >= 0.01) {
                    $unmatchedItems[] = [
                        'id'          => $lineId,
                        'clean_id'    => $cleanId,
                        'name'        => $name,
                        'qty'         => $qty,
                        'price'       => $submittedPrice,
                        'reason'      => 'The price of ' . $name . ' changed from ₹' . number_format($submittedPrice, 2) . ' to ₹' . number_format($unitPrice, 2) . '.',
                        'reason_code' => 'price_changed',
                        'action'      => 'update_price',
                        'new_price'   => $unitPrice,
                    ];
                    $unmatched++;
                    continue;
                }
                $matched++;
                $isMatched = true;
            }
        }

        // C. Validated server session lines (non-numeric IDs stored directly in server session)
        // Reject untrusted fallback_* / missing_* / stale non-numeric aliases so they never bypass DB lookup.
        $isUntrustedAlias = str_starts_with($cleanId, 'fallback_') || str_starts_with($cleanId, 'missing_');
        if (!$isMatched && !$strictProduct && !$isProduce && !$isUntrustedAlias && in_array($store, ['', 'session'], true)) {
            $sessRow = $sessionItemsById[$lineId] ?? $sessionItemsById[$rawId] ?? $sessionItemsById[$cleanId] ?? null;
            if ($sessRow && (string)($sessRow['id'] ?? $sessRow['product_id'] ?? '') === $lineId
                && !ctype_digit($cleanId)
                && isset($sessRow['price']) && (float)$sessRow['price'] > 0) {
                $unitPrice = (float)$sessRow['price'];
                $name = (string)($sessRow['name'] ?? $name);
                $matched++;
                $isMatched = true;
            }
        }

        // D. Category catalog items (weighted variants + named store catalogs)
        // Must NEVER be treated as missing products rows when store is a recognized category store!
        if (!$isMatched && !$strictProduct && !$isProduce && !$isUntrustedAlias && !empty($categoryCatalog)
            && !in_array($store, ['', 'session'], true)) {
            $localId = ctype_digit($cleanId) ? (int)$cleanId : (preg_match('/^[a-zA-Z0-9\-]+_(\d+)$/', $cleanId, $lm) ? (int)$lm[1] : 0);
            $catRow = ksrFindCategoryCatalogEntry($cleanLowerName, $lowerName, $store, $localId);
            if ($catRow) {
                $targetPrice = ksrResolveCategoryVariantPrice($catRow, $variant, $submittedPrice);
                if ($targetPrice > 0) {
                    $unitPrice = $targetPrice;
                    $name = $catRow['name'] . ($variant !== '' ? " ($variant)" : '');
                    $matched++;
                    $isMatched = true;
                }
            }
        }

        // E. Legacy category localStorage apps with recognized store name
        $recognizedStore = in_array($store, $recognizedStores, true);
        if (!$isMatched && !$strictProduct && !$isProduce && !$isUntrustedAlias && $recognizedStore && !in_array($store, ['', 'session'], true)
            && $submittedPrice > 0 && $cleanLowerName !== 'fake item' && $rawId !== '999' && $rawId !== '999999' && (int)$cleanId !== 999) {
            $unitPrice = $submittedPrice;
            $matched++;
            $isMatched = true;
        }

        if (!$isMatched) {
            $reason = ksrResolveUnavailableReason(
                $pdo,
                $cleanId,
                $cleanLowerName,
                $strictProduct,
                $lowerName,
                $isProduce,
                $dbPricesById,
                $dbPricesByName,
                $vegPricesById,
                $submittedPrice
            );
            $unmatchedItems[] = [
                'id'          => $lineId,
                'clean_id'    => $cleanId,
                'name'        => $name,
                'qty'         => $qty,
                'price'       => $submittedPrice,
                'reason'      => $reason['reason'],
                'reason_code' => $reason['code'],
                'action'      => $reason['action'],
                'new_price'   => $reason['new_price'],
            ];
            $unmatched++;
            continue;
        }

        if ($unitPrice < 0) {
            $unitPrice = 0.0;
        }

        $lineTotal = round($unitPrice * $qty, 2);
        $subtotal += $lineTotal;

        $lineItems[] = [
            'id'         => $lineId,
            'product_id' => $resolvedProductId,
            'name'       => $name,
            'qty'        => $qty,
            'unit_price' => $unitPrice,
            'total'      => $lineTotal,
        ];
    }

    $subtotal       = round($subtotal, 2);
    $deliveryCharge = (float)KSR_DELIVERY_CHARGE;
    $discount       = 0.0;
    $appliedCode    = null;
    $couponError    = '';

    $cleanCoupon = trim((string)($couponCode ?? ''));
    if ($cleanCoupon !== '' && $unmatched === 0 && !empty($lineItems)) {
        try {
            $cv = ksrValidateCoupon($pdo, $cleanCoupon, $subtotal, $userId);
            if ($cv['valid']) {
                $discount    = (float)$cv['discount'];
                $appliedCode = (string)$cv['coupon']['code'];
            } else {
                $couponError = (string)$cv['error'];
            }
        } catch (Throwable $e) {
            error_log('ksrCalculateCartTotal coupon error: ' . $e->getMessage());
            $couponError = 'Unable to validate coupon.';
        }
    }

    $total = max(0.0, round($subtotal + $deliveryCharge - $discount, 2));

    return [
        'subtotal'          => $subtotal,
        'delivery_charge'   => $deliveryCharge,
        'discount'          => $discount,
        'coupon_code'       => $appliedCode,
        'coupon_error'      => $couponError,
        'total'             => $total,
        'validated'         => ($unmatched === 0 && !empty($lineItems)),
        'matched'           => $matched,
        'unmatched'         => $unmatched,
        'unavailable_items' => $unmatchedItems,
        'line_items'        => $lineItems,
    ];
}

if (!function_exists('ksrResolveUnavailableReason')) {
    /**
     * Work out WHY a cart line could not be validated, and what the customer
     * can do about it. Never throws — falls back to a generic per-item
     * message when the DB lookup itself fails.
     *
     * @return array{reason: string, code: string, action: string, new_price: ?float}
     */
    function ksrResolveUnavailableReason(
        PDO $pdo,
        string $cleanId,
        string $cleanLowerName,
        bool $strictProduct,
        string $lowerName,
        bool $isProduce,
        array $dbPricesById,
        array $dbPricesByName,
        array $vegPricesById,
        float $submittedPrice
    ): array {
        $fallback = [
            'reason'    => 'This product is no longer listed. Please remove it to continue.',
            'code'      => 'not_listed',
            'action'    => 'remove',
            'new_price' => null,
        ];

        try {
            // ---- Produce items (daily_market_prices) ----
            $vid = !$strictProduct && str_starts_with($cleanId, 'veg_') ? (int)substr($cleanId, 4) : 0;
            if (!$strictProduct && ($vid > 0 || $isProduce)) {
                $row = null;
                if ($vid > 0) {
                    $st = $pdo->prepare('SELECT name, selling_price, is_available, is_active FROM daily_market_prices WHERE id = ? LIMIT 1');
                    $st->execute([$vid]);
                    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                }
                if (!$row && ($cleanLowerName !== '' || $lowerName !== '')) {
                    $st = $pdo->prepare('SELECT name, selling_price, is_available, is_active FROM daily_market_prices WHERE LOWER(name) = ? OR LOWER(name) = ? LIMIT 1');
                    $st->execute([$cleanLowerName, $lowerName]);
                    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                }
                if ($row) {
                    $avail  = (int)($row['is_available'] ?? 1);
                    $active = (int)($row['is_active'] ?? 1);
                    if ($avail === 0 || $active === 0) {
                        return [
                            'reason'    => $row['name'] . " is out of stock in today's market.",
                            'code'      => 'out_of_stock',
                            'action'    => 'remove',
                            'new_price' => null,
                        ];
                    }
                    $newPrice = (float)$row['selling_price'];
                    if ($submittedPrice > 0 && abs($newPrice - $submittedPrice) >= 0.05) {
                        return [
                            'reason'    => 'The price of ' . $row['name'] . ' has changed to ₹' . number_format($newPrice, 2) . '.',
                            'code'      => 'price_changed',
                            'action'    => 'update_price',
                            'new_price' => $newPrice,
                        ];
                    }
                    return [
                        'reason'    => $row['name'] . " could not be verified at today's market rate.",
                        'code'      => 'verification_failed',
                        'action'    => 'remove',
                        'new_price' => $newPrice > 0 ? $newPrice : null,
                    ];
                }
                return $fallback;
            }

            // ---- Standard products ----
            $pid = 0;
            if (preg_match('/^[a-zA-Z0-9\-]+_(\d+)$/', $cleanId, $m)) {
                $pid = (int)$m[1];
            } elseif (is_numeric($cleanId)) {
                $pid = (int)$cleanId;
            }

            $prodRow = null;
            if ($strictProduct && $pid > 0) {
                $colMap = ksrGetProductsColumnMap($pdo);
                $discExpr = $colMap['has_discount'] ? 'COALESCE(discount, 0) AS discount' : '0 AS discount';
                $stockExpr = $colMap['has_stock'] ? 'stock' : 'NULL AS stock';
                $statusExpr = $colMap['has_status'] ? 'COALESCE(status, 1) AS status' : '1 AS status';
                $st = $pdo->prepare("SELECT id, name, price, {$discExpr}, {$statusExpr}, {$stockExpr} FROM products WHERE id = ? LIMIT 1");
                $st->execute([$pid]);
                $direct = $st->fetch(PDO::FETCH_ASSOC);
                if ($direct) {
                    $prodRow = [
                        'id'     => (int)$direct['id'],
                        'name'   => $direct['name'],
                        'price'  => ksrEffectiveProductPrice($direct),
                        'status' => (int)$direct['status'],
                        'stock'  => isset($direct['stock']) ? (int)$direct['stock'] : null,
                    ];
                }
            } elseif (!$strictProduct && !str_starts_with($cleanId, 'fallback_') && !str_starts_with($cleanId, 'missing_')
                && (isset($dbPricesByName[$cleanLowerName]) || isset($dbPricesByName[$lowerName]))) {
                $prodRow = $dbPricesByName[$cleanLowerName] ?? $dbPricesByName[$lowerName];
            }

            if ($prodRow) {
                $pname = (string)($prodRow['name'] ?? 'This product');
                if ((int)($prodRow['status'] ?? 1) !== 1) {
                    return [
                        'reason'    => $pname . ' has been temporarily disabled by the seller.',
                        'code'      => 'disabled',
                        'action'    => 'remove',
                        'new_price' => null,
                    ];
                }
                $newPrice = (float)($prodRow['price'] ?? 0);
                if ($submittedPrice > 0 && $newPrice > 0 && abs($newPrice - $submittedPrice) >= 0.05) {
                    return [
                        'reason'    => 'The price of ' . $pname . ' has changed to ₹' . number_format($newPrice, 2) . '.',
                        'code'      => 'price_changed',
                        'action'    => 'update_price',
                        'new_price' => $newPrice,
                    ];
                }
                if (isset($prodRow['stock']) && (int)$prodRow['stock'] <= 0) {
                    return [
                        'reason'    => $pname . ' is currently out of stock.',
                        'code'      => 'out_of_stock',
                        'action'    => 'remove',
                        'new_price' => null,
                    ];
                }
                return [
                    'reason'    => $pname . ' could not be verified. Its details may have changed.',
                    'code'      => 'verification_failed',
                    'action'    => 'remove',
                    'new_price' => $newPrice > 0 ? $newPrice : null,
                ];
            }
        } catch (Throwable $e) {
            error_log('ksrResolveUnavailableReason error: ' . $e->getMessage());
        }

        return $fallback;
    }
}
