<?php
// ============================================================
// includes/b2b_notifications.php
// Multi-Vendor B2B Shop Owner Digest & WhatsApp Notification Engine
// Supports both SQLite and MySQL cleanly via bound DateTimeImmutable
// ISO bounds and shared helpers from includes/b2b_marketplace.php.
// ============================================================
declare(strict_types=1);

$ksrB2bMarketplaceFile = __DIR__ . '/b2b_marketplace.php';
if (is_file($ksrB2bMarketplaceFile)) {
    require_once $ksrB2bMarketplaceFile;
}

$ksrWaInterfaceFile = dirname(__DIR__) . '/admin/inc/whatsapp/WhatsAppProviderInterface.php';
if (is_file($ksrWaInterfaceFile)) {
    require_once $ksrWaInterfaceFile;
}

$ksrWaFactoryFile = dirname(__DIR__) . '/admin/inc/whatsapp/WhatsAppFactory.php';
if (is_file($ksrWaFactoryFile)) {
    require_once $ksrWaFactoryFile;
}

if (!function_exists('_ksrB2bNotifIsSqlite')) {
    function _ksrB2bNotifIsSqlite(PDO $pdo): bool
    {
        return function_exists('ksrB2bIsSqlite')
            ? ksrB2bIsSqlite($pdo)
            : strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    }
}

if (!function_exists('_ksrB2bNotifNow')) {
    function _ksrB2bNotifNow(?PDO $pdo = null): string
    {
        return function_exists('ksrB2bNow') ? ksrB2bNow($pdo) : date('Y-m-d H:i:s');
    }
}

if (!function_exists('_ksrB2bNotifExec')) {
    function _ksrB2bNotifExec(PDO $pdo, string $sql, array $params = []): PDOStatement
    {
        if (function_exists('ksrB2bExecStatement')) {
            return ksrB2bExecStatement($pdo, $sql, $params);
        }
        $stmt = $pdo->prepare($sql);
        $idx = 1;
        foreach ($params as $value) {
            $type = $value === null ? PDO::PARAM_NULL : (is_int($value) || is_bool($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            $stmt->bindValue($idx++, is_bool($value) ? ($value ? 1 : 0) : $value, $type);
        }
        $stmt->execute();
        return $stmt;
    }
}

if (!function_exists('_ksrB2bNotifEnsureAuditTables')) {
    /**
     * Ensures `whatsapp_logs` and `notifications` exist even on isolated test DBs,
     * and inspects `notifications` columns once per PDO connection.
     *
     * @return array<int, string> Lowercase columns available on `notifications`.
     */
    function _ksrB2bNotifEnsureAuditTables(PDO $pdo): array
    {
        static $cachedNotifCols = [];
        $key = spl_object_id($pdo);
        if (isset($cachedNotifCols[$key])) {
            return $cachedNotifCols[$key];
        }

        $isSqlite = _ksrB2bNotifIsSqlite($pdo);
        $getCols = static function (string $table) use ($pdo, $isSqlite): array {
            if (function_exists('ksrB2bTableColumns')) {
                return ksrB2bTableColumns($pdo, $table);
            }
            try {
                $cols = $isSqlite
                    ? $pdo->query("PRAGMA table_info(`{$table}`)")->fetchAll(PDO::FETCH_COLUMN, 1)
                    : $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN, 0);
                return array_map(static fn($c) => strtolower((string)$c), $cols ?: []);
            } catch (Throwable $e) {
                return [];
            }
        };

        try {
            if ($isSqlite) {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `whatsapp_logs` (
                    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `recipient` TEXT NOT NULL DEFAULT '',
                    `template` TEXT NOT NULL DEFAULT '',
                    `message` TEXT NOT NULL DEFAULT '',
                    `status` TEXT NOT NULL DEFAULT 'sent',
                    `response_payload` TEXT,
                    `created_at` TEXT DEFAULT (datetime('now'))
                )");
            } else {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `whatsapp_logs` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `recipient` VARCHAR(40) NOT NULL DEFAULT '',
                    `template` VARCHAR(100) NOT NULL DEFAULT '',
                    `message` TEXT NOT NULL,
                    `status` VARCHAR(32) NOT NULL DEFAULT 'sent',
                    `response_payload` TEXT DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
        } catch (Throwable $e) {
            error_log('b2b_notifications whatsapp_logs ensure: ' . $e->getMessage());
        }

        $notifCols = $getCols('notifications');
        if ($notifCols === []) {
            try {
                if ($isSqlite) {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS `notifications` (
                        `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                        `user_id` INTEGER,
                        `type` TEXT,
                        `title` TEXT,
                        `subject` TEXT,
                        `message` TEXT,
                        `link` TEXT,
                        `is_read` INTEGER DEFAULT 0,
                        `read_at` TEXT,
                        `created_at` TEXT DEFAULT (datetime('now'))
                    )");
                } else {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS `notifications` (
                        `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        `user_id` INT NOT NULL,
                        `type` VARCHAR(40) NOT NULL DEFAULT 'system',
                        `title` VARCHAR(200) NOT NULL,
                        `subject` VARCHAR(255) NULL DEFAULT NULL,
                        `message` TEXT NOT NULL,
                        `link` VARCHAR(255) NULL DEFAULT NULL,
                        `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                        `read_at` DATETIME NULL DEFAULT NULL,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                }
                $notifCols = $getCols('notifications');
            } catch (Throwable $e) {
                error_log('b2b_notifications notifications ensure: ' . $e->getMessage());
            }
        }

        $cachedNotifCols[$key] = $notifCols;
        return $notifCols;
    }
}

if (!function_exists('ksrB2bNormalizeWhatsAppPhone')) {
    /**
     * Normalizes a phone number into digits-only E.164 format compatible with
     * Meta WhatsApp Cloud API (e.g. `919876543210`).
     * Prepends `91` for 10-digit Indian numbers; returns '' if invalid.
     */
    function ksrB2bNormalizeWhatsAppPhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';
        if ($digits === '' || preg_match('/^0+$/', $digits) === 1) {
            return '';
        }

        if (str_starts_with($digits, '00')) {
            $digits = ltrim(substr($digits, 2), '0');
        } elseif (str_starts_with($digits, '0')) {
            $digits = ltrim($digits, '0');
        }

        if (strlen($digits) === 10) {
            return '91' . $digits;
        }

        if (strlen($digits) < 11 || strlen($digits) > 15) {
            return '';
        }

        // Country code 91 (India) always has 12 total digits (91 + 10 digits)
        if (str_starts_with($digits, '91') && strlen($digits) !== 12) {
            return '';
        }

        return $digits;
    }
}

if (!function_exists('ksrB2bResolvePeriodWindow')) {
    /**
     * Resolves inclusive ISO date bounds and period keys for daily, weekly, or monthly digests.
     *
     * @param string      $periodType    'daily' | 'weekly' | 'monthly'
     * @param string|null $referenceDate Optional YYYY-MM-DD (or YYYY-MM) reference date
     * @param string      $windowMode    'current' (period containing referenceDate) or
     *                                   'completed' (previous completed day/week/month)
     *
     * @return array{period_type: string, period_key: string, label: string, window_mode: string, start_at: string, end_at: string}
     * @throws InvalidArgumentException
     */
    function ksrB2bResolvePeriodWindow(
        string $periodType,
        ?string $referenceDate = null,
        string $windowMode = 'current'
    ): array {
        $normalizedType = strtolower(trim($periodType));
        if (!in_array($normalizedType, ['daily', 'weekly', 'monthly'], true)) {
            throw new InvalidArgumentException(
                "Unsupported period type '{$periodType}'. Expected daily, weekly, or monthly."
            );
        }

        $normalizedWindow = strtolower(trim($windowMode));
        if (!in_array($normalizedWindow, ['current', 'completed'], true)) {
            throw new InvalidArgumentException(
                "Unsupported window mode '{$windowMode}'. Expected current or completed."
            );
        }

        $tzName = date_default_timezone_get() ?: 'Asia/Kolkata';
        $tz = new DateTimeZone($tzName);

        $refRaw = $referenceDate === null ? '' : trim($referenceDate);
        if ($refRaw === '') {
            $dt = new DateTimeImmutable('now', $tz);
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $refRaw) === 1) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $refRaw, $tz);
            $errors = DateTimeImmutable::getLastErrors();
            $hasErrors = is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);
            if ($parsed === false || $hasErrors || $parsed->format('Y-m-d') !== $refRaw) {
                throw new InvalidArgumentException("Invalid reference date '{$refRaw}'. Expected valid YYYY-MM-DD.");
            }
            $dt = $parsed;
        } elseif (preg_match('/^\d{4}-\d{2}$/', $refRaw) === 1) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $refRaw . '-01', $tz);
            $errors = DateTimeImmutable::getLastErrors();
            $hasErrors = is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);
            if ($parsed === false || $hasErrors || $parsed->format('Y-m') !== $refRaw) {
                throw new InvalidArgumentException("Invalid reference month '{$refRaw}'. Expected valid YYYY-MM.");
            }
            $dt = $parsed;
        } else {
            try {
                $dt = new DateTimeImmutable($refRaw, $tz);
            } catch (Throwable $e) {
                throw new InvalidArgumentException("Invalid reference date '{$refRaw}'.", 0, $e);
            }
        }

        if ($normalizedType === 'daily') {
            $target = $normalizedWindow === 'completed' ? $dt->modify('-1 day') : $dt;
            $start = $target->setTime(0, 0, 0);
            $end   = $target->setTime(23, 59, 59);
            return [
                'period_type' => 'daily',
                'period_key'  => $start->format('Y-m-d'),
                'label'       => 'Daily (' . $start->format('d M Y') . ')',
                'window_mode' => $normalizedWindow,
                'start_at'    => $start->format('Y-m-d H:i:s'),
                'end_at'      => $end->format('Y-m-d H:i:s'),
            ];
        }

        if ($normalizedType === 'weekly') {
            $target  = $normalizedWindow === 'completed' ? $dt->modify('-1 week') : $dt;
            $isoYear = (int)$target->format('o');
            $isoWeek = (int)$target->format('W');
            $monday  = $target->setISODate($isoYear, $isoWeek, 1)->setTime(0, 0, 0);
            $sunday  = $target->setISODate($isoYear, $isoWeek, 7)->setTime(23, 59, 59);
            return [
                'period_type' => 'weekly',
                'period_key'  => $monday->format('o-\WW'),
                'label'       => 'Weekly (' . $monday->format('d M') . ' - ' . $sunday->format('d M Y') . ')',
                'window_mode' => $normalizedWindow,
                'start_at'    => $monday->format('Y-m-d H:i:s'),
                'end_at'      => $sunday->format('Y-m-d H:i:s'),
            ];
        }

        $firstDay = $normalizedWindow === 'completed'
            ? $dt->modify('first day of last month')->setTime(0, 0, 0)
            : $dt->modify('first day of this month')->setTime(0, 0, 0);
        $lastDay = $firstDay->modify('last day of this month')->setTime(23, 59, 59);
        return [
            'period_type' => 'monthly',
            'period_key'  => $firstDay->format('Y-m'),
            'label'       => 'Monthly (' . $firstDay->format('M Y') . ')',
            'window_mode' => $normalizedWindow,
            'start_at'    => $firstDay->format('Y-m-d H:i:s'),
            'end_at'      => $lastDay->format('Y-m-d H:i:s'),
        ];
    }
}

if (!function_exists('ksrB2bBuildOwnerDigestMetrics')) {
    /**
     * Aggregates catalogue, low-stock, top-selling, unique, and seller B2B order metrics
     * for a single shop within the resolved period window.
     * Seller sales are aggregated strictly from seller items in `b2b_order_items`
     * (never from buyer-side `b2b_orders.b2b_customer_id`).
     */
    function ksrB2bBuildOwnerDigestMetrics(
        PDO $pdo,
        int $shopId,
        string $periodType,
        ?string $referenceDate = null,
        string $windowMode = 'current'
    ): array {
        if (function_exists('ksrB2bEnsureSchema')) {
            ksrB2bEnsureSchema($pdo);
        }

        $window = ksrB2bResolvePeriodWindow($periodType, $referenceDate, $windowMode);

        if ($shopId <= 0) {
            return [
                'shop_id'                   => $shopId,
                'period_type'               => $window['period_type'],
                'period_key'                => $window['period_key'],
                'period_label'              => $window['label'],
                'label'                     => $window['label'],
                'window_mode'               => $window['window_mode'],
                'start_at'                  => $window['start_at'],
                'end_at'                    => $window['end_at'],
                'total_products'            => 0,
                'approved_products'         => 0,
                'pending_products'          => 0,
                'unique_products_count'     => 0,
                'best_sellers_count'        => 0,
                'low_stock_count'           => 0,
                'low_stock_items'           => [],
                'top_best_sellers'          => [],
                'unique_highlights'         => [],
                'orders_count'              => 0,
                'gross_sales'               => 0.0,
                'pending_fulfillment_count' => 0,
                'pending_orders_count'      => 0,
            ];
        }

        // 1. Product summary counts for this shop
        $prodStmt = _ksrB2bNotifExec(
            $pdo,
            "SELECT
                COUNT(*) AS `total_products`,
                COALESCE(SUM(CASE WHEN LOWER(COALESCE(`approval_status`, '')) = 'approved' THEN 1 ELSE 0 END), 0) AS `approved_products`,
                COALESCE(SUM(CASE WHEN LOWER(COALESCE(`approval_status`, '')) = 'pending' THEN 1 ELSE 0 END), 0) AS `pending_products`,
                COALESCE(SUM(CASE WHEN COALESCE(`is_unique`, 0) = 1 AND LOWER(COALESCE(`approval_status`, '')) = 'approved' AND LOWER(COALESCE(`status`, 'active')) = 'active' THEN 1 ELSE 0 END), 0) AS `unique_products_count`,
                COALESCE(SUM(CASE WHEN COALESCE(`is_best_seller`, 0) = 1 AND LOWER(COALESCE(`approval_status`, '')) = 'approved' AND LOWER(COALESCE(`status`, 'active')) = 'active' THEN 1 ELSE 0 END), 0) AS `best_sellers_count`,
                COALESCE(SUM(CASE WHEN LOWER(COALESCE(`status`, 'active')) = 'active' AND COALESCE(`stock`, 0) <= COALESCE(`low_stock_threshold`, 5) THEN 1 ELSE 0 END), 0) AS `low_stock_count`
             FROM `b2b_shop_products`
             WHERE `b2b_customer_id` = ?",
            [$shopId]
        );
        $prodAgg = $prodStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // 2. Low-stock active products (up to 5)
        $lowStmt = _ksrB2bNotifExec(
            $pdo,
            "SELECT `id`, `product_name`, `sku`, `category`, `selling_price`, `stock`, `low_stock_threshold`
             FROM `b2b_shop_products`
             WHERE `b2b_customer_id` = ?
               AND `status` = 'active'
               AND `stock` <= `low_stock_threshold`
             ORDER BY `stock` ASC, `id` ASC
             LIMIT 5",
            [$shopId]
        );
        $lowStockItems = $lowStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // 3. Top 3 approved active best-selling products
        $bestStmt = _ksrB2bNotifExec(
            $pdo,
            "SELECT `id`, `product_name`, `sku`, `category`, `selling_price`, `stock`,
                    `is_unique`, `is_best_seller`, `sales_count`, `views_count`
             FROM `b2b_shop_products`
             WHERE `b2b_customer_id` = ?
               AND `approval_status` = 'approved'
               AND `status` = 'active'
             ORDER BY COALESCE(`is_best_seller`, 0) DESC,
                      COALESCE(`sales_count`, 0) DESC,
                      COALESCE(`views_count`, 0) DESC,
                      `id` ASC
             LIMIT 3",
            [$shopId]
        );
        $topBestSellers = $bestStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // 4. Top 3 approved active unique products
        $uniqStmt = _ksrB2bNotifExec(
            $pdo,
            "SELECT `id`, `product_name`, `sku`, `category`, `selling_price`, `stock`,
                    `sales_count`, `views_count`
             FROM `b2b_shop_products`
             WHERE `b2b_customer_id` = ?
               AND `approval_status` = 'approved'
               AND `status` = 'active'
               AND `is_unique` = 1
             ORDER BY COALESCE(`sales_count`, 0) DESC,
                      COALESCE(`views_count`, 0) DESC,
                      `id` ASC
             LIMIT 3",
            [$shopId]
        );
        $uniqueHighlights = $uniqStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // 5. Seller B2B sales stats strictly from seller items in b2b_order_items (never buyer-side b2b_orders.b2b_customer_id)
        $orderStmt = _ksrB2bNotifExec(
            $pdo,
            "SELECT
                COUNT(DISTINCT CASE
                    WHEN LOWER(COALESCE(o.`status`, '')) NOT IN ('cancelled', 'rejected')
                     AND o.`created_at` BETWEEN ? AND ?
                    THEN o.`id` ELSE NULL END) AS `orders_count`,
                COALESCE(SUM(CASE
                    WHEN LOWER(COALESCE(o.`status`, '')) NOT IN ('cancelled', 'rejected')
                     AND o.`created_at` BETWEEN ? AND ?
                    THEN COALESCE(oi.`total`, oi.`unit_price` * oi.`qty`, 0) ELSE 0 END), 0) AS `gross_sales`,
                COUNT(DISTINCT CASE
                    WHEN LOWER(COALESCE(o.`status`, '')) IN ('pending', 'processing', 'awaiting_fulfillment')
                    THEN o.`id` ELSE NULL END) AS `pending_fulfillment_count`
             FROM `b2b_order_items` oi
             INNER JOIN (
                 SELECT `id` FROM `b2b_order_items` WHERE `seller_shop_id` = ?
                 UNION
                 SELECT oi2.`id` FROM `b2b_order_items` oi2
                 INNER JOIN `b2b_shop_products` sp ON sp.`id` = oi2.`b2b_shop_product_id`
                 WHERE sp.`b2b_customer_id` = ?
                 UNION
                 SELECT `id` FROM `b2b_order_items` WHERE `seller_shop_id` IS NULL AND `b2b_customer_id` = ?
             ) matched ON matched.`id` = oi.`id`
             INNER JOIN `b2b_orders` o ON o.`id` = oi.`order_id`",
            [
                $window['start_at'],
                $window['end_at'],
                $window['start_at'],
                $window['end_at'],
                $shopId,
                $shopId,
                $shopId,
            ]
        );
        $orderAgg = $orderStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $pendingFulfillment = (int)($orderAgg['pending_fulfillment_count'] ?? 0);

        return [
            'shop_id'                   => $shopId,
            'period_type'               => $window['period_type'],
            'period_key'                => $window['period_key'],
            'period_label'              => $window['label'],
            'label'                     => $window['label'],
            'window_mode'               => $window['window_mode'],
            'start_at'                  => $window['start_at'],
            'end_at'                    => $window['end_at'],
            'total_products'            => (int)($prodAgg['total_products'] ?? 0),
            'approved_products'         => (int)($prodAgg['approved_products'] ?? 0),
            'pending_products'          => (int)($prodAgg['pending_products'] ?? 0),
            'unique_products_count'     => (int)($prodAgg['unique_products_count'] ?? 0),
            'best_sellers_count'        => (int)($prodAgg['best_sellers_count'] ?? 0),
            'low_stock_count'           => (int)($prodAgg['low_stock_count'] ?? 0),
            'low_stock_items'           => $lowStockItems,
            'top_best_sellers'          => $topBestSellers,
            'unique_highlights'         => $uniqueHighlights,
            'orders_count'              => (int)($orderAgg['orders_count'] ?? 0),
            'gross_sales'               => round((float)($orderAgg['gross_sales'] ?? 0), 2),
            'pending_fulfillment_count' => $pendingFulfillment,
            'pending_orders_count'      => $pendingFulfillment,
        ];
    }
}

if (!function_exists('_ksrB2bNotifTruncate')) {
    function _ksrB2bNotifTruncate(string $text, int $maxLen): string
    {
        $clean = trim(preg_replace('/[\r\n\t]+/', ' ', $text) ?? '');
        if ($maxLen <= 0 || mb_strlen($clean, 'UTF-8') <= $maxLen) {
            return $clean;
        }
        if ($maxLen <= 3) {
            return mb_substr($clean, 0, $maxLen, 'UTF-8');
        }
        return rtrim(mb_substr($clean, 0, $maxLen - 3, 'UTF-8')) . '...';
    }
}

if (!function_exists('ksrB2bFormatOwnerWhatsAppMessage')) {
    /**
     * Formats a concise plain-text WhatsApp digest (<= 950 chars) for a shop owner.
     * Never accesses or exposes bank account, IFSC, PAN, UPI, or credential fields.
     */
    function ksrB2bFormatOwnerWhatsAppMessage(array $shop, array $metrics): string
    {
        $shopName    = _ksrB2bNotifTruncate((string)($shop['business_name'] ?? 'Your Shop'), 60) ?: 'Your Shop';
        $periodLabel = _ksrB2bNotifTruncate(
            (string)($metrics['period_label'] ?? $metrics['label'] ?? ucfirst((string)($metrics['period_type'] ?? 'daily'))),
            45
        );

        $ordersCount   = (int)($metrics['orders_count'] ?? 0);
        $grossSales    = number_format((float)($metrics['gross_sales'] ?? 0), 2);
        $pendingOrders = (int)($metrics['pending_fulfillment_count'] ?? $metrics['pending_orders_count'] ?? 0);
        $approvedProd  = (int)($metrics['approved_products'] ?? 0);
        $pendingProd   = (int)($metrics['pending_products'] ?? 0);
        $uniqueCount   = (int)($metrics['unique_products_count'] ?? 0);
        $lowStockCount = (int)($metrics['low_stock_count'] ?? 0);

        $lines = [
            '*KSR GURU JI - Shop Update*',
            "Period: {$periodLabel}",
            "Shop: {$shopName}",
            '',
            "Orders: {$ordersCount} | Sales: Rs. {$grossSales}",
            "Pending Fulfillment: {$pendingOrders}",
            sprintf(
                'Catalogue: %d live%s | Unique: %d',
                $approvedProd,
                $pendingProd > 0 ? " ({$pendingProd} pending)" : '',
                $uniqueCount
            ),
        ];

        $topSellers = is_array($metrics['top_best_sellers'] ?? null) ? $metrics['top_best_sellers'] : [];
        if ($topSellers !== []) {
            $lines[] = '';
            $lines[] = 'Top Sellers:';
            foreach (array_slice($topSellers, 0, 3) as $item) {
                $name  = _ksrB2bNotifTruncate((string)($item['product_name'] ?? 'Item'), 36);
                $sales = (int)($item['sales_count'] ?? 0);
                $views = (int)($item['views_count'] ?? 0);
                $stat  = $sales > 0 ? "{$sales} sold" : "{$views} views";
                $lines[] = "- {$name} ({$stat})";
            }
        }

        $lowItems = is_array($metrics['low_stock_items'] ?? null) ? $metrics['low_stock_items'] : [];
        if ($lowStockCount > 0 && $lowItems !== []) {
            $lines[] = '';
            $lines[] = "Low Stock Alert ({$lowStockCount}):";
            $shown = array_slice($lowItems, 0, 3);
            foreach ($shown as $item) {
                $name  = _ksrB2bNotifTruncate((string)($item['product_name'] ?? 'Item'), 34);
                $stock = (int)($item['stock'] ?? 0);
                $lines[] = "- {$name} ({$stock} left)";
            }
            if ($lowStockCount > count($shown)) {
                $more = $lowStockCount - count($shown);
                $lines[] = "(+{$more} more low-stock items)";
            }
        }

        $cta = 'Manage orders & stock: /b2b/owner.php';
        $lines[] = '';
        $lines[] = $cta;

        $msg = implode("\n", $lines);

        // Enforce strict <= 950 char WhatsApp digest budget while preserving CTA
        if (mb_strlen($msg, 'UTF-8') > 950) {
            $suffix = "\n\n{$cta}";
            $budget = 950 - mb_strlen($suffix, 'UTF-8');
            $body   = mb_substr($msg, 0, max(0, $budget - 3), 'UTF-8');
            $lastNl = mb_strrpos($body, "\n", 0, 'UTF-8');
            if ($lastNl !== false && $lastNl > (int)($budget * 0.6)) {
                $body = mb_substr($body, 0, $lastNl, 'UTF-8');
            } else {
                $body = rtrim($body) . '...';
            }
            $msg = rtrim($body) . $suffix;
        }

        return $msg;
    }
}

if (!function_exists('ksrB2bSendOwnerDigest')) {
    /**
     * Dispatches (or previews via dry_run) a period digest for a single B2B shop owner.
     *
     * Options:
     * - reference_date (?string): YYYY-MM-DD override
     * - window ('current'|'completed'): period window mode (default 'current')
     * - dry_run (bool): compute metrics and message without DB log writes or provider calls
     * - force (bool): resend even if already `sent` for `(shopId, periodType, periodKey, 'whatsapp')`.
     *   Forced resends keep the original `'whatsapp'` log untouched for audit integrity and insert
     *   a distinct `'whatsapp_manual_<His>_<hex>'` channel row so `uniq_b2b_notif_period` never collides.
     *   Previous `'failed'` or stale `'pending'` rows on `'whatsapp'` are retried in-place.
     * - allow_unapproved (bool): bypass `approved = 1` gate
     * - provider (?WhatsAppProviderInterface): optional injected provider for tests
     */
    function ksrB2bSendOwnerDigest(PDO $pdo, array $shop, string $periodType, array $options = []): array
    {
        if (function_exists('ksrB2bEnsureSchema')) {
            ksrB2bEnsureSchema($pdo);
        }

        $referenceDate   = isset($options['reference_date']) ? (string)$options['reference_date'] : null;
        if ($referenceDate === '') {
            $referenceDate = null;
        }
        $windowMode      = isset($options['window']) ? (string)$options['window'] : 'current';
        $window          = ksrB2bResolvePeriodWindow($periodType, $referenceDate, $windowMode);
        $periodType      = $window['period_type'];
        $periodKey       = $window['period_key'];
        $dryRun          = !empty($options['dry_run']);
        $force           = !empty($options['force']);
        $allowUnapproved = !empty($options['allow_unapproved']);

        $shopId = (int)($shop['id'] ?? 0);
        if ($shopId <= 0) {
            return [
                'ok'          => false,
                'status'      => 'failed',
                'shop_id'     => $shopId,
                'period_type' => $periodType,
                'period_key'  => $periodKey,
                'error'       => 'Valid shop record with positive id is required.',
                'dry_run'     => $dryRun,
            ];
        }

        // 1. Approval gate
        if (!$allowUnapproved && (int)($shop['approved'] ?? 0) !== 1) {
            return [
                'ok'          => true,
                'status'      => 'skipped_unapproved',
                'shop_id'     => $shopId,
                'period_type' => $periodType,
                'period_key'  => $periodKey,
                'dry_run'     => $dryRun,
            ];
        }

        // 2. Opt-in & period frequency toggle gate
        $toggleCol = 'notify_' . $periodType;
        if ((int)($shop['whatsapp_opt_in'] ?? 0) !== 1 || (int)($shop[$toggleCol] ?? 0) !== 1) {
            return [
                'ok'          => true,
                'status'      => 'skipped_opted_out',
                'shop_id'     => $shopId,
                'period_type' => $periodType,
                'period_key'  => $periodKey,
                'dry_run'     => $dryRun,
            ];
        }

        // 3. Valid phone gate (whatsapp_number ?: phone)
        $rawWa    = trim((string)($shop['whatsapp_number'] ?? ''));
        $rawPhone = trim((string)($shop['phone'] ?? ''));
        $rawBest  = $rawWa !== '' ? $rawWa : $rawPhone;
        $normalizedPhone = ksrB2bNormalizeWhatsAppPhone($rawBest);
        if ($normalizedPhone === '') {
            return [
                'ok'          => true,
                'status'      => 'skipped_no_phone',
                'shop_id'     => $shopId,
                'period_type' => $periodType,
                'period_key'  => $periodKey,
                'dry_run'     => $dryRun,
            ];
        }

        // 4. Period deduplication check
        $dupStmt = _ksrB2bNotifExec(
            $pdo,
            "SELECT `id`, `delivery_status`, `sent_at`
             FROM `b2b_owner_notification_logs`
             WHERE `b2b_customer_id` = ?
               AND `period_type` = ?
               AND `period_key` = ?
               AND `channel` = 'whatsapp'
             LIMIT 1",
            [$shopId, $periodType, $periodKey]
        );
        $existingLog = $dupStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($existingLog !== null && strtolower((string)($existingLog['delivery_status'] ?? '')) === 'sent' && !$force) {
            return [
                'ok'          => true,
                'status'      => 'skipped_duplicate',
                'shop_id'     => $shopId,
                'period_type' => $periodType,
                'period_key'  => $periodKey,
                'phone'       => $normalizedPhone,
                'log_id'      => (int)$existingLog['id'],
                'dry_run'     => $dryRun,
            ];
        }

        // 5. Build digest metrics & message
        $metrics = ksrB2bBuildOwnerDigestMetrics($pdo, $shopId, $periodType, $referenceDate, $windowMode);
        $message = ksrB2bFormatOwnerWhatsAppMessage($shop, $metrics);

        if ($dryRun) {
            return [
                'ok'          => true,
                'status'      => 'dry_run',
                'shop_id'     => $shopId,
                'period_type' => $periodType,
                'period_key'  => $periodKey,
                'window_mode' => $window['window_mode'],
                'phone'       => $normalizedPhone,
                'message'     => $message,
                'metrics'     => $metrics,
                'dry_run'     => true,
            ];
        }

        // 6. Resolve WhatsApp provider
        $provider = $options['provider'] ?? null;
        if ($provider !== null) {
            if (!interface_exists('WhatsAppProviderInterface') || !($provider instanceof WhatsAppProviderInterface)) {
                throw new InvalidArgumentException('Provided provider must implement WhatsAppProviderInterface.');
            }
        } else {
            if (!class_exists('WhatsAppFactory')) {
                throw new RuntimeException('WhatsAppFactory is unavailable.');
            }
            $provider = WhatsAppFactory::make($pdo);
        }
        $driverName = substr((string)$provider->name(), 0, 60);

        $notifCols = _ksrB2bNotifEnsureAuditTables($pdo);
        $metricsJson = json_encode($metrics, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($metricsJson)) {
            $metricsJson = '{}';
        }
        $now = _ksrB2bNotifNow($pdo);

        // 7. Record pending row in b2b_owner_notification_logs
        $logId   = 0;
        $channel = 'whatsapp';

        if ($existingLog === null) {
            $ins = $pdo->prepare(
                "INSERT INTO `b2b_owner_notification_logs`
                    (`b2b_customer_id`, `period_type`, `period_key`, `channel`, `recipient_phone`,
                     `message_text`, `metrics_json`, `delivery_status`, `provider_driver`, `error_message`, `created_at`, `sent_at`)
                 VALUES (?, ?, ?, 'whatsapp', ?, ?, ?, 'pending', ?, NULL, ?, NULL)"
            );
            $ins->execute([
                $shopId,
                $periodType,
                $periodKey,
                $normalizedPhone,
                $message,
                $metricsJson,
                $driverName,
                $now,
            ]);
            $logId = (int)$pdo->lastInsertId();
        } elseif (strtolower((string)($existingLog['delivery_status'] ?? '')) !== 'sent') {
            $logId = (int)$existingLog['id'];
            $upd = $pdo->prepare(
                "UPDATE `b2b_owner_notification_logs`
                 SET `recipient_phone` = ?, `message_text` = ?, `metrics_json` = ?,
                     `delivery_status` = 'pending', `provider_driver` = ?, `error_message` = NULL, `sent_at` = NULL
                 WHERE `id` = ?"
            );
            $upd->execute([
                $normalizedPhone,
                $message,
                $metricsJson,
                $driverName,
                $logId,
            ]);
        } else {
            // Forced resend when 'whatsapp' row is already 'sent': append audit row under unique manual channel.
            $channel = substr('whatsapp_manual_' . gmdate('His') . '_' . bin2hex(random_bytes(2)), 0, 40);
            $ins = $pdo->prepare(
                "INSERT INTO `b2b_owner_notification_logs`
                    (`b2b_customer_id`, `period_type`, `period_key`, `channel`, `recipient_phone`,
                     `message_text`, `metrics_json`, `delivery_status`, `provider_driver`, `error_message`, `created_at`, `sent_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, NULL, ?, NULL)"
            );
            $ins->execute([
                $shopId,
                $periodType,
                $periodKey,
                $channel,
                $normalizedPhone,
                $message,
                $metricsJson,
                $driverName,
                $now,
            ]);
            $logId = (int)$pdo->lastInsertId();
        }

        // 8. Dispatch via WhatsApp provider (prefer business-initiated digest template when supported)
        $accepted = false;
        $errorMsg = '';
        try {
            $accepted = method_exists($provider, 'sendDigestMessage')
                ? (bool)$provider->sendDigestMessage($normalizedPhone, $message)
                : (bool)$provider->sendMessage($normalizedPhone, $message);
            if (!$accepted) {
                $errCode = method_exists($provider, 'lastErrorCode') ? trim((string)$provider->lastErrorCode()) : '';
                if ($driverName === 'unconfigured') {
                    $errorMsg = 'WhatsApp provider is not configured.';
                } elseif ($driverName === 'log') {
                    $errorMsg = 'WhatsApp provider is in log-only development mode.';
                } elseif ($errCode !== '') {
                    $errorMsg = 'Provider error: ' . $errCode;
                } else {
                    $errorMsg = 'Provider "' . $driverName . '" did not accept the message.';
                }
            }
        } catch (Throwable $e) {
            $accepted = false;
            $errorMsg = $e->getMessage() ?: 'Provider exception during send.';
        }

        $doneAt = _ksrB2bNotifNow($pdo);
        if ($accepted) {
            $pdo->prepare(
                "UPDATE `b2b_owner_notification_logs`
                 SET `delivery_status` = 'sent', `error_message` = NULL, `sent_at` = ?
                 WHERE `id` = ?"
            )->execute([$doneAt, $logId]);
        } else {
            $pdo->prepare(
                "UPDATE `b2b_owner_notification_logs`
                 SET `delivery_status` = 'failed', `error_message` = ?, `sent_at` = NULL
                 WHERE `id` = ?"
            )->execute([$errorMsg, $logId]);
        }

        // 9. Audit row in whatsapp_logs
        try {
            $waStmt = $pdo->prepare(
                "INSERT INTO `whatsapp_logs` (`recipient`, `template`, `message`, `status`, `response_payload`, `created_at`)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $waStmt->execute([
                $normalizedPhone,
                'b2b_owner_digest_' . $periodType,
                $message,
                $accepted ? 'sent' : 'failed',
                $accepted
                    ? ('accepted by ' . $driverName . ' [' . $periodKey . ']')
                    : ($errorMsg . ' [' . $periodKey . ']'),
                $doneAt,
            ]);
        } catch (Throwable $e) {
            error_log('b2b_notifications whatsapp_logs insert: ' . $e->getMessage());
        }

        // 10. In-app bell notification row when user_id > 0 and message delivered
        $ownerUserId = (int)($shop['user_id'] ?? 0);
        if ($accepted && $ownerUserId > 0 && $notifCols !== []) {
            try {
                $title = _ksrB2bNotifTruncate(
                    'Shop ' . ucfirst($periodType) . ' Digest (' . $periodKey . ')',
                    190
                );
                $cols   = ['`user_id`', '`type`', '`title`', '`message`', '`is_read`', '`created_at`'];
                $vals   = [$ownerUserId, 'system', $title, $message, 0, $doneAt];
                if (in_array('subject', $notifCols, true)) {
                    $cols[] = '`subject`';
                    $vals[] = $title;
                }
                if (in_array('link', $notifCols, true)) {
                    $cols[] = '`link`';
                    $vals[] = '/b2b/owner.php';
                }
                $ph = implode(',', array_fill(0, count($cols), '?'));
                _ksrB2bNotifExec(
                    $pdo,
                    'INSERT INTO `notifications` (' . implode(', ', $cols) . ") VALUES ({$ph})",
                    $vals
                );
            } catch (Throwable $e) {
                error_log('b2b_notifications bell insert: ' . $e->getMessage());
            }
        }

        return [
            'ok'              => $accepted,
            'status'          => $accepted ? 'sent' : 'failed',
            'shop_id'         => $shopId,
            'period_type'     => $periodType,
            'period_key'      => $periodKey,
            'window_mode'     => $window['window_mode'],
            'channel'         => $channel,
            'log_id'          => $logId,
            'phone'           => $normalizedPhone,
            'provider_driver' => $driverName,
            'message'         => $message,
            'metrics'         => $metrics,
            'error'           => $accepted ? null : $errorMsg,
            'dry_run'         => false,
        ];
    }
}

if (!function_exists('ksrB2bDispatchScheduledOwnerDigests')) {
    /**
     * Dispatches owner digests across all shops using keyset cursor pagination
     * (`WHERE id > ? ORDER BY id ASC LIMIT 200`) to scale cleanly to 10,000+ shops.
     */
    function ksrB2bDispatchScheduledOwnerDigests(PDO $pdo, string $periodType, array $options = []): array
    {
        if (function_exists('ksrB2bEnsureSchema')) {
            ksrB2bEnsureSchema($pdo);
        }

        $referenceDate = isset($options['reference_date']) ? (string)$options['reference_date'] : null;
        if ($referenceDate === '') {
            $referenceDate = null;
        }
        $windowMode  = isset($options['window']) ? (string)$options['window'] : 'current';
        $window      = ksrB2bResolvePeriodWindow($periodType, $referenceDate, $windowMode);
        $dryRun      = !empty($options['dry_run']);
        $shopId      = isset($options['shop_id']) && $options['shop_id'] !== null && (int)$options['shop_id'] > 0
            ? (int)$options['shop_id']
            : null;
        $batchSize   = max(1, min(500, (int)($options['batch_size'] ?? 200)));
        $sampleLimit = max(1, min(100, (int)($options['sample_limit'] ?? 20)));

        // Resolve provider once before scanning 10,000+ shops
        $sendOptions = $options;
        $sendOptions['window'] = $window['window_mode'];
        if (!$dryRun) {
            if (isset($options['provider']) && $options['provider'] !== null) {
                if (!interface_exists('WhatsAppProviderInterface') || !($options['provider'] instanceof WhatsAppProviderInterface)) {
                    throw new InvalidArgumentException('Provided provider must implement WhatsAppProviderInterface.');
                }
            } else {
                if (!class_exists('WhatsAppFactory')) {
                    throw new RuntimeException('WhatsAppFactory is unavailable.');
                }
                $sendOptions['provider'] = WhatsAppFactory::make($pdo);
            }
        }

        $report = [
            'ok'                 => true,
            'period_type'        => $window['period_type'],
            'period_key'         => $window['period_key'],
            'period_label'       => $window['label'],
            'window_mode'        => $window['window_mode'],
            'start_at'           => $window['start_at'],
            'end_at'             => $window['end_at'],
            'scanned'            => 0,
            'sent'               => 0,
            'would_send'         => 0,
            'skipped_duplicate'  => 0,
            'skipped_opted_out'  => 0,
            'skipped_unapproved' => 0,
            'skipped_no_phone'   => 0,
            'failed'             => 0,
            'dry_run'            => $dryRun,
            'samples'            => [],
        ];

        $recordResult = static function (array $shop, array $res) use (&$report, $sampleLimit): void {
            $report['scanned']++;
            $status = (string)($res['status'] ?? 'failed');
            switch ($status) {
                case 'sent':
                    $report['sent']++;
                    break;
                case 'dry_run':
                    $report['would_send']++;
                    break;
                case 'skipped_duplicate':
                    $report['skipped_duplicate']++;
                    break;
                case 'skipped_opted_out':
                    $report['skipped_opted_out']++;
                    break;
                case 'skipped_unapproved':
                    $report['skipped_unapproved']++;
                    break;
                case 'skipped_no_phone':
                    $report['skipped_no_phone']++;
                    break;
                default:
                    $report['failed']++;
                    break;
            }

            if (count($report['samples']) < $sampleLimit) {
                $report['samples'][] = [
                    'shop_id'       => (int)($shop['id'] ?? 0),
                    'business_name' => (string)($shop['business_name'] ?? ''),
                    'status'        => $status,
                    'phone'         => $res['phone'] ?? null,
                    'channel'       => $res['channel'] ?? null,
                    'message'       => $res['message'] ?? null,
                    'error'         => $res['error'] ?? null,
                ];
            }
        };

        if ($shopId !== null) {
            $st = _ksrB2bNotifExec($pdo, "SELECT * FROM `b2b_customers` WHERE `id` = ? LIMIT 1", [$shopId]);
            $shop = $st->fetch(PDO::FETCH_ASSOC);
            if (!$shop) {
                $report['ok']    = false;
                $report['error'] = "Shop #{$shopId} not found.";
                return $report;
            }
            $res = ksrB2bSendOwnerDigest($pdo, $shop, $window['period_type'], $sendOptions);
            $recordResult($shop, $res);
            return $report;
        }

        $lastId = 0;
        while (true) {
            $cursorStmt = _ksrB2bNotifExec(
                $pdo,
                "SELECT * FROM `b2b_customers` WHERE `id` > ? ORDER BY `id` ASC LIMIT ?",
                [$lastId, $batchSize]
            );
            $rows = $cursorStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($rows === []) {
                break;
            }

            foreach ($rows as $shop) {
                $lastId = (int)$shop['id'];
                $res = ksrB2bSendOwnerDigest($pdo, $shop, $window['period_type'], $sendOptions);
                $recordResult($shop, $res);
            }

            if (count($rows) < $batchSize) {
                break;
            }
        }

        return $report;
    }
}

if (!function_exists('ksrB2bListOwnerNotificationLogs')) {
    /**
     * Lists owner notification digest logs paginated for Owner Dashboard & Admin UI.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    function ksrB2bListOwnerNotificationLogs(PDO $pdo, ?int $shopId = null, int $page = 1, int $perPage = 25): array
    {
        if (function_exists('ksrB2bEnsureSchema')) {
            ksrB2bEnsureSchema($pdo);
        }

        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset  = ($page - 1) * $perPage;

        $where  = [];
        $params = [];
        if ($shopId !== null && $shopId > 0) {
            $where[]  = 'l.`b2b_customer_id` = ?';
            $params[] = $shopId;
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = _ksrB2bNotifExec($pdo, "SELECT COUNT(*) FROM `b2b_owner_notification_logs` l {$whereSql}", $params);
        $total = (int)$countStmt->fetchColumn();

        $dataSql = "SELECT l.*,
                           s.`business_name` AS `shop_name`,
                           s.`city` AS `shop_city`,
                           s.`owner_name` AS `shop_owner_name`
                    FROM `b2b_owner_notification_logs` l
                    LEFT JOIN `b2b_customers` s ON s.`id` = l.`b2b_customer_id`
                    {$whereSql}
                    ORDER BY l.`id` DESC
                    LIMIT ? OFFSET ?";
        $dataStmt = _ksrB2bNotifExec($pdo, $dataSql, array_merge($params, [$perPage, $offset]));
        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$row) {
            $decoded = null;
            if (!empty($row['metrics_json']) && is_string($row['metrics_json'])) {
                $parsed = json_decode($row['metrics_json'], true);
                if (is_array($parsed)) {
                    $decoded = $parsed;
                }
            }
            $row['metrics'] = $decoded;
        }
        unset($row);

        return [
            'items'       => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }
}
