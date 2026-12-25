<?php
// ============================================================
// includes/b2b_marketplace.php
// Multi-Vendor B2B 10K Shop Marketplace Schema & Domain Engine
// Supports both SQLite and MySQL cleanly via PDO::ATTR_DRIVER_NAME.
// ============================================================
declare(strict_types=1);

if (!function_exists('ksrB2bIsSqlite')) {
    function ksrB2bIsSqlite(PDO $pdo): bool
    {
        return strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    }
}

if (!function_exists('_ksrB2bIsSqlite')) {
    function _ksrB2bIsSqlite(PDO $pdo): bool
    {
        return ksrB2bIsSqlite($pdo);
    }
}

if (!function_exists('ksrB2bNow')) {
    function ksrB2bNow(?PDO $pdo = null): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('_ksrB2bNow')) {
    function _ksrB2bNow(): string
    {
        return ksrB2bNow();
    }
}

if (!function_exists('ksrB2bParseBool')) {
    function ksrB2bParseBool(mixed $value, int $default = 0): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_int($value) || is_float($value)) {
            return ((int)$value) !== 0 ? 1 : 0;
        }
        $norm = strtolower(trim((string)($value ?? '')));
        if ($norm === '') {
            return $default;
        }
        if (in_array($norm, ['0', 'false', 'no', 'off', 'n'], true)) {
            return 0;
        }
        if (in_array($norm, ['1', 'true', 'yes', 'on', 'y'], true)) {
            return 1;
        }
        return $default;
    }
}

if (!function_exists('ksrB2bExecStatement')) {
    /**
     * Prepares and executes a SQL statement with explicit PDO parameter types.
     * Required when PDO::ATTR_EMULATE_PREPARES is false on MySQL (e.g. LIMIT/OFFSET).
     */
    function ksrB2bExecStatement(PDO $pdo, string $sql, array $params = []): PDOStatement
    {
        $stmt = $pdo->prepare($sql);
        _ksrB2bExecute($stmt, $params);
        return $stmt;
    }
}

if (!function_exists('_ksrB2bExecute')) {
    /**
     * Execute a prepared statement with explicit PDO parameter types.
     * Required when PDO::ATTR_EMULATE_PREPARES is false on MySQL (e.g. LIMIT/OFFSET).
     */
    function _ksrB2bExecute(PDOStatement $stmt, array $params = []): void
    {
        $idx = 1;
        foreach ($params as $value) {
            if ($value === null) {
                $stmt->bindValue($idx, null, PDO::PARAM_NULL);
            } elseif (is_int($value)) {
                $stmt->bindValue($idx, $value, PDO::PARAM_INT);
            } elseif (is_bool($value)) {
                $stmt->bindValue($idx, $value ? 1 : 0, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($idx, (string)$value, PDO::PARAM_STR);
            }
            $idx++;
        }
        $stmt->execute();
    }
}

if (!function_exists('_ksrB2bLikeEscape')) {
    function _ksrB2bLikeEscape(string $term): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
    }
}

if (!function_exists('ksrB2bTableColumns')) {
    /**
     * Returns lowercase column names for an existing table, or [] if absent.
     *
     * @return array<int, string>
     */
    function ksrB2bTableColumns(PDO $pdo, string $table): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return [];
        }
        try {
            if (ksrB2bIsSqlite($pdo)) {
                $cols = $pdo->query("PRAGMA table_info(`{$table}`)")->fetchAll(PDO::FETCH_COLUMN, 1);
            } else {
                $cols = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN, 0);
            }
            return array_map(static fn($c) => strtolower((string)$c), $cols ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('_ksrB2bTableColumns')) {
    function _ksrB2bTableColumns(PDO $pdo, string $table): array
    {
        return ksrB2bTableColumns($pdo, $table);
    }
}

if (!function_exists('_ksrB2bEnsureColumns')) {
    /**
     * @param array<string, array{sqlite: string, mysql: string}> $columns
     */
    function _ksrB2bEnsureColumns(PDO $pdo, string $table, array $columns): void
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return;
        }
        $isSqlite = _ksrB2bIsSqlite($pdo);
        $existing = _ksrB2bTableColumns($pdo, $table);
        foreach ($columns as $colName => $defs) {
            if (in_array(strtolower($colName), $existing, true)) {
                continue;
            }
            $colDef = $isSqlite ? $defs['sqlite'] : $defs['mysql'];
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$colName}` {$colDef}");
            $existing[] = strtolower($colName);
        }
    }
}

if (!function_exists('_ksrB2bEnsureIndexes')) {
    /**
     * @param array<string, array{cols: string, unique?: bool}> $indexes
     */
    function _ksrB2bEnsureIndexes(PDO $pdo, string $table, array $indexes): void
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return;
        }
        $isSqlite = _ksrB2bIsSqlite($pdo);
        if ($isSqlite) {
            foreach ($indexes as $idxName => $spec) {
                $prefix = !empty($spec['unique']) ? 'CREATE UNIQUE INDEX IF NOT EXISTS' : 'CREATE INDEX IF NOT EXISTS';
                $pdo->exec("{$prefix} `{$idxName}` ON `{$table}` ({$spec['cols']})");
            }
            return;
        }

        $existingIdx = [];
        $rows = $pdo->query("SHOW INDEX FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows ?: [] as $row) {
            if (!empty($row['Key_name'])) {
                $existingIdx[strtolower((string)$row['Key_name'])] = true;
            }
        }
        foreach ($indexes as $idxName => $spec) {
            if (isset($existingIdx[strtolower($idxName)])) {
                continue;
            }
            $kind = !empty($spec['unique']) ? 'ADD UNIQUE INDEX' : 'ADD INDEX';
            $pdo->exec("ALTER TABLE `{$table}` {$kind} `{$idxName}` ({$spec['cols']})");
            $existingIdx[strtolower($idxName)] = true;
        }
    }
}

if (!function_exists('ksrB2bEnsureSchema')) {
    /**
     * Ensures all B2B 10K Marketplace tables, columns, and composite indexes exist
     * uniformly on both SQLite and MySQL. Cached once per PDO object instance.
     */
    function ksrB2bEnsureSchema(PDO $pdo): void
    {
        static $ensured = [];
        $key = spl_object_id($pdo);
        if (isset($ensured[$key])) {
            return;
        }

        $isSqlite = _ksrB2bIsSqlite($pdo);
        $autoInc  = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY';
        $ts       = $isSqlite ? "TEXT NOT NULL DEFAULT (datetime('now'))" : 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP';
        $dtNull   = $isSqlite ? 'TEXT NULL DEFAULT NULL' : 'DATETIME NULL DEFAULT NULL';
        $boolCol  = $isSqlite ? 'INTEGER' : 'TINYINT(1)';

        // 1. Core existing B2B tables
        $pdo->exec("CREATE TABLE IF NOT EXISTS `b2b_customers` (
            `id`            {$autoInc},
            `user_id`       INT NOT NULL,
            `business_name` VARCHAR(150) NOT NULL,
            `gst_number`    VARCHAR(20) NULL,
            `contact_name`  VARCHAR(100) NOT NULL,
            `phone`         VARCHAR(15) NOT NULL,
            `email`         VARCHAR(150) NULL,
            `address`       TEXT NOT NULL,
            `city`          VARCHAR(80) NOT NULL,
            `state`         VARCHAR(80) NOT NULL DEFAULT 'Karnataka',
            `pincode`       VARCHAR(10) NOT NULL,
            `approved`      {$boolCol} NOT NULL DEFAULT 0,
            `created_at`    {$ts}
        )" . ($isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));

        $pdo->exec("CREATE TABLE IF NOT EXISTS `b2b_orders` (
            `id`              {$autoInc},
            `b2b_customer_id` INT NOT NULL,
            `user_id`         INT NOT NULL,
            `order_number`    VARCHAR(30) NOT NULL UNIQUE,
            `status`          VARCHAR(30) NOT NULL DEFAULT 'pending',
            `subtotal`        DECIMAL(12,2) NOT NULL DEFAULT 0,
            `delivery_charge` DECIMAL(10,2) NOT NULL DEFAULT 0,
            `total`           DECIMAL(12,2) NOT NULL DEFAULT 0,
            `notes`           TEXT NULL,
            `created_at`      {$ts}
        )" . ($isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));

        $pdo->exec("CREATE TABLE IF NOT EXISTS `b2b_order_items` (
            `id`                  {$autoInc},
            `order_id`            INT NOT NULL,
            `product_id`          INT NULL,
            `b2b_shop_product_id` INT NULL,
            `b2b_customer_id`     INT NULL,
            `seller_shop_id`      INT NULL,
            `product_name`        VARCHAR(200) NOT NULL,
            `unit_price`          DECIMAL(10,2) NOT NULL,
            `qty`                 INT NOT NULL,
            `total`               DECIMAL(12,2) NOT NULL
        )" . ($isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));

        $pdo->exec("CREATE TABLE IF NOT EXISTS `b2b_price_tiers` (
            `id`         {$autoInc},
            `product_id` INT NOT NULL,
            `min_qty`    INT NOT NULL DEFAULT 1,
            `price`      DECIMAL(10,2) NOT NULL,
            `created_at` {$ts}
        )" . ($isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));

        // 2. Additive columns on b2b_customers for 10,000-shop KYC & notifications
        _ksrB2bEnsureColumns($pdo, 'b2b_customers', [
            'shop_slug'           => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(160) NULL DEFAULT NULL'],
            'shop_category'       => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(100) NULL DEFAULT NULL'],
            'shop_type'           => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(60) NULL DEFAULT NULL'],
            'owner_name'          => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(120) NULL DEFAULT NULL'],
            'whatsapp_number'     => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(20) NULL DEFAULT NULL'],
            'secondary_phone'     => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(20) NULL DEFAULT NULL'],
            'pan_number'          => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(20) NULL DEFAULT NULL'],
            'fssai_number'        => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(30) NULL DEFAULT NULL'],
            'shop_description'    => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'TEXT NULL'],
            'opening_hours'       => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(120) NULL DEFAULT NULL'],
            'delivery_radius_km'  => ['sqlite' => 'REAL NULL DEFAULT 10', 'mysql' => 'DECIMAL(6,2) NULL DEFAULT 10.00'],
            'min_order_amount'    => ['sqlite' => 'REAL NULL DEFAULT 0', 'mysql' => 'DECIMAL(10,2) NULL DEFAULT 0.00'],
            'shop_logo'           => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(255) NULL DEFAULT NULL'],
            'shop_banner'         => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(255) NULL DEFAULT NULL'],
            'bank_account_holder' => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(120) NULL DEFAULT NULL'],
            'bank_account_number' => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(40) NULL DEFAULT NULL'],
            'bank_ifsc'           => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(20) NULL DEFAULT NULL'],
            'bank_name'           => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(120) NULL DEFAULT NULL'],
            'upi_id'              => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'VARCHAR(120) NULL DEFAULT NULL'],
            'kyc_status'          => ['sqlite' => "TEXT NOT NULL DEFAULT 'draft'", 'mysql' => "VARCHAR(30) NOT NULL DEFAULT 'draft'"],
            'rejection_reason'    => ['sqlite' => 'TEXT NULL DEFAULT NULL', 'mysql' => 'TEXT NULL'],
            'approved_at'         => ['sqlite' => $dtNull, 'mysql' => $dtNull],
            'whatsapp_opt_in'     => ['sqlite' => 'INTEGER NOT NULL DEFAULT 1', 'mysql' => 'TINYINT(1) NOT NULL DEFAULT 1'],
            'notify_daily'        => ['sqlite' => 'INTEGER NOT NULL DEFAULT 1', 'mysql' => 'TINYINT(1) NOT NULL DEFAULT 1'],
            'notify_weekly'       => ['sqlite' => 'INTEGER NOT NULL DEFAULT 1', 'mysql' => 'TINYINT(1) NOT NULL DEFAULT 1'],
            'notify_monthly'      => ['sqlite' => 'INTEGER NOT NULL DEFAULT 1', 'mysql' => 'TINYINT(1) NOT NULL DEFAULT 1'],
            'updated_at'          => ['sqlite' => $dtNull, 'mysql' => $dtNull],
        ]);

        // Backfill legacy approved rows without re-approving revoked rows (approved=0)
        $pdo->exec("UPDATE `b2b_customers` SET `kyc_status` = 'approved' WHERE `approved` = 1 AND (`kyc_status` IS NULL OR `kyc_status` = '' OR `kyc_status` = 'draft')");

        _ksrB2bEnsureIndexes($pdo, 'b2b_customers', [
            'idx_b2b_cust_app_kyc_id' => ['cols' => '`approved`, `kyc_status`, `id`'],
            'idx_b2b_cust_kyc_app_id' => ['cols' => '`kyc_status`, `approved`, `id`'],
            'idx_b2b_cust_user'       => ['cols' => '`user_id`'],
            'idx_b2b_cust_cat_app'    => ['cols' => '`shop_category`, `approved`'],
            'idx_b2b_cust_city_app'   => ['cols' => '`city`, `approved`'],
            'idx_b2b_cust_pin_app'    => ['cols' => '`pincode`, `approved`'],
            'idx_b2b_cust_slug'       => ['cols' => '`shop_slug`'],
        ]);

        // 3. Additive columns & indexes on b2b_order_items and b2b_orders
        _ksrB2bEnsureColumns($pdo, 'b2b_order_items', [
            'b2b_shop_product_id' => ['sqlite' => 'INTEGER NULL DEFAULT NULL', 'mysql' => 'INT NULL DEFAULT NULL'],
            'b2b_customer_id'     => ['sqlite' => 'INTEGER NULL DEFAULT NULL', 'mysql' => 'INT NULL DEFAULT NULL'],
            'seller_shop_id'      => ['sqlite' => 'INTEGER NULL DEFAULT NULL', 'mysql' => 'INT NULL DEFAULT NULL'],
        ]);
        _ksrB2bEnsureIndexes($pdo, 'b2b_order_items', [
            'idx_b2b_oi_order'      => ['cols' => '`order_id`'],
            'idx_b2b_oi_cust_order' => ['cols' => '`b2b_customer_id`, `order_id`'],
            'idx_boi_seller_shop'   => ['cols' => '`seller_shop_id`, `order_id`'],
            'idx_boi_shop_prod'     => ['cols' => '`b2b_shop_product_id`'],
        ]);
        _ksrB2bEnsureIndexes($pdo, 'b2b_orders', [
            'idx_b2b_ord_cust_created' => ['cols' => '`b2b_customer_id`, `created_at`'],
            'idx_b2b_ord_user'         => ['cols' => '`user_id`, `id`'],
        ]);

        // 4. Shop products table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `b2b_shop_products` (
            `id`                   {$autoInc},
            `b2b_customer_id`      INT NOT NULL,
            `catalogue_product_id` INT NULL DEFAULT NULL,
            `product_name`         VARCHAR(200) NOT NULL,
            `slug`                 VARCHAR(220) NULL DEFAULT NULL,
            `sku`                  VARCHAR(80) NULL DEFAULT NULL,
            `barcode`              VARCHAR(80) NULL DEFAULT NULL,
            `brand`                VARCHAR(120) NULL DEFAULT NULL,
            `category`             VARCHAR(100) NULL DEFAULT NULL,
            `description`          TEXT NULL,
            `unit`                 VARCHAR(40) NOT NULL DEFAULT 'unit',
            `selling_price`        DECIMAL(12,2) NOT NULL DEFAULT 0,
            `mrp`                  DECIMAL(12,2) NULL DEFAULT 0,
            `wholesale_min_qty`    INT NOT NULL DEFAULT 1,
            `wholesale_price`      DECIMAL(12,2) NULL DEFAULT 0,
            `stock`                INT NOT NULL DEFAULT 0,
            `low_stock_threshold`  INT NOT NULL DEFAULT 5,
            `image_path`           VARCHAR(255) NULL DEFAULT NULL,
            `listing_tag`          VARCHAR(30) NOT NULL DEFAULT 'standard',
            `is_unique`            {$boolCol} NOT NULL DEFAULT 0,
            `is_best_seller`       {$boolCol} NOT NULL DEFAULT 0,
            `sales_count`          INT NOT NULL DEFAULT 0,
            `views_count`          INT NOT NULL DEFAULT 0,
            `approval_status`      VARCHAR(30) NOT NULL DEFAULT 'pending',
            `rejection_reason`     TEXT NULL,
            `status`               VARCHAR(30) NOT NULL DEFAULT 'active',
            `created_at`           {$ts},
            `updated_at`           {$dtNull}
        )" . ($isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));

        _ksrB2bEnsureIndexes($pdo, 'b2b_shop_products', [
            'idx_b2b_sp_shop_app_stat_id'   => ['cols' => '`b2b_customer_id`, `approval_status`, `status`, `id`'],
            'idx_b2b_sp_unique_app_stat_id' => ['cols' => '`is_unique`, `approval_status`, `status`, `id`'],
            'idx_b2b_sp_best_sales_app'     => ['cols' => '`is_best_seller`, `sales_count`, `approval_status`'],
            'idx_b2b_sp_cat_app_stat'       => ['cols' => '`category`, `approval_status`, `status`'],
            'idx_b2b_sp_shop_sku'           => ['cols' => '`b2b_customer_id`, `sku`'],
            'idx_b2b_sp_barcode'            => ['cols' => '`barcode`'],
        ]);

        // 5. Bulk CSV import jobs table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `b2b_import_jobs` (
            `id`              {$autoInc},
            `b2b_customer_id` INT NOT NULL,
            `filename`        VARCHAR(255) NOT NULL,
            `total_rows`      INT NOT NULL DEFAULT 0,
            `imported_rows`   INT NOT NULL DEFAULT 0,
            `updated_rows`    INT NOT NULL DEFAULT 0,
            `failed_rows`     INT NOT NULL DEFAULT 0,
            `error_summary`   TEXT NULL,
            `created_at`      {$ts}
        )" . ($isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));

        _ksrB2bEnsureIndexes($pdo, 'b2b_import_jobs', [
            'idx_b2b_imp_shop_id' => ['cols' => '`b2b_customer_id`, `id`'],
        ]);

        // 6. Owner WhatsApp / notification digest log table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `b2b_owner_notification_logs` (
            `id`              {$autoInc},
            `b2b_customer_id` INT NOT NULL,
            `period_type`     VARCHAR(20) NOT NULL,
            `period_key`      VARCHAR(20) NOT NULL,
            `channel`         VARCHAR(40) NOT NULL DEFAULT 'whatsapp',
            `recipient_phone` VARCHAR(30) NULL DEFAULT NULL,
            `message_text`    TEXT NULL,
            `metrics_json`    TEXT NULL,
            `delivery_status` VARCHAR(30) NOT NULL DEFAULT 'pending',
            `provider_driver` VARCHAR(60) NULL DEFAULT NULL,
            `error_message`   TEXT NULL,
            `created_at`      {$ts},
            `sent_at`         {$dtNull}
        )" . ($isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));

        _ksrB2bEnsureIndexes($pdo, 'b2b_owner_notification_logs', [
            'uniq_b2b_notif_period' => ['cols' => '`b2b_customer_id`, `period_type`, `period_key`, `channel`', 'unique' => true],
            'idx_b2b_notif_status'  => ['cols' => '`delivery_status`, `created_at`'],
        ]);

        $ensured[$key] = true;
    }
}

if (!function_exists('_ksrB2bSlugify')) {
    function _ksrB2bSlugify(string $text, string $fallback = 'item'): string
    {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        if ($slug === '') {
            return $fallback;
        }
        return substr($slug, 0, 120);
    }
}

if (!function_exists('_ksrB2bUniqueShopSlug')) {
    function _ksrB2bUniqueShopSlug(PDO $pdo, string $businessName, ?int $excludeShopId = null): string
    {
        $base = _ksrB2bSlugify($businessName, 'shop');
        $candidate = $base;
        $counter = 2;

        while (true) {
            if ($excludeShopId !== null && $excludeShopId > 0) {
                $st = $pdo->prepare("SELECT id FROM `b2b_customers` WHERE `shop_slug` = ? AND `id` != ? LIMIT 1");
                $st->execute([$candidate, $excludeShopId]);
            } else {
                $st = $pdo->prepare("SELECT id FROM `b2b_customers` WHERE `shop_slug` = ? LIMIT 1");
                $st->execute([$candidate]);
            }
            if (!$st->fetchColumn()) {
                return $candidate;
            }
            $candidate = substr($base, 0, 105) . '-' . $counter;
            $counter++;
            if ($counter > 50) {
                $candidate = substr($base, 0, 100) . '-' . bin2hex(random_bytes(4));
                return $candidate;
            }
        }
    }
}

if (!function_exists('_ksrB2bSanitizePublicShop')) {
    /**
     * Strips sensitive KYC/banking secrets before returning a shop in public endpoints.
     */
    function _ksrB2bSanitizePublicShop(array $shop): array
    {
        $sensitive = [
            'bank_account_holder',
            'bank_account_number',
            'bank_ifsc',
            'bank_name',
            'upi_id',
            'pan_number',
            'rejection_reason',
        ];
        foreach ($sensitive as $field) {
            unset($shop[$field]);
        }
        return $shop;
    }
}

if (!function_exists('_ksrB2bPaginate')) {
    function _ksrB2bPaginate(
        PDO $pdo,
        string $countSql,
        string $dataSql,
        array $params,
        int $page,
        int $perPage,
        ?callable $mapper = null
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $countStmt = $pdo->prepare($countSql);
        _ksrB2bExecute($countStmt, $params);
        $total = (int)$countStmt->fetchColumn();

        $dataStmt = $pdo->prepare($dataSql . ' LIMIT ? OFFSET ?');
        _ksrB2bExecute($dataStmt, array_merge($params, [$perPage, $offset]));
        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($mapper !== null) {
            $rows = array_map($mapper, $rows);
        }

        return [
            'items'       => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }
}

if (!function_exists('_ksrB2bHtaccessRules')) {
    function _ksrB2bHtaccessRules(): string
    {
        return <<<'HTACCESS'
# Disable directory browsing
Options -Indexes

# Disable PHP execution if mod_php is active
<IfModule mod_php.c>
    php_flag engine off
</IfModule>
<IfModule mod_php7.c>
    php_flag engine off
</IfModule>
<IfModule mod_php8.c>
    php_flag engine off
</IfModule>

# Remove script handlers
<IfModule mod_mime.c>
    RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pl .py .cgi .sh
    RemoveType .php .phtml .phar
</IfModule>

# Block hidden files (.htaccess, .env, etc.)
<FilesMatch "^\.">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>

# Strictly block PHP, scripts, HTML, SVG, and config files (including double extensions)
<FilesMatch "(?i)\.(?:php[0-9s]?|pht|phtml|phar|pl|py|rb|cgi|asp|aspx|jsp|sh|bash|exe|dll|bat|cmd|sql|log|ini|env|bak|inc|svg|svgz|html?|xhtml|js|mjs|xml)(?:\.|$)">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>

# Prevent MIME-sniffing when serving uploaded images
<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
</IfModule>
HTACCESS;
    }
}

if (!function_exists('ksrB2bFindOwnerShop')) {
    function ksrB2bFindOwnerShop(PDO $pdo, int $userId): ?array
    {
        ksrB2bEnsureSchema($pdo);
        if ($userId <= 0) {
            return null;
        }
        $st = $pdo->prepare("SELECT * FROM `b2b_customers` WHERE `user_id` = ? ORDER BY `id` DESC LIMIT 1");
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('ksrB2bFindShopById')) {
    function ksrB2bFindShopById(PDO $pdo, int $shopId): ?array
    {
        ksrB2bEnsureSchema($pdo);
        if ($shopId <= 0) {
            return null;
        }
        $st = $pdo->prepare("SELECT * FROM `b2b_customers` WHERE `id` = ? LIMIT 1");
        $st->execute([$shopId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('ksrB2bUploadSafeImage')) {
    /**
     * Validates and stores an uploaded image safely in uploads/b2b/<subDir>/
     * with finfo MIME + getimagesize() verification and .htaccess protection.
     */
    function ksrB2bUploadSafeImage(array $file, string $subDir = 'products', int $maxBytes = 3145728): array
    {
        $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($errorCode !== UPLOAD_ERR_OK) {
            $errMap = [
                UPLOAD_ERR_INI_SIZE   => 'Uploaded file exceeds server upload limit.',
                UPLOAD_ERR_FORM_SIZE  => 'Uploaded file exceeds form size limit.',
                UPLOAD_ERR_PARTIAL    => 'Uploaded file was only partially uploaded.',
                UPLOAD_ERR_NO_FILE    => 'No image file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload folder.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write uploaded file to disk.',
                UPLOAD_ERR_EXTENSION  => 'Image upload stopped by PHP extension.',
            ];
            return [
                'ok'      => false,
                'success' => false,
                'path'    => null,
                'error'   => $errMap[$errorCode] ?? 'Upload error occurred.',
            ];
        }

        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_file($tmpName) || !is_readable($tmpName)) {
            return ['ok' => false, 'success' => false, 'path' => null, 'error' => 'Invalid temporary upload file.'];
        }
        if (PHP_SAPI !== 'cli' && !is_uploaded_file($tmpName)) {
            return ['ok' => false, 'success' => false, 'path' => null, 'error' => 'Untrusted upload file source.'];
        }

        $maxBytes = max(1024, $maxBytes);
        $realSize = @filesize($tmpName);
        if ($realSize === false || $realSize <= 0 || $realSize > $maxBytes || (int)($file['size'] ?? 0) > $maxBytes) {
            return [
                'ok'      => false,
                'success' => false,
                'path'    => null,
                'error'   => 'Image file must be non-empty and under ' . round($maxBytes / 1048576, 1) . ' MB.',
            ];
        }

        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        $typeMap = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_WEBP => 'webp',
        ];

        $mime = '';
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = strtolower((string)$finfo->file($tmpName));
        } elseif (function_exists('mime_content_type')) {
            $mime = strtolower((string)mime_content_type($tmpName));
        }

        if (!isset($mimeMap[$mime])) {
            return ['ok' => false, 'success' => false, 'path' => null, 'error' => 'Only JPG, PNG, and WEBP images are allowed.'];
        }

        $imgInfo = @getimagesize($tmpName);
        if (!is_array($imgInfo) || ($imgInfo[0] ?? 0) <= 0 || ($imgInfo[1] ?? 0) <= 0) {
            return ['ok' => false, 'success' => false, 'path' => null, 'error' => 'Uploaded file is not a valid image.'];
        }
        $imgType = $imgInfo[2] ?? 0;
        if (!isset($typeMap[$imgType]) || $typeMap[$imgType] !== $mimeMap[$mime]) {
            return ['ok' => false, 'success' => false, 'path' => null, 'error' => 'Image contents do not match MIME type.'];
        }

        $allowedSubDirs = ['products', 'logos', 'banners', 'shops'];
        $safeSubDir = in_array($subDir, $allowedSubDirs, true) ? $subDir : 'products';

        $b2bUploadRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'b2b';
        $targetDir     = $b2bUploadRoot . DIRECTORY_SEPARATOR . $safeSubDir;

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            return ['ok' => false, 'success' => false, 'path' => null, 'error' => 'Could not prepare upload directory.'];
        }

        $htaccessPath = $b2bUploadRoot . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccessPath) && is_writable($b2bUploadRoot)) {
            @file_put_contents($htaccessPath, _ksrB2bHtaccessRules() . "\n");
        }

        $ext      = $mimeMap[$mime];
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = $targetDir . DIRECTORY_SEPARATOR . $filename;

        $moved = is_uploaded_file($tmpName)
            ? @move_uploaded_file($tmpName, $destPath)
            : (PHP_SAPI === 'cli' ? @copy($tmpName, $destPath) : false);

        if (!$moved) {
            return ['ok' => false, 'success' => false, 'path' => null, 'error' => 'Failed to save uploaded image.'];
        }
        @chmod($destPath, 0644);

        return [
            'ok'      => true,
            'success' => true,
            'path'    => 'uploads/b2b/' . $safeSubDir . '/' . $filename,
            'mime'    => $mime,
            'width'   => (int)$imgInfo[0],
            'height'  => (int)$imgInfo[1],
            'size'    => (int)$realSize,
            'error'   => null,
        ];
    }
}

if (!function_exists('ksrB2bSaveShopRegistration')) {
    /**
     * Creates or updates a shop owner's B2B registration & KYC profile.
     * Never trusts client-supplied approved/kyc_status/user_id/id values.
     */
    function ksrB2bSaveShopRegistration(
        PDO $pdo,
        int $userId,
        array $input,
        ?array $logoFile = null,
        ?array $bannerFile = null
    ): array
    {
        ksrB2bEnsureSchema($pdo);
        if ($userId <= 0) {
            return ['ok' => false, 'success' => false, 'error' => 'Authenticated user account is required.'];
        }

        $existing = ksrB2bFindOwnerShop($pdo, $userId);

        if ($bannerFile === null && is_array($input['shop_banner_file'] ?? null)) {
            $bannerFile = $input['shop_banner_file'];
        }

        // Explicitly strip privileged / client-untrusted fields
        unset(
            $input['id'],
            $input['user_id'],
            $input['approved'],
            $input['kyc_status'],
            $input['approved_at'],
            $input['rejection_reason'],
            $input['shop_logo'],
            $input['shop_banner'],
            $input['shop_banner_file']
        );

        $businessName = trim((string)($input['business_name'] ?? ''));
        $ownerName    = trim((string)($input['owner_name'] ?? ''));
        $contactName  = trim((string)($input['contact_name'] ?? ''));
        if ($contactName === '' && $ownerName !== '') {
            $contactName = $ownerName;
        }
        if ($ownerName === '' && $contactName !== '') {
            $ownerName = $contactName;
        }

        $phone          = preg_replace('/[^0-9]/', '', (string)($input['phone'] ?? '')) ?? '';
        $whatsappRaw    = preg_replace('/[^0-9]/', '', (string)($input['whatsapp_number'] ?? '')) ?? '';
        $secondaryRaw   = preg_replace('/[^0-9]/', '', (string)($input['secondary_phone'] ?? '')) ?? '';
        $whatsappNumber = $whatsappRaw !== '' ? $whatsappRaw : $phone;
        $secondaryPhone = $secondaryRaw !== '' ? $secondaryRaw : null;

        $email          = trim((string)($input['email'] ?? ''));
        $address        = trim((string)($input['address'] ?? ''));
        $city           = trim((string)($input['city'] ?? ''));
        $state          = trim((string)($input['state'] ?? 'Karnataka')) ?: 'Karnataka';
        $pincode        = trim((string)($input['pincode'] ?? ''));
        $shopCategory   = trim((string)($input['shop_category'] ?? '')) ?: 'General Wholesale';
        $shopType       = trim((string)($input['shop_type'] ?? '')) ?: 'retailer';
        $gstNumber      = strtoupper(trim((string)($input['gst_number'] ?? '')));
        $panNumber      = strtoupper(trim((string)($input['pan_number'] ?? '')));
        $fssaiNumber    = trim((string)($input['fssai_number'] ?? ''));
        $shopDesc       = trim((string)($input['shop_description'] ?? ''));
        $openingHours   = trim((string)($input['opening_hours'] ?? ''));

        $deliveryRadius = isset($input['delivery_radius_km']) && $input['delivery_radius_km'] !== ''
            ? (float)$input['delivery_radius_km']
            : (float)($existing['delivery_radius_km'] ?? 10.0);
        $minOrderAmount = isset($input['min_order_amount']) && $input['min_order_amount'] !== ''
            ? (float)$input['min_order_amount']
            : (float)($existing['min_order_amount'] ?? 0.0);

        $bankHolder     = trim((string)($input['bank_account_holder'] ?? ''));
        $bankAccount    = trim((string)($input['bank_account_number'] ?? ''));
        $bankIfsc       = strtoupper(trim((string)($input['bank_ifsc'] ?? '')));
        $bankName       = trim((string)($input['bank_name'] ?? ''));
        $upiId          = trim((string)($input['upi_id'] ?? ''));

        if ($businessName === '' || mb_strlen($businessName) > 150) {
            return ['ok' => false, 'success' => false, 'error' => 'Please enter a valid business / shop name (max 150 characters).'];
        }
        if ($contactName === '' || mb_strlen($contactName) > 120) {
            return ['ok' => false, 'success' => false, 'error' => 'Please enter the owner / contact person name.'];
        }
        if (strlen($phone) < 10 || strlen($phone) > 15) {
            return ['ok' => false, 'success' => false, 'error' => 'Please enter a valid 10-to-15-digit phone number.'];
        }
        if ($whatsappNumber !== '' && (strlen($whatsappNumber) < 10 || strlen($whatsappNumber) > 15)) {
            return ['ok' => false, 'success' => false, 'error' => 'Please enter a valid WhatsApp mobile number.'];
        }
        if ($secondaryPhone !== null && (strlen($secondaryPhone) < 10 || strlen($secondaryPhone) > 15)) {
            return ['ok' => false, 'success' => false, 'error' => 'Secondary phone number must be 10 to 15 digits.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'success' => false, 'error' => 'Please enter a valid email address.'];
        }
        if ($address === '' || $city === '') {
            return ['ok' => false, 'success' => false, 'error' => 'Business address and city are required.'];
        }
        if (!preg_match('/^\d{5,6}$/', $pincode)) {
            return ['ok' => false, 'success' => false, 'error' => 'Please enter a valid 5 or 6 digit pincode.'];
        }
        if ($gstNumber !== '' && !preg_match('/^[A-Z0-9]{5,20}$/', $gstNumber)) {
            return ['ok' => false, 'success' => false, 'error' => 'GST number must be alphanumeric (5-20 characters).'];
        }
        if ($panNumber !== '' && !preg_match('/^[A-Z0-9]{5,20}$/', $panNumber)) {
            return ['ok' => false, 'success' => false, 'error' => 'PAN number must be alphanumeric (5-20 characters).'];
        }
        if ($fssaiNumber !== '' && !preg_match('/^[A-Za-z0-9-]{5,30}$/', $fssaiNumber)) {
            return ['ok' => false, 'success' => false, 'error' => 'FSSAI number format is invalid.'];
        }
        if ($bankAccount !== '' && !preg_match('/^[A-Za-z0-9 -]{4,40}$/', $bankAccount)) {
            return ['ok' => false, 'success' => false, 'error' => 'Bank account number format is invalid.'];
        }
        if ($bankIfsc !== '' && !preg_match('/^[A-Z0-9]{4,20}$/', $bankIfsc)) {
            return ['ok' => false, 'success' => false, 'error' => 'Bank IFSC code must be alphanumeric (4-20 characters).'];
        }
        if ($upiId !== '' && !preg_match('/^[A-Za-z0-9._-]+@[A-Za-z0-9.-]+$/', $upiId)) {
            return ['ok' => false, 'success' => false, 'error' => 'UPI ID format is invalid (e.g. shop@bank).'];
        }
        if ($deliveryRadius < 0 || $deliveryRadius > 500) {
            return ['ok' => false, 'success' => false, 'error' => 'Delivery radius must be between 0 and 500 km.'];
        }
        if ($minOrderAmount < 0) {
            return ['ok' => false, 'success' => false, 'error' => 'Minimum order amount cannot be negative.'];
        }

        // Notification preference booleans
        $prefsExplicit = ksrB2bParseBool($input['preferences_submitted'] ?? 0, 0) === 1;
        $resolveBoolPref = static function (string $key, int $defaultVal) use ($input, $existing, $prefsExplicit): int {
            if (array_key_exists($key, $input)) {
                return ksrB2bParseBool($input[$key], $defaultVal);
            }
            if ($prefsExplicit) {
                return 0;
            }
            return $existing !== null ? (int)($existing[$key] ?? $defaultVal) : $defaultVal;
        };
        $whatsappOptIn = $resolveBoolPref('whatsapp_opt_in', 1);
        $notifyDaily   = $resolveBoolPref('notify_daily', 1);
        $notifyWeekly  = $resolveBoolPref('notify_weekly', 1);
        $notifyMonthly = $resolveBoolPref('notify_monthly', 1);

        // Optional shop logo & banner uploads
        $shopLogo = $existing['shop_logo'] ?? null;
        if ($logoFile !== null && ($logoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadRes = ksrB2bUploadSafeImage($logoFile, 'logos');
            if (!$uploadRes['ok']) {
                return ['ok' => false, 'success' => false, 'error' => $uploadRes['error'] ?? 'Logo upload failed.'];
            }
            $shopLogo = $uploadRes['path'];
        }

        $shopBanner = $existing['shop_banner'] ?? null;
        if ($bannerFile !== null && ($bannerFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $bannerRes = ksrB2bUploadSafeImage($bannerFile, 'banners');
            if (!$bannerRes['ok']) {
                return ['ok' => false, 'success' => false, 'error' => $bannerRes['error'] ?? 'Banner upload failed.'];
            }
            $shopBanner = $bannerRes['path'];
        }

        $now = _ksrB2bNow();
        $saveAsDraft  = ksrB2bParseBool($input['save_as_draft'] ?? 0, 0) === 1;
        $forceReset   = (ksrB2bParseBool($input['force_reset'] ?? 0, 0) === 1)
            || (ksrB2bParseBool($input['force_reverify'] ?? 0, 0) === 1)
            || trim((string)($input['reverify_note'] ?? '')) !== '';

        if ($existing === null) {
            $shopSlug  = _ksrB2bUniqueShopSlug($pdo, $businessName);
            $kycStatus = $saveAsDraft ? 'draft' : 'submitted';
            $approved  = 0;

            $ins = $pdo->prepare("INSERT INTO `b2b_customers` (
                `user_id`, `business_name`, `shop_slug`, `shop_category`, `shop_type`, `owner_name`,
                `gst_number`, `pan_number`, `fssai_number`, `contact_name`, `phone`, `whatsapp_number`,
                `secondary_phone`, `email`, `address`, `city`, `state`, `pincode`,
                `shop_description`, `opening_hours`, `delivery_radius_km`, `min_order_amount`, `shop_logo`, `shop_banner`,
                `bank_account_holder`, `bank_account_number`, `bank_ifsc`, `bank_name`, `upi_id`,
                `approved`, `kyc_status`, `whatsapp_opt_in`, `notify_daily`, `notify_weekly`, `notify_monthly`,
                `created_at`, `updated_at`
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");

            $ins->execute([
                $userId,
                $businessName,
                $shopSlug,
                substr($shopCategory, 0, 100),
                substr($shopType, 0, 60),
                substr($ownerName, 0, 120),
                $gstNumber !== '' ? $gstNumber : null,
                $panNumber !== '' ? $panNumber : null,
                $fssaiNumber !== '' ? $fssaiNumber : null,
                substr($contactName, 0, 100),
                substr($phone, 0, 15),
                $whatsappNumber !== '' ? substr($whatsappNumber, 0, 20) : null,
                $secondaryPhone !== null ? substr($secondaryPhone, 0, 20) : null,
                $email !== '' ? substr($email, 0, 150) : null,
                $address,
                substr($city, 0, 80),
                substr($state, 0, 80),
                $pincode,
                $shopDesc !== '' ? substr($shopDesc, 0, 2000) : null,
                $openingHours !== '' ? substr($openingHours, 0, 120) : null,
                round($deliveryRadius, 2),
                round($minOrderAmount, 2),
                $shopLogo,
                $shopBanner,
                $bankHolder !== '' ? substr($bankHolder, 0, 120) : null,
                $bankAccount !== '' ? substr($bankAccount, 0, 40) : null,
                $bankIfsc !== '' ? substr($bankIfsc, 0, 20) : null,
                $bankName !== '' ? substr($bankName, 0, 120) : null,
                $upiId !== '' ? substr($upiId, 0, 120) : null,
                $approved,
                $kycStatus,
                $whatsappOptIn,
                $notifyDaily,
                $notifyWeekly,
                $notifyMonthly,
                $now,
                $now,
            ]);

            $newId = (int)$pdo->lastInsertId();
            $shop  = ksrB2bFindShopById($pdo, $newId);

            return [
                'ok'      => true,
                'success' => true,
                'id'      => $newId,
                'is_new'  => true,
                'shop'    => $shop,
                'message' => $kycStatus === 'draft'
                    ? 'Shop draft saved. Submit whenever ready for verification.'
                    : 'Shop registration submitted for admin verification.',
            ];
        }

        // Update existing registration cleanly
        $shopId = (int)$existing['id'];
        $shopSlug = !empty($existing['shop_slug'])
            ? (string)$existing['shop_slug']
            : _ksrB2bUniqueShopSlug($pdo, $businessName, $shopId);

        // Require BOTH approved === 1 AND kyc_status === 'approved' so revoked shops are never re-approved
        $wasApproved = (((int)($existing['approved'] ?? 0) === 1) && (($existing['kyc_status'] ?? '') === 'approved'));
        if ($wasApproved && !$forceReset) {
            $approved        = 1;
            $kycStatus       = 'approved';
            $rejectionReason = null;
            $approvedAt      = $existing['approved_at'] ?? $now;
        } else {
            $approved        = 0;
            $kycStatus       = ($saveAsDraft && !$forceReset) ? 'draft' : 'submitted';
            $rejectionReason = null;
            $approvedAt      = null;
        }

        $upd = $pdo->prepare("UPDATE `b2b_customers` SET
            `business_name` = ?, `shop_slug` = ?, `shop_category` = ?, `shop_type` = ?, `owner_name` = ?,
            `gst_number` = ?, `pan_number` = ?, `fssai_number` = ?, `contact_name` = ?, `phone` = ?,
            `whatsapp_number` = ?, `secondary_phone` = ?, `email` = ?, `address` = ?, `city` = ?,
            `state` = ?, `pincode` = ?, `shop_description` = ?, `opening_hours` = ?,
            `delivery_radius_km` = ?, `min_order_amount` = ?, `shop_logo` = ?, `shop_banner` = ?,
            `bank_account_holder` = ?, `bank_account_number` = ?, `bank_ifsc` = ?, `bank_name` = ?, `upi_id` = ?,
            `approved` = ?, `kyc_status` = ?, `rejection_reason` = ?, `approved_at` = ?,
            `whatsapp_opt_in` = ?, `notify_daily` = ?, `notify_weekly` = ?, `notify_monthly` = ?,
            `updated_at` = ?
            WHERE `id` = ? AND `user_id` = ?");

        $upd->execute([
            $businessName,
            $shopSlug,
            substr($shopCategory, 0, 100),
            substr($shopType, 0, 60),
            substr($ownerName, 0, 120),
            $gstNumber !== '' ? $gstNumber : null,
            $panNumber !== '' ? $panNumber : null,
            $fssaiNumber !== '' ? $fssaiNumber : null,
            substr($contactName, 0, 100),
            substr($phone, 0, 15),
            $whatsappNumber !== '' ? substr($whatsappNumber, 0, 20) : null,
            $secondaryPhone !== null ? substr($secondaryPhone, 0, 20) : null,
            $email !== '' ? substr($email, 0, 150) : null,
            $address,
            substr($city, 0, 80),
            substr($state, 0, 80),
            $pincode,
            $shopDesc !== '' ? substr($shopDesc, 0, 2000) : null,
            $openingHours !== '' ? substr($openingHours, 0, 120) : null,
            round($deliveryRadius, 2),
            round($minOrderAmount, 2),
            $shopLogo,
            $shopBanner,
            $bankHolder !== '' ? substr($bankHolder, 0, 120) : null,
            $bankAccount !== '' ? substr($bankAccount, 0, 40) : null,
            $bankIfsc !== '' ? substr($bankIfsc, 0, 20) : null,
            $bankName !== '' ? substr($bankName, 0, 120) : null,
            $upiId !== '' ? substr($upiId, 0, 120) : null,
            $approved,
            $kycStatus,
            $rejectionReason,
            $approvedAt,
            $whatsappOptIn,
            $notifyDaily,
            $notifyWeekly,
            $notifyMonthly,
            $now,
            $shopId,
            $userId,
        ]);

        $shop = ksrB2bFindShopById($pdo, $shopId);
        return [
            'ok'      => true,
            'success' => true,
            'id'      => $shopId,
            'is_new'  => false,
            'shop'    => $shop,
            'message' => $approved === 1
                ? 'Shop profile and notification preferences updated.'
                : 'Shop registration updated and queued for admin verification.',
        ];
    }
}

if (!function_exists('ksrB2bSaveShopProduct')) {
    /**
     * Creates or updates a product owned strictly by $ownedShopId.
     * Never trusts client-supplied b2b_customer_id or approval_status.
     */
    function ksrB2bSaveShopProduct(
        PDO $pdo,
        int $ownedShopId,
        array $input,
        ?array $imageFile = null,
        ?int $productId = null
    ): array {
        ksrB2bEnsureSchema($pdo);
        if ($ownedShopId <= 0 || !ksrB2bFindShopById($pdo, $ownedShopId)) {
            return ['ok' => false, 'success' => false, 'error' => 'Shop account not found.'];
        }

        // Strip untrusted fields
        unset(
            $input['b2b_customer_id'],
            $input['approval_status'],
            $input['rejection_reason'],
            $input['sales_count'],
            $input['views_count']
        );

        $existing = null;
        if ($productId !== null && $productId > 0) {
            $st = $pdo->prepare("SELECT * FROM `b2b_shop_products` WHERE `id` = ? AND `b2b_customer_id` = ? LIMIT 1");
            $st->execute([$productId, $ownedShopId]);
            $existing = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($existing === null) {
                return ['ok' => false, 'success' => false, 'error' => 'Product not found or does not belong to your shop.'];
            }
        }

        $productName = trim((string)($input['product_name'] ?? ''));
        if ($productName === '' || mb_strlen($productName) > 200) {
            return ['ok' => false, 'success' => false, 'error' => 'Product name is required (max 200 characters).'];
        }

        $sellingRaw = $input['selling_price'] ?? null;
        if ($sellingRaw === null || $sellingRaw === '' || !is_numeric($sellingRaw) || (float)$sellingRaw <= 0) {
            return ['ok' => false, 'success' => false, 'error' => 'Selling price must be greater than zero.'];
        }
        $sellingPrice = round((float)$sellingRaw, 2);

        $mrpRaw = $input['mrp'] ?? ($existing['mrp'] ?? 0);
        if ($mrpRaw !== '' && $mrpRaw !== null && (!is_numeric($mrpRaw) || (float)$mrpRaw < 0)) {
            return ['ok' => false, 'success' => false, 'error' => 'MRP cannot be negative.'];
        }
        $mrp = round((float)($mrpRaw === '' || $mrpRaw === null ? 0 : $mrpRaw), 2);

        $stockRaw = $input['stock'] ?? ($existing['stock'] ?? 0);
        if ($stockRaw !== '' && $stockRaw !== null && (!is_numeric($stockRaw) || (int)$stockRaw < 0)) {
            return ['ok' => false, 'success' => false, 'error' => 'Stock cannot be negative.'];
        }
        $stock = (int)($stockRaw === '' || $stockRaw === null ? 0 : $stockRaw);

        $lowStockRaw = $input['low_stock_threshold'] ?? ($existing['low_stock_threshold'] ?? 5);
        if ($lowStockRaw !== '' && $lowStockRaw !== null && (!is_numeric($lowStockRaw) || (int)$lowStockRaw < 0)) {
            return ['ok' => false, 'success' => false, 'error' => 'Low stock threshold cannot be negative.'];
        }
        $lowStockThreshold = (int)($lowStockRaw === '' || $lowStockRaw === null ? 5 : $lowStockRaw);

        $wholesaleMinRaw = $input['wholesale_min_qty'] ?? ($existing['wholesale_min_qty'] ?? 1);
        if ($wholesaleMinRaw !== '' && $wholesaleMinRaw !== null && (!is_numeric($wholesaleMinRaw) || (int)$wholesaleMinRaw < 0)) {
            return ['ok' => false, 'success' => false, 'error' => 'Wholesale minimum quantity cannot be negative.'];
        }
        $wholesaleMinQty = max(1, (int)($wholesaleMinRaw === '' || $wholesaleMinRaw === null ? 1 : $wholesaleMinRaw));

        $wholesalePriceRaw = $input['wholesale_price'] ?? ($existing['wholesale_price'] ?? 0);
        if ($wholesalePriceRaw !== '' && $wholesalePriceRaw !== null && (!is_numeric($wholesalePriceRaw) || (float)$wholesalePriceRaw < 0)) {
            return ['ok' => false, 'success' => false, 'error' => 'Wholesale price cannot be negative.'];
        }
        $wholesalePrice = round((float)($wholesalePriceRaw === '' || $wholesalePriceRaw === null ? 0 : $wholesalePriceRaw), 2);

        $sku         = trim((string)($input['sku'] ?? ($existing['sku'] ?? '')));
        $barcode     = trim((string)($input['barcode'] ?? ($existing['barcode'] ?? '')));
        $brand       = trim((string)($input['brand'] ?? ($existing['brand'] ?? '')));
        $category    = trim((string)($input['category'] ?? ($existing['category'] ?? '')));
        $description = trim((string)($input['description'] ?? ($existing['description'] ?? '')));
        $unit        = trim((string)($input['unit'] ?? ($existing['unit'] ?? 'unit'))) ?: 'unit';

        $catProdIdRaw = $input['catalogue_product_id'] ?? ($existing['catalogue_product_id'] ?? null);
        $catProdId = ($catProdIdRaw !== null && $catProdIdRaw !== '' && (int)$catProdIdRaw > 0) ? (int)$catProdIdRaw : null;

        if ($sku !== '') {
            if (mb_strlen($sku) > 80) {
                return ['ok' => false, 'success' => false, 'error' => 'SKU must be 80 characters or fewer.'];
            }
            if ($existing !== null) {
                $skuChk = $pdo->prepare("SELECT `id` FROM `b2b_shop_products` WHERE `b2b_customer_id` = ? AND `sku` = ? AND `id` != ? LIMIT 1");
                $skuChk->execute([$ownedShopId, $sku, (int)$existing['id']]);
            } else {
                $skuChk = $pdo->prepare("SELECT `id` FROM `b2b_shop_products` WHERE `b2b_customer_id` = ? AND `sku` = ? LIMIT 1");
                $skuChk->execute([$ownedShopId, $sku]);
            }
            if ($skuChk->fetchColumn()) {
                return ['ok' => false, 'success' => false, 'error' => "SKU '{$sku}' already exists in your shop."];
            }
        }

        // Compute listing_tag, is_unique, and is_best_seller consistently using strict bool parsing
        $allowedTags = ['standard', 'unique', 'best_selling', 'new_arrival'];
        $hasTagIn    = array_key_exists('listing_tag', $input) && trim((string)$input['listing_tag']) !== '';
        $hasUniqueIn = array_key_exists('is_unique', $input) && trim((string)$input['is_unique']) !== '';
        $hasBestIn   = array_key_exists('is_best_seller', $input) && trim((string)$input['is_best_seller']) !== '';

        if (!$hasTagIn && !$hasUniqueIn && !$hasBestIn) {
            if ($existing !== null) {
                $listingTag   = (string)($existing['listing_tag'] ?? 'standard');
                $isUnique     = (int)($existing['is_unique'] ?? 0);
                $isBestSeller = (int)($existing['is_best_seller'] ?? 0);
            } else {
                $listingTag   = 'standard';
                $isUnique     = 0;
                $isBestSeller = 0;
            }
        } elseif ($hasTagIn) {
            $listingTag = strtolower(trim((string)$input['listing_tag']));
            if (!in_array($listingTag, $allowedTags, true)) {
                $listingTag = 'standard';
            }
            $isUnique     = $hasUniqueIn ? ksrB2bParseBool($input['is_unique'], 0) : 0;
            $isBestSeller = $hasBestIn ? ksrB2bParseBool($input['is_best_seller'], 0) : 0;

            if ($listingTag === 'unique') {
                $isUnique = 1;
            } elseif ($listingTag === 'best_selling') {
                $isBestSeller = 1;
            } elseif ($listingTag === 'standard') {
                if ($isUnique === 1) {
                    $listingTag = 'unique';
                } elseif ($isBestSeller === 1) {
                    $listingTag = 'best_selling';
                }
            }
        } else {
            $baseUnique   = $existing !== null ? (int)($existing['is_unique'] ?? 0) : 0;
            $baseBest     = $existing !== null ? (int)($existing['is_best_seller'] ?? 0) : 0;
            $isUnique     = $hasUniqueIn ? ksrB2bParseBool($input['is_unique'], $baseUnique) : $baseUnique;
            $isBestSeller = $hasBestIn ? ksrB2bParseBool($input['is_best_seller'], $baseBest) : $baseBest;

            $listingTag = $existing !== null ? (string)($existing['listing_tag'] ?? 'standard') : 'standard';
            if ($isUnique === 1 && $listingTag === 'standard') {
                $listingTag = 'unique';
            } elseif ($isBestSeller === 1 && $listingTag === 'standard') {
                $listingTag = 'best_selling';
            } elseif ($isUnique === 0 && $listingTag === 'unique') {
                $listingTag = $isBestSeller === 1 ? 'best_selling' : 'standard';
            } elseif ($isBestSeller === 0 && $listingTag === 'best_selling') {
                $listingTag = $isUnique === 1 ? 'unique' : 'standard';
            }
        }

        $allowedStatus = ['active', 'inactive', 'out_of_stock'];
        $status = strtolower(trim((string)($input['status'] ?? ($existing['status'] ?? 'active'))));
        if (!in_array($status, $allowedStatus, true)) {
            $status = 'active';
        }

        // Optional product image upload
        $imagePath = $existing['image_path'] ?? null;
        if ($imageFile !== null && ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadRes = ksrB2bUploadSafeImage($imageFile, 'products');
            if (!$uploadRes['ok']) {
                return ['ok' => false, 'success' => false, 'error' => $uploadRes['error'] ?? 'Product image upload failed.'];
            }
            $imagePath = $uploadRes['path'];
        }

        $now = _ksrB2bNow();

        if ($existing === null) {
            $slug = _ksrB2bSlugify($productName, 'product') . '-' . bin2hex(random_bytes(3));
            $ins = $pdo->prepare("INSERT INTO `b2b_shop_products` (
                `b2b_customer_id`, `catalogue_product_id`, `product_name`, `slug`, `sku`, `barcode`,
                `brand`, `category`, `description`, `unit`, `selling_price`, `mrp`,
                `wholesale_min_qty`, `wholesale_price`, `stock`, `low_stock_threshold`, `image_path`,
                `listing_tag`, `is_unique`, `is_best_seller`, `sales_count`, `views_count`,
                `approval_status`, `rejection_reason`, `status`, `created_at`, `updated_at`
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,0,'pending',NULL,?,?,?)");

            $ins->execute([
                $ownedShopId,
                $catProdId,
                $productName,
                $slug,
                $sku !== '' ? $sku : null,
                $barcode !== '' ? substr($barcode, 0, 80) : null,
                $brand !== '' ? substr($brand, 0, 120) : null,
                $category !== '' ? substr($category, 0, 100) : null,
                $description !== '' ? substr($description, 0, 4000) : null,
                substr($unit, 0, 40),
                $sellingPrice,
                $mrp,
                $wholesaleMinQty,
                $wholesalePrice,
                $stock,
                $lowStockThreshold,
                $imagePath,
                $listingTag,
                $isUnique,
                $isBestSeller,
                $status,
                $now,
                $now,
            ]);

            $savedId = (int)$pdo->lastInsertId();
            $st = $pdo->prepare("SELECT * FROM `b2b_shop_products` WHERE `id` = ? AND `b2b_customer_id` = ? LIMIT 1");
            $st->execute([$savedId, $ownedShopId]);

            return [
                'ok'      => true,
                'success' => true,
                'id'      => $savedId,
                'is_new'  => true,
                'product' => $st->fetch(PDO::FETCH_ASSOC) ?: null,
                'message' => 'Product added and submitted for admin moderation.',
            ];
        }

        // Update existing listing owned by $ownedShopId
        $savedId = (int)$existing['id'];
        $currApproval = (string)($existing['approval_status'] ?? 'pending');
        $newApproval  = ($currApproval === 'approved') ? 'approved' : 'pending';
        $newRejectReason = ($newApproval === 'pending') ? null : ($existing['rejection_reason'] ?? null);
        $slug = !empty($existing['slug'])
            ? (string)$existing['slug']
            : (_ksrB2bSlugify($productName, 'product') . '-' . bin2hex(random_bytes(3)));

        $upd = $pdo->prepare("UPDATE `b2b_shop_products` SET
            `catalogue_product_id` = ?, `product_name` = ?, `slug` = ?, `sku` = ?, `barcode` = ?,
            `brand` = ?, `category` = ?, `description` = ?, `unit` = ?, `selling_price` = ?, `mrp` = ?,
            `wholesale_min_qty` = ?, `wholesale_price` = ?, `stock` = ?, `low_stock_threshold` = ?,
            `image_path` = ?, `listing_tag` = ?, `is_unique` = ?, `is_best_seller` = ?,
            `approval_status` = ?, `rejection_reason` = ?, `status` = ?, `updated_at` = ?
            WHERE `id` = ? AND `b2b_customer_id` = ?");

        $upd->execute([
            $catProdId,
            $productName,
            $slug,
            $sku !== '' ? $sku : null,
            $barcode !== '' ? substr($barcode, 0, 80) : null,
            $brand !== '' ? substr($brand, 0, 120) : null,
            $category !== '' ? substr($category, 0, 100) : null,
            $description !== '' ? substr($description, 0, 4000) : null,
            substr($unit, 0, 40),
            $sellingPrice,
            $mrp,
            $wholesaleMinQty,
            $wholesalePrice,
            $stock,
            $lowStockThreshold,
            $imagePath,
            $listingTag,
            $isUnique,
            $isBestSeller,
            $newApproval,
            $newRejectReason,
            $status,
            $now,
            $savedId,
            $ownedShopId,
        ]);

        $st = $pdo->prepare("SELECT * FROM `b2b_shop_products` WHERE `id` = ? AND `b2b_customer_id` = ? LIMIT 1");
        $st->execute([$savedId, $ownedShopId]);

        return [
            'ok'      => true,
            'success' => true,
            'id'      => $savedId,
            'is_new'  => false,
            'product' => $st->fetch(PDO::FETCH_ASSOC) ?: null,
            'message' => 'Product updated successfully.',
        ];
    }
}

if (!function_exists('ksrB2bDeleteShopProduct')) {
    function ksrB2bDeleteShopProduct(PDO $pdo, int $ownedShopId, int $productId): bool
    {
        ksrB2bEnsureSchema($pdo);
        if ($ownedShopId <= 0 || $productId <= 0) {
            return false;
        }
        $st = $pdo->prepare("DELETE FROM `b2b_shop_products` WHERE `id` = ? AND `b2b_customer_id` = ?");
        $st->execute([$productId, $ownedShopId]);
        return $st->rowCount() > 0;
    }
}

if (!function_exists('ksrB2bGenerateCsvTemplate')) {
    function ksrB2bGenerateCsvTemplate(): string
    {
        $rows = [
            [
                'sku',
                'product_name',
                'brand',
                'category',
                'barcode',
                'unit',
                'selling_price',
                'mrp',
                'wholesale_min_qty',
                'wholesale_price',
                'stock',
                'low_stock_threshold',
                'listing_tag',
                'description',
            ],
            [
                'KSR-SHOP-001',
                'Organic Cold Pressed Groundnut Oil 1L',
                'Gadag Farms',
                'Cooking Oil',
                '8901234567890',
                '1L Bottle',
                '210.00',
                '245.00',
                '12',
                '195.00',
                '60',
                '10',
                'unique',
                'Wood-pressed local farm groundnut oil.',
            ],
            [
                'KSR-SHOP-002',
                'Sona Masoori Aged Rice 25kg Bag',
                'Royal Harvest',
                'Grains & Cereals',
                '8901234567891',
                '25kg Bag',
                '1350.00',
                '1520.00',
                '5',
                '1290.00',
                '35',
                '5',
                'best_selling',
                'Aged steam sona masoori rice for retail and catering.',
            ],
        ];

        $fh = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($fh, $row);
        }
        rewind($fh);
        $csv = (string)stream_get_contents($fh);
        fclose($fh);
        return $csv;
    }
}

if (!function_exists('ksrB2bImportProductsCsv')) {
    /**
     * Imports or upserts shop products from a CSV file (Excel CSV compatible)
     * with strict tenant ownership, row-level errors, and b2b_import_jobs logging.
     */
    function ksrB2bImportProductsCsv(PDO $pdo, int $ownedShopId, string $csvPath, string $origName = 'import.csv'): array
    {
        ksrB2bEnsureSchema($pdo);
        if ($ownedShopId <= 0 || !ksrB2bFindShopById($pdo, $ownedShopId)) {
            return ['ok' => false, 'success' => false, 'error' => 'Shop account not found.'];
        }
        if ($csvPath === '' || !is_file($csvPath) || !is_readable($csvPath)) {
            return ['ok' => false, 'success' => false, 'error' => 'CSV file could not be read.'];
        }
        $fileSize = @filesize($csvPath);
        if ($fileSize === false || $fileSize <= 0 || $fileSize > 5242880) {
            return ['ok' => false, 'success' => false, 'error' => 'CSV file must be non-empty and under 5 MB.'];
        }

        $handle = @fopen($csvPath, 'rb');
        if ($handle === false) {
            return ['ok' => false, 'success' => false, 'error' => 'Unable to open CSV file.'];
        }

        $rawHeader = fgetcsv($handle);
        if (!is_array($rawHeader) || empty($rawHeader)) {
            fclose($handle);
            return ['ok' => false, 'success' => false, 'error' => 'CSV header row is missing or empty.'];
        }

        // Strip UTF-8 BOM if exported from Excel
        $rawHeader[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$rawHeader[0]) ?? (string)$rawHeader[0];

        $aliasMap = [
            'sku'                 => 'sku',
            'item_code'           => 'sku',
            'product_code'        => 'sku',
            'product_name'        => 'product_name',
            'name'                => 'product_name',
            'item_name'           => 'product_name',
            'title'               => 'product_name',
            'brand'               => 'brand',
            'manufacturer'        => 'brand',
            'category'            => 'category',
            'category_name'       => 'category',
            'barcode'             => 'barcode',
            'ean'                 => 'barcode',
            'upc'                 => 'barcode',
            'unit'                => 'unit',
            'uom'                 => 'unit',
            'pack_size'           => 'unit',
            'selling_price'       => 'selling_price',
            'price'               => 'selling_price',
            'b2b_price'           => 'selling_price',
            'rate'                => 'selling_price',
            'mrp'                 => 'mrp',
            'retail_price'        => 'mrp',
            'wholesale_min_qty'   => 'wholesale_min_qty',
            'min_qty'             => 'wholesale_min_qty',
            'moq'                 => 'wholesale_min_qty',
            'wholesale_price'     => 'wholesale_price',
            'bulk_price'          => 'wholesale_price',
            'stock'               => 'stock',
            'qty'                 => 'stock',
            'quantity'            => 'stock',
            'available_stock'     => 'stock',
            'low_stock_threshold' => 'low_stock_threshold',
            'low_stock'           => 'low_stock_threshold',
            'reorder_level'       => 'low_stock_threshold',
            'listing_tag'         => 'listing_tag',
            'tag'                 => 'listing_tag',
            'badge'               => 'listing_tag',
            'is_unique'           => 'is_unique',
            'unique'              => 'is_unique',
            'is_best_seller'      => 'is_best_seller',
            'best_seller'         => 'is_best_seller',
            'description'         => 'description',
            'details'             => 'description',
            'notes'               => 'description',
            'status'              => 'status',
        ];

        $colIndex = [];
        foreach ($rawHeader as $idx => $h) {
            $norm = strtolower(trim((string)$h));
            $norm = preg_replace('/[\s-]+/', '_', $norm) ?? $norm;
            if (isset($aliasMap[$norm]) && !isset($colIndex[$aliasMap[$norm]])) {
                $colIndex[$aliasMap[$norm]] = $idx;
            }
        }

        if (!isset($colIndex['product_name']) || !isset($colIndex['selling_price'])) {
            fclose($handle);
            return [
                'ok'      => false,
                'success' => false,
                'error'   => 'CSV must include at least product_name and selling_price columns.',
            ];
        }

        $totalRows    = 0;
        $importedRows = 0;
        $updatedRows  = 0;
        $failedRows   = 0;
        $errors       = [];
        $lineNum      = 1;
        $maxRows      = 5000;

        $findSkuStmt = $pdo->prepare(
            "SELECT `id` FROM `b2b_shop_products` WHERE `b2b_customer_id` = ? AND `sku` = ? LIMIT 1"
        );

        while (($row = fgetcsv($handle)) !== false) {
            $lineNum++;
            if (!is_array($row)) {
                continue;
            }
            $hasContent = false;
            foreach ($row as $cell) {
                if (trim((string)$cell) !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if (!$hasContent) {
                continue;
            }

            $totalRows++;
            if ($totalRows > $maxRows) {
                $failedRows++;
                $errors[] = "Row {$lineNum}: Exceeded maximum batch limit of {$maxRows} rows.";
                break;
            }

            $mapped = [];
            foreach ($colIndex as $field => $idx) {
                $cellVal = isset($row[$idx]) ? trim((string)$row[$idx]) : '';
                if ($field === 'product_name' || $field === 'selling_price' || $cellVal !== '') {
                    $mapped[$field] = $cellVal;
                }
            }

            $sku = (string)($mapped['sku'] ?? '');
            $existingId = null;
            if ($sku !== '') {
                $findSkuStmt->execute([$ownedShopId, $sku]);
                $foundId = $findSkuStmt->fetchColumn();
                if ($foundId !== false) {
                    $existingId = (int)$foundId;
                }
            }

            $res = ksrB2bSaveShopProduct($pdo, $ownedShopId, $mapped, null, $existingId);
            if ($res['ok']) {
                if ($existingId !== null) {
                    $updatedRows++;
                } else {
                    $importedRows++;
                }
            } else {
                $failedRows++;
                $errors[] = "Row {$lineNum}: " . ($res['error'] ?? 'Validation failed.');
            }
        }
        fclose($handle);

        $safeFilename = basename(str_replace('\\', '/', $origName));
        if ($safeFilename === '' || $safeFilename === '.' || $safeFilename === '..') {
            $safeFilename = 'import.csv';
        }
        $safeFilename = substr($safeFilename, 0, 255);
        $errorSummary = empty($errors) ? null : implode("\n", array_slice($errors, 0, 50));

        $jobStmt = $pdo->prepare("INSERT INTO `b2b_import_jobs`
            (`b2b_customer_id`, `filename`, `total_rows`, `imported_rows`, `updated_rows`, `failed_rows`, `error_summary`, `created_at`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $jobStmt->execute([
            $ownedShopId,
            $safeFilename,
            $totalRows,
            $importedRows,
            $updatedRows,
            $failedRows,
            $errorSummary,
            _ksrB2bNow(),
        ]);
        $jobId = (int)$pdo->lastInsertId();

        return [
            'ok'            => true,
            'success'       => true,
            'job_id'        => $jobId,
            'filename'      => $safeFilename,
            'total_rows'    => $totalRows,
            'imported_rows' => $importedRows,
            'updated_rows'  => $updatedRows,
            'failed_rows'   => $failedRows,
            'errors'        => $errors,
            'error_summary' => (string)($errorSummary ?? ''),
        ];
    }
}

if (!function_exists('ksrB2bListImportJobs')) {
    function ksrB2bListImportJobs(PDO $pdo, int $ownedShopId, int $limit = 10): array
    {
        ksrB2bEnsureSchema($pdo);
        if ($ownedShopId <= 0) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $st = $pdo->prepare("SELECT * FROM `b2b_import_jobs` WHERE `b2b_customer_id` = ? ORDER BY `id` DESC LIMIT ?");
        _ksrB2bExecute($st, [$ownedShopId, $limit]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('ksrB2bListApprovedShops')) {
    /**
     * Lists approved shops for public storefront discovery (paginated for 10k+ scale).
     * Strips raw bank_account_number, bank_ifsc, pan_number, upi_id, and KYC secrets.
     */
    function ksrB2bListApprovedShops(PDO $pdo, array $filters = [], int $page = 1, int $perPage = 24): array
    {
        ksrB2bEnsureSchema($pdo);
        $where  = ["`approved` = 1"];
        $params = [];

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . _ksrB2bLikeEscape($q) . '%';
            $where[] = "(`business_name` LIKE ? ESCAPE '!' OR `city` LIKE ? ESCAPE '!' OR `shop_category` LIKE ? ESCAPE '!' OR `shop_description` LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like, $like);
        }

        $city = trim((string)($filters['city'] ?? ''));
        if ($city !== '') {
            $where[] = "LOWER(`city`) = LOWER(?)";
            $params[] = $city;
        }

        $category = trim((string)($filters['category'] ?? ($filters['shop_category'] ?? '')));
        if ($category !== '' && strtolower($category) !== 'all') {
            $where[] = "LOWER(`shop_category`) = LOWER(?)";
            $params[] = $category;
        }

        $pincode = trim((string)($filters['pincode'] ?? ''));
        if ($pincode !== '') {
            $where[] = "`pincode` = ?";
            $params[] = $pincode;
        }

        $shopType = trim((string)($filters['shop_type'] ?? ''));
        if ($shopType !== '' && strtolower($shopType) !== 'all') {
            $where[] = "LOWER(`shop_type`) = LOWER(?)";
            $params[] = $shopType;
        }

        $whereSql = implode(' AND ', $where);
        $cols = "`id`, `user_id`, `business_name`, `shop_slug`, `shop_category`, `shop_type`, `owner_name`,
                 `gst_number`, `fssai_number`, `contact_name`, `phone`, `whatsapp_number`, `secondary_phone`,
                 `address`, `city`, `state`, `pincode`, `shop_description`, `opening_hours`,
                 `delivery_radius_km`, `min_order_amount`, `shop_logo`, `shop_banner`,
                 `approved`, `kyc_status`, `approved_at`, `created_at`, `updated_at`";

        $result = _ksrB2bPaginate(
            $pdo,
            "SELECT COUNT(*) FROM `b2b_customers` WHERE {$whereSql}",
            "SELECT {$cols} FROM `b2b_customers` WHERE {$whereSql} ORDER BY `id` DESC",
            $params,
            $page,
            $perPage,
            '_ksrB2bSanitizePublicShop'
        );

        // Attach approved active product counts for just this page (O(perPage), 10k-safe)
        if (!empty($result['items'])) {
            $ids = array_map(static fn($r) => (int)$r['id'], $result['items']);
            $ph  = implode(',', array_fill(0, count($ids), '?'));
            $cntSt = $pdo->prepare(
                "SELECT `b2b_customer_id`, COUNT(*) AS `cnt`
                 FROM `b2b_shop_products`
                 WHERE `b2b_customer_id` IN ({$ph})
                   AND `approval_status` = 'approved'
                   AND `status` = 'active'
                 GROUP BY `b2b_customer_id`"
            );
            _ksrB2bExecute($cntSt, $ids);
            $counts = [];
            foreach ($cntSt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $counts[(int)$row['b2b_customer_id']] = (int)$row['cnt'];
            }
            foreach ($result['items'] as &$item) {
                $item['products_count'] = $counts[(int)$item['id']] ?? 0;
            }
            unset($item);
        }

        return $result;
    }
}

if (!function_exists('ksrB2bListPublicShopProducts')) {
    /**
     * Lists approved & active shop products from approved shops only (paginated).
     * Filters: shop_id, category, q, tag (all|unique|best_selling|new_arrival), sort.
     */
    function ksrB2bListPublicShopProducts(PDO $pdo, array $filters = [], int $page = 1, int $perPage = 24): array
    {
        ksrB2bEnsureSchema($pdo);
        $where  = ["p.`approval_status` = 'approved'", "p.`status` = 'active'", "s.`approved` = 1"];
        $params = [];

        $shopId = (int)($filters['shop_id'] ?? 0);
        if ($shopId > 0) {
            $where[] = "p.`b2b_customer_id` = ?";
            $params[] = $shopId;
        }

        $category = trim((string)($filters['category'] ?? ''));
        if ($category !== '' && strtolower($category) !== 'all') {
            $where[] = "LOWER(p.`category`) = LOWER(?)";
            $params[] = $category;
        }

        $tag = strtolower(trim((string)($filters['tag'] ?? 'all')));
        if ($tag === 'unique') {
            $where[] = "p.`is_unique` = 1";
        } elseif ($tag === 'best_selling') {
            $where[] = "p.`is_best_seller` = 1";
        } elseif ($tag === 'new_arrival') {
            $where[] = "p.`listing_tag` = 'new_arrival'";
        }

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . _ksrB2bLikeEscape($q) . '%';
            $where[] = "(p.`product_name` LIKE ? ESCAPE '!' OR p.`brand` LIKE ? ESCAPE '!' OR p.`category` LIKE ? ESCAPE '!' OR p.`sku` LIKE ? ESCAPE '!' OR p.`barcode` LIKE ? ESCAPE '!' OR s.`business_name` LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like, $like, $like, $like);
        }

        $sort = strtolower(trim((string)($filters['sort'] ?? 'newest')));
        $orderBy = match ($sort) {
            'price_asc'    => 'p.`selling_price` ASC, p.`id` DESC',
            'price_desc'   => 'p.`selling_price` DESC, p.`id` DESC',
            'best_selling' => 'p.`is_best_seller` DESC, p.`sales_count` DESC, p.`id` DESC',
            'popular'      => 'p.`sales_count` DESC, p.`views_count` DESC, p.`id` DESC',
            default        => 'p.`id` DESC',
        };

        $whereSql = implode(' AND ', $where);
        $fromSql  = "FROM `b2b_shop_products` p INNER JOIN `b2b_customers` s ON s.`id` = p.`b2b_customer_id` WHERE {$whereSql}";
        $select   = "SELECT p.*,
                            s.`business_name` AS `shop_name`,
                            s.`shop_slug`,
                            s.`city` AS `shop_city`,
                            s.`pincode` AS `shop_pincode`,
                            s.`shop_category`,
                            s.`shop_logo`,
                            s.`min_order_amount` AS `shop_min_order_amount`,
                            s.`delivery_radius_km` AS `shop_delivery_radius_km`";

        return _ksrB2bPaginate(
            $pdo,
            "SELECT COUNT(*) {$fromSql}",
            "{$select} {$fromSql} ORDER BY {$orderBy}",
            $params,
            $page,
            $perPage
        );
    }
}

if (!function_exists('ksrB2bListOwnerProducts')) {
    /**
     * Lists products belonging strictly to $ownedShopId (paginated).
     */
    function ksrB2bListOwnerProducts(PDO $pdo, int $ownedShopId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        ksrB2bEnsureSchema($pdo);
        if ($ownedShopId <= 0) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => max(1, $perPage), 'total_pages' => 1];
        }

        $where  = ["`b2b_customer_id` = ?"];
        $params = [$ownedShopId];

        $approvalStatus = strtolower(trim((string)($filters['approval_status'] ?? '')));
        if ($approvalStatus !== '' && $approvalStatus !== 'all') {
            $where[] = "`approval_status` = ?";
            $params[] = $approvalStatus;
        }

        $status = strtolower(trim((string)($filters['status'] ?? '')));
        if ($status !== '' && $status !== 'all') {
            $where[] = "`status` = ?";
            $params[] = $status;
        }

        $tag = strtolower(trim((string)($filters['tag'] ?? '')));
        if ($tag === 'unique') {
            $where[] = "`is_unique` = 1";
        } elseif ($tag === 'best_selling') {
            $where[] = "`is_best_seller` = 1";
        } elseif ($tag !== '' && $tag !== 'all') {
            $where[] = "`listing_tag` = ?";
            $params[] = $tag;
        }

        if (!empty($filters['low_stock'])) {
            $where[] = "`stock` <= `low_stock_threshold`";
        }

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . _ksrB2bLikeEscape($q) . '%';
            $where[] = "(`product_name` LIKE ? ESCAPE '!' OR `sku` LIKE ? ESCAPE '!' OR `barcode` LIKE ? ESCAPE '!' OR `brand` LIKE ? ESCAPE '!' OR `category` LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);
        return _ksrB2bPaginate(
            $pdo,
            "SELECT COUNT(*) FROM `b2b_shop_products` WHERE {$whereSql}",
            "SELECT * FROM `b2b_shop_products` WHERE {$whereSql} ORDER BY `id` DESC",
            $params,
            $page,
            $perPage
        );
    }
}

if (!function_exists('ksrB2bAdminListShops')) {
    /**
     * Admin shop queue & directory listing (paginated for 10,000+ shops).
     */
    function ksrB2bAdminListShops(PDO $pdo, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        ksrB2bEnsureSchema($pdo);
        $where  = ["1 = 1"];
        $params = [];

        $kycStatus = strtolower(trim((string)($filters['kyc_status'] ?? '')));
        if ($kycStatus !== '' && $kycStatus !== 'all') {
            $where[] = "`kyc_status` = ?";
            $params[] = $kycStatus;
        }

        if (isset($filters['approved']) && $filters['approved'] !== '' && $filters['approved'] !== null) {
            $where[] = "`approved` = ?";
            $params[] = (int)$filters['approved'] === 1 ? 1 : 0;
        }

        $category = trim((string)($filters['category'] ?? ($filters['shop_category'] ?? '')));
        if ($category !== '' && strtolower($category) !== 'all') {
            $where[] = "LOWER(`shop_category`) = LOWER(?)";
            $params[] = $category;
        }

        $city = trim((string)($filters['city'] ?? ''));
        if ($city !== '') {
            $where[] = "LOWER(`city`) = LOWER(?)";
            $params[] = $city;
        }

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . _ksrB2bLikeEscape($q) . '%';
            $where[] = "(`business_name` LIKE ? ESCAPE '!' OR `owner_name` LIKE ? ESCAPE '!' OR `contact_name` LIKE ? ESCAPE '!' OR `phone` LIKE ? ESCAPE '!' OR `gst_number` LIKE ? ESCAPE '!' OR `city` LIKE ? ESCAPE '!' OR `pincode` LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);
        $orderSql = "CASE WHEN `kyc_status` = 'submitted' THEN 0 WHEN `approved` = 0 THEN 1 ELSE 2 END ASC, `id` DESC";

        return _ksrB2bPaginate(
            $pdo,
            "SELECT COUNT(*) FROM `b2b_customers` WHERE {$whereSql}",
            "SELECT * FROM `b2b_customers` WHERE {$whereSql} ORDER BY {$orderSql}",
            $params,
            $page,
            $perPage
        );
    }
}

if (!function_exists('ksrB2bAdminReviewShop')) {
    /**
     * Approves, rejects, or revokes a registered shop KYC application atomically.
     */
    function ksrB2bAdminReviewShop(PDO $pdo, int $shopId, string $decision, string $reason = ''): array
    {
        ksrB2bEnsureSchema($pdo);
        $shop = ksrB2bFindShopById($pdo, $shopId);
        if ($shop === null) {
            return ['ok' => false, 'success' => false, 'error' => 'Shop not found.'];
        }

        $norm = strtolower(trim($decision));
        $now  = _ksrB2bNow();
        $cleanReason = trim($reason);

        if (in_array($norm, ['approve', 'approved'], true)) {
            $slug = !empty($shop['shop_slug'])
                ? (string)$shop['shop_slug']
                : _ksrB2bUniqueShopSlug($pdo, (string)$shop['business_name'], $shopId);

            $st = $pdo->prepare("UPDATE `b2b_customers`
                SET `approved` = 1, `kyc_status` = 'approved', `rejection_reason` = '',
                    `approved_at` = ?, `shop_slug` = ?, `updated_at` = ?
                WHERE `id` = ?");
            $st->execute([$now, $slug, $now, $shopId]);

            return [
                'ok'      => true,
                'success' => true,
                'shop'    => ksrB2bFindShopById($pdo, $shopId),
                'message' => 'Shop approved and published.',
            ];
        }

        if (in_array($norm, ['under_review', 'under-review', 'pending'], true)) {
            $st = $pdo->prepare("UPDATE `b2b_customers`
                SET `approved` = 0, `kyc_status` = 'under_review', `rejection_reason` = ?, `updated_at` = ?
                WHERE `id` = ?");
            $st->execute([$cleanReason, $now, $shopId]);

            return [
                'ok'      => true,
                'success' => true,
                'shop'    => ksrB2bFindShopById($pdo, $shopId),
                'message' => 'Shop moved to under review.',
            ];
        }

        if (in_array($norm, ['reject', 'rejected', 'revoke', 'revoked'], true)) {
            $st = $pdo->prepare("UPDATE `b2b_customers`
                SET `approved` = 0, `kyc_status` = 'rejected', `rejection_reason` = ?, `updated_at` = ?
                WHERE `id` = ?");
            $st->execute([$cleanReason, $now, $shopId]);

            return [
                'ok'      => true,
                'success' => true,
                'shop'    => ksrB2bFindShopById($pdo, $shopId),
                'message' => 'Shop KYC status set to rejected.',
            ];
        }

        return ['ok' => false, 'success' => false, 'error' => 'Invalid review decision. Use approve, under_review, reject, or revoke.'];
    }
}

if (!function_exists('ksrB2bAdminListProductsForModeration')) {
    /**
     * Admin moderation queue for shop-submitted products (paginated).
     */
    function ksrB2bAdminListProductsForModeration(PDO $pdo, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        ksrB2bEnsureSchema($pdo);
        $where  = ["1 = 1"];
        $params = [];

        $approvalStatus = strtolower(trim((string)($filters['approval_status'] ?? '')));
        if ($approvalStatus !== '' && $approvalStatus !== 'all') {
            $where[] = "p.`approval_status` = ?";
            $params[] = $approvalStatus;
        }

        $shopId = (int)($filters['shop_id'] ?? 0);
        if ($shopId > 0) {
            $where[] = "p.`b2b_customer_id` = ?";
            $params[] = $shopId;
        }

        $tag = strtolower(trim((string)($filters['tag'] ?? '')));
        if ($tag === 'unique') {
            $where[] = "p.`is_unique` = 1";
        } elseif ($tag === 'best_selling') {
            $where[] = "p.`is_best_seller` = 1";
        } elseif ($tag !== '' && $tag !== 'all') {
            $where[] = "p.`listing_tag` = ?";
            $params[] = $tag;
        }

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . _ksrB2bLikeEscape($q) . '%';
            $where[] = "(p.`product_name` LIKE ? ESCAPE '!' OR p.`sku` LIKE ? ESCAPE '!' OR p.`brand` LIKE ? ESCAPE '!' OR p.`category` LIKE ? ESCAPE '!' OR s.`business_name` LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);
        $fromSql  = "FROM `b2b_shop_products` p LEFT JOIN `b2b_customers` s ON s.`id` = p.`b2b_customer_id` WHERE {$whereSql}";
        $select   = "SELECT p.*, s.`business_name` AS `shop_name`, s.`city` AS `shop_city`, s.`phone` AS `shop_phone`,
                            s.`approved` AS `shop_approved`, s.`kyc_status` AS `shop_kyc_status`";
        $orderSql = "CASE WHEN p.`approval_status` = 'pending' THEN 0 WHEN p.`approval_status` = 'rejected' THEN 1 ELSE 2 END ASC, p.`id` DESC";

        return _ksrB2bPaginate(
            $pdo,
            "SELECT COUNT(*) {$fromSql}",
            "{$select} {$fromSql} ORDER BY {$orderSql}",
            $params,
            $page,
            $perPage
        );
    }
}

if (!function_exists('ksrB2bAdminReviewProduct')) {
    function ksrB2bAdminReviewProduct(PDO $pdo, int $productId, string $decision, string $reason = ''): array
    {
        ksrB2bEnsureSchema($pdo);
        if ($productId <= 0) {
            return ['ok' => false, 'success' => false, 'error' => 'Product not found.'];
        }
        $chk = $pdo->prepare("SELECT * FROM `b2b_shop_products` WHERE `id` = ? LIMIT 1");
        $chk->execute([$productId]);
        $existing = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            return ['ok' => false, 'success' => false, 'error' => 'Product not found.'];
        }

        $norm = strtolower(trim($decision));
        $now  = _ksrB2bNow();
        $cleanReason = trim($reason);

        if (in_array($norm, ['approve', 'approved'], true)) {
            $st = $pdo->prepare("UPDATE `b2b_shop_products`
                SET `approval_status` = 'approved', `rejection_reason` = NULL, `updated_at` = ?
                WHERE `id` = ?");
            $st->execute([$now, $productId]);
        } elseif (in_array($norm, ['reject', 'rejected'], true)) {
            $finalReason = $cleanReason !== '' ? $cleanReason : 'Rejected by admin moderation.';
            $st = $pdo->prepare("UPDATE `b2b_shop_products`
                SET `approval_status` = 'rejected', `rejection_reason` = ?, `updated_at` = ?
                WHERE `id` = ?");
            $st->execute([$finalReason, $now, $productId]);
        } elseif ($norm === 'pending') {
            $st = $pdo->prepare("UPDATE `b2b_shop_products`
                SET `approval_status` = 'pending', `rejection_reason` = NULL, `updated_at` = ?
                WHERE `id` = ?");
            $st->execute([$now, $productId]);
        } else {
            return ['ok' => false, 'success' => false, 'error' => 'Invalid product moderation decision.'];
        }

        $chk->execute([$productId]);
        return [
            'ok'      => true,
            'success' => true,
            'product' => $chk->fetch(PDO::FETCH_ASSOC) ?: null,
            'message' => 'Product moderation status updated.',
        ];
    }
}

if (!function_exists('ksrB2bGetShopProductForOwner')) {
    function ksrB2bGetShopProductForOwner(PDO $pdo, int $ownedShopId, int $productId): ?array
    {
        ksrB2bEnsureSchema($pdo);
        if ($ownedShopId <= 0 || $productId <= 0) {
            return null;
        }
        $st = $pdo->prepare("SELECT * FROM `b2b_shop_products` WHERE `id` = ? AND `b2b_customer_id` = ? LIMIT 1");
        _ksrB2bExecute($st, [$productId, $ownedShopId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('ksrB2bRecordShopProductView')) {
    function ksrB2bRecordShopProductView(PDO $pdo, int $shopProductId): void
    {
        ksrB2bEnsureSchema($pdo);
        if ($shopProductId <= 0) {
            return;
        }
        $st = $pdo->prepare("UPDATE `b2b_shop_products`
            SET `views_count` = COALESCE(`views_count`, 0) + 1
            WHERE `id` = ? AND `approval_status` = 'approved' AND `status` = 'active'");
        _ksrB2bExecute($st, [$shopProductId]);
    }
}

if (!function_exists('ksrB2bRecordShopSaleMetrics')) {
    function ksrB2bRecordShopSaleMetrics(PDO $pdo, int $shopProductId, int $qty): void
    {
        ksrB2bEnsureSchema($pdo);
        if ($shopProductId <= 0 || $qty <= 0) {
            return;
        }
        $st = $pdo->prepare("UPDATE `b2b_shop_products`
            SET `sales_count` = COALESCE(`sales_count`, 0) + ?, `updated_at` = ?
            WHERE `id` = ?");
        _ksrB2bExecute($st, [$qty, ksrB2bNow($pdo), $shopProductId]);
    }
}

if (!function_exists('ksrB2bPlaceShopOrder')) {
    /**
     * Places an order for an approved shop product with authoritative DB pricing,
     * atomic stock decrement, seller attribution on b2b_order_items, and sale metrics tracking.
     */
    function ksrB2bPlaceShopOrder(
        PDO $pdo,
        int $buyerUserId,
        ?int $buyerShopId,
        int $shopProductId,
        int $qty,
        array $buyerMeta = []
    ): array {
        ksrB2bEnsureSchema($pdo);
        if ($buyerUserId <= 0) {
            return ['ok' => false, 'success' => false, 'error' => 'Authenticated user is required to place an order.'];
        }
        if ($shopProductId <= 0 || $qty <= 0) {
            return ['ok' => false, 'success' => false, 'error' => 'Valid product and positive quantity are required.'];
        }
        if ($qty > 5000) {
            return ['ok' => false, 'success' => false, 'error' => 'Maximum single-line quantity is 5,000 units.'];
        }

        $orderBuyerCustomerId = 0;
        if ($buyerShopId !== null && $buyerShopId > 0) {
            $buyerShop = ksrB2bFindShopById($pdo, $buyerShopId);
            if ($buyerShop === null || (int)$buyerShop['user_id'] !== $buyerUserId) {
                return ['ok' => false, 'success' => false, 'error' => 'Invalid buyer shop account.'];
            }
            $orderBuyerCustomerId = $buyerShopId;
        }

        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }

        try {
            $lockSuffix = ksrB2bIsSqlite($pdo) ? '' : ' FOR UPDATE';
            $prodStmt = $pdo->prepare("SELECT p.*, s.`approved` AS `shop_approved`
                FROM `b2b_shop_products` p
                INNER JOIN `b2b_customers` s ON s.`id` = p.`b2b_customer_id`
                WHERE p.`id` = ?
                LIMIT 1{$lockSuffix}");
            _ksrB2bExecute($prodStmt, [$shopProductId]);
            $prod = $prodStmt->fetch(PDO::FETCH_ASSOC);

            if (!$prod || (int)$prod['shop_approved'] !== 1 || ($prod['approval_status'] ?? '') !== 'approved' || ($prod['status'] ?? '') !== 'active') {
                throw new RuntimeException('This shop product is currently unavailable.');
            }

            $availStock = (int)($prod['stock'] ?? 0);
            if ($availStock < $qty) {
                throw new RuntimeException("Insufficient stock: only {$availStock} available.");
            }

            $unitPrice = (float)$prod['selling_price'];
            $wMinQty   = (int)($prod['wholesale_min_qty'] ?? 0);
            $wPrice    = (float)($prod['wholesale_price'] ?? 0);
            if ($wMinQty > 0 && $wPrice > 0 && $qty >= $wMinQty) {
                $unitPrice = $wPrice;
            }
            $unitPrice = round($unitPrice, 2);
            $lineTotal = round($unitPrice * $qty, 2);
            $deliveryCharge = max(0.0, round((float)($buyerMeta['delivery_charge'] ?? 0), 2));
            $orderTotal = round($lineTotal + $deliveryCharge, 2);

            $now = ksrB2bNow($pdo);
            $stockUpd = $pdo->prepare("UPDATE `b2b_shop_products`
                SET `stock` = `stock` - ?, `updated_at` = ?
                WHERE `id` = ? AND `stock` >= ?");
            _ksrB2bExecute($stockUpd, [$qty, $now, $shopProductId, $qty]);
            if ($stockUpd->rowCount() !== 1) {
                throw new RuntimeException('Insufficient stock available.');
            }

            $sellerShopId = (int)$prod['b2b_customer_id'];
            $orderNumber  = 'B2B-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

            $noteParts = [];
            if (trim((string)($buyerMeta['notes'] ?? '')) !== '') {
                $noteParts[] = trim((string)$buyerMeta['notes']);
            }
            foreach (['buyer_name' => 'Buyer', 'buyer_phone' => 'Phone', 'delivery_address' => 'Address'] as $metaKey => $label) {
                $val = trim((string)($buyerMeta[$metaKey] ?? ''));
                if ($val !== '') {
                    $noteParts[] = "{$label}: {$val}";
                }
            }
            $notes = empty($noteParts) ? null : substr(implode(' | ', $noteParts), 0, 2000);

            $ordStmt = $pdo->prepare("INSERT INTO `b2b_orders`
                (`b2b_customer_id`, `user_id`, `order_number`, `status`, `subtotal`, `delivery_charge`, `total`, `notes`, `created_at`)
                VALUES (?, ?, ?, 'pending', ?, ?, ?, ?, ?)");
            $ordStmt->execute([
                $orderBuyerCustomerId,
                $buyerUserId,
                $orderNumber,
                $lineTotal,
                $deliveryCharge,
                $orderTotal,
                $notes,
                $now,
            ]);
            $orderId = (int)$pdo->lastInsertId();

            $catProdId = !empty($prod['catalogue_product_id']) ? (int)$prod['catalogue_product_id'] : null;
            $itemStmt = $pdo->prepare("INSERT INTO `b2b_order_items`
                (`order_id`, `product_id`, `b2b_shop_product_id`, `b2b_customer_id`, `seller_shop_id`, `product_name`, `unit_price`, `qty`, `total`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $itemStmt->execute([
                $orderId,
                $catProdId,
                $shopProductId,
                $sellerShopId,
                $sellerShopId,
                (string)$prod['product_name'],
                $unitPrice,
                $qty,
                $lineTotal,
            ]);

            ksrB2bRecordShopSaleMetrics($pdo, $shopProductId, $qty);

            if ($startedTx) {
                $pdo->commit();
            }

            return [
                'ok'             => true,
                'success'        => true,
                'order_id'       => $orderId,
                'order_number'   => $orderNumber,
                'seller_shop_id' => $sellerShopId,
                'unit_price'     => $unitPrice,
                'qty'            => $qty,
                'subtotal'       => $lineTotal,
                'delivery_charge'=> $deliveryCharge,
                'total'          => $orderTotal,
                'message'        => "Order {$orderNumber} placed successfully.",
            ];
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'success' => false, 'error' => $e->getMessage()];
        }
    }
}
