<?php
// ============================================================================
// marketplace/config/db.php
// Dual-driver Database Handler (MySQL + SQLite fallback)
// Ensures full portability without external setup
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function getMarketplaceDB(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $driver = MKT_DB_DRIVER;

    if ($driver === 'mysql') {
        try {
            $dsn = sprintf(
                "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
                MKT_DB_HOST,
                MKT_DB_PORT,
                MKT_DB_NAME
            );
            $pdo = new PDO($dsn, MKT_DB_USER, MKT_DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            return $pdo;
        } catch (PDOException $e) {
            // Fallback to SQLite if MySQL is unavailable
            error_log("MySQL connection failed: " . $e->getMessage() . ". Falling back to SQLite.");
        }
    }

    // SQLite fallback mode (guarantees local execution without MySQL service)
    $dbDir = dirname(MKT_SQLITE_PATH);
    if (!is_dir($dbDir)) {
        @mkdir($dbDir, 0755, true);
    }

    $pdo = new PDO("sqlite:" . MKT_SQLITE_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("PRAGMA foreign_keys = ON;");

    // Bootstrap SQLite schema if empty
    _initSQLiteSchema($pdo);

    return $pdo;
}

function _initSQLiteSchema(PDO $pdo): void
{
    $tableCheck = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetch();
    if ($tableCheck) {
        return; // Already initialised
    }

    $statements = [
        "CREATE TABLE IF NOT EXISTS platform_config (
            config_key TEXT PRIMARY KEY,
            config_value TEXT NOT NULL,
            description TEXT,
            updated_by INTEGER,
            updated_at TEXT DEFAULT (datetime('now'))
        )",

        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            mobile TEXT NOT NULL UNIQUE,
            email TEXT UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'customer',
            status TEXT NOT NULL DEFAULT 'active',
            failed_attempts INTEGER DEFAULT 0,
            locked_until TEXT,
            preferred_lang TEXT DEFAULT 'en',
            address TEXT,
            pincode TEXT,
            city TEXT DEFAULT 'Gajendragad',
            last_login_at TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now'))
        )",

        "CREATE TABLE IF NOT EXISTS otp_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            mobile TEXT NOT NULL,
            purpose TEXT DEFAULT 'seller_register',
            code_hash TEXT NOT NULL,
            attempts INTEGER DEFAULT 0,
            is_used INTEGER DEFAULT 0,
            expires_at TEXT NOT NULL,
            created_at TEXT DEFAULT (datetime('now'))
        )",

        "CREATE TABLE IF NOT EXISTS sellers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL UNIQUE,
            owner_name TEXT NOT NULL,
            business_name TEXT NOT NULL,
            mobile TEXT NOT NULL,
            email TEXT,
            gst_number TEXT,
            pan_number TEXT,
            bank_account_name TEXT,
            bank_account_number TEXT,
            bank_ifsc TEXT,
            bank_name TEXT,
            upi_id TEXT,
            commission_rate REAL DEFAULT 5.00,
            approval_status TEXT DEFAULT 'pending',
            rejection_reason TEXT,
            approved_by INTEGER,
            approved_at TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS shops (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            seller_id INTEGER NOT NULL,
            shop_name TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            tagline TEXT,
            description TEXT,
            logo_path TEXT,
            banner_path TEXT,
            address TEXT NOT NULL,
            city TEXT DEFAULT 'Gajendragad',
            pincode TEXT DEFAULT '582114',
            delivery_locations TEXT,
            category_ids TEXT,
            is_active INTEGER DEFAULT 1,
            rating_avg REAL DEFAULT 0.00,
            created_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS shop_branches (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            shop_id INTEGER NOT NULL,
            seller_id INTEGER NOT NULL,
            branch_name TEXT NOT NULL,
            manager_name TEXT,
            phone TEXT,
            address TEXT NOT NULL,
            city TEXT DEFAULT 'Gajendragad',
            pincode TEXT DEFAULT '582114',
            is_primary INTEGER DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE,
            FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS seller_documents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            seller_id INTEGER NOT NULL,
            doc_type TEXT NOT NULL,
            doc_number TEXT,
            file_path TEXT NOT NULL,
            status TEXT DEFAULT 'pending',
            reviewed_by INTEGER,
            reviewed_at TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            parent_id INTEGER,
            name TEXT NOT NULL,
            name_kn TEXT,
            slug TEXT NOT NULL UNIQUE,
            icon TEXT,
            image_path TEXT,
            sort_order INTEGER DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
        )",

        "CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            seller_id INTEGER NOT NULL,
            shop_id INTEGER NOT NULL,
            category_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            name_kn TEXT,
            slug TEXT NOT NULL,
            sku TEXT NOT NULL,
            barcode TEXT,
            description TEXT,
            description_kn TEXT,
            selling_price REAL NOT NULL,
            mrp REAL,
            wholesale_price REAL,
            wholesale_min_qty INTEGER DEFAULT 10,
            unit TEXT DEFAULT '1 kg',
            offer_label TEXT,
            offer_percent REAL DEFAULT 0.00,
            update_frequency TEXT DEFAULT 'as_needed',
            is_active INTEGER DEFAULT 1,
            approval_status TEXT DEFAULT 'approved',
            is_trending INTEGER DEFAULT 0,
            sales_count INTEGER DEFAULT 0,
            rating_avg REAL DEFAULT 0.00,
            created_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE,
            FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE,
            FOREIGN KEY (category_id) REFERENCES categories(id)
        )",

        "CREATE TABLE IF NOT EXISTS product_images (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            seller_id INTEGER NOT NULL,
            image_path TEXT NOT NULL,
            is_primary INTEGER DEFAULT 0,
            sort_order INTEGER DEFAULT 0,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS product_variants (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            seller_id INTEGER NOT NULL,
            variant_label TEXT NOT NULL,
            sku_suffix TEXT,
            price REAL NOT NULL,
            wholesale_price REAL,
            stock_qty INTEGER DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS inventory (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL UNIQUE,
            seller_id INTEGER NOT NULL,
            shop_id INTEGER NOT NULL,
            stock_qty INTEGER DEFAULT 0,
            reserved_qty INTEGER DEFAULT 0,
            low_stock_alert INTEGER DEFAULT 5,
            updated_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE,
            FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS price_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            seller_id INTEGER NOT NULL,
            old_price REAL NOT NULL,
            new_price REAL NOT NULL,
            old_wholesale REAL,
            new_wholesale REAL,
            changed_by INTEGER NOT NULL,
            reason TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS carts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            session_key TEXT,
            order_type TEXT DEFAULT 'b2c',
            created_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now'))
        )",

        "CREATE TABLE IF NOT EXISTS cart_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cart_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            seller_id INTEGER NOT NULL,
            shop_id INTEGER NOT NULL,
            variant_id INTEGER,
            qty INTEGER DEFAULT 1,
            unit_price REAL NOT NULL,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_number TEXT NOT NULL UNIQUE,
            customer_id INTEGER NOT NULL,
            order_type TEXT DEFAULT 'b2c',
            subtotal REAL NOT NULL,
            platform_charge REAL DEFAULT 0.00,
            delivery_fee REAL DEFAULT 15.00,
            discount_amount REAL DEFAULT 0.00,
            total_amount REAL NOT NULL,
            delivery_zone TEXT DEFAULT 'gajendragad',
            delivery_name TEXT NOT NULL,
            delivery_mobile TEXT NOT NULL,
            delivery_address TEXT NOT NULL,
            delivery_city TEXT DEFAULT 'Gajendragad',
            delivery_pincode TEXT DEFAULT '582114',
            payment_method TEXT DEFAULT 'upi',
            payment_status TEXT DEFAULT 'pending',
            overall_status TEXT DEFAULT 'placed',
            notes TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (customer_id) REFERENCES users(id)
        )",

        "CREATE TABLE IF NOT EXISTS seller_orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            seller_id INTEGER NOT NULL,
            shop_id INTEGER NOT NULL,
            sub_order_number TEXT NOT NULL UNIQUE,
            items_subtotal REAL NOT NULL,
            platform_fee REAL DEFAULT 0.00,
            commission_fee REAL DEFAULT 0.00,
            seller_payout REAL NOT NULL,
            status TEXT DEFAULT 'new',
            seller_notes TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (seller_id) REFERENCES sellers(id),
            FOREIGN KEY (shop_id) REFERENCES shops(id)
        )",

        "CREATE TABLE IF NOT EXISTS order_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            seller_order_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            seller_id INTEGER NOT NULL,
            shop_id INTEGER NOT NULL,
            product_name TEXT NOT NULL,
            sku TEXT NOT NULL,
            qty INTEGER NOT NULL,
            unit_price REAL NOT NULL,
            platform_charge REAL DEFAULT 5.00,
            line_total REAL NOT NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (seller_order_id) REFERENCES seller_orders(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id)
        )",

        "CREATE TABLE IF NOT EXISTS payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            customer_id INTEGER NOT NULL,
            method TEXT NOT NULL,
            amount REAL NOT NULL,
            status TEXT DEFAULT 'pending',
            transaction_ref TEXT,
            utr_number TEXT,
            upi_qr_payload TEXT,
            verified_by INTEGER,
            verified_at TEXT,
            cod_collected_by INTEGER,
            cod_collected_at TEXT,
            notes TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (customer_id) REFERENCES users(id)
        )",

        "CREATE TABLE IF NOT EXISTS settlements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            seller_id INTEGER NOT NULL,
            settlement_ref TEXT NOT NULL UNIQUE,
            period_start TEXT NOT NULL,
            period_end TEXT NOT NULL,
            gross_amount REAL NOT NULL,
            commission_amount REAL DEFAULT 0.00,
            net_payout REAL NOT NULL,
            status TEXT DEFAULT 'pending',
            bank_utr TEXT,
            paid_by INTEGER,
            paid_at TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (seller_id) REFERENCES sellers(id)
        )",

        "CREATE TABLE IF NOT EXISTS delivery_assignments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            seller_order_id INTEGER NOT NULL,
            order_id INTEGER NOT NULL,
            delivery_user_id INTEGER,
            status TEXT DEFAULT 'unassigned',
            pickup_otp TEXT,
            delivery_otp TEXT,
            pickup_notes TEXT,
            delivery_notes TEXT,
            assigned_at TEXT,
            picked_up_at TEXT,
            delivered_at TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (seller_order_id) REFERENCES seller_orders(id) ON DELETE CASCADE,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            FOREIGN KEY (delivery_user_id) REFERENCES users(id) ON DELETE SET NULL
        )",

        "CREATE TABLE IF NOT EXISTS reviews (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            customer_id INTEGER NOT NULL,
            order_id INTEGER,
            rating INTEGER NOT NULL,
            title TEXT,
            comment TEXT,
            status TEXT DEFAULT 'approved',
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            channel TEXT DEFAULT 'in_app',
            title TEXT NOT NULL,
            message TEXT NOT NULL,
            wa_link TEXT,
            is_read INTEGER DEFAULT 0,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            user_role TEXT,
            action TEXT NOT NULL,
            entity_type TEXT NOT NULL,
            entity_id INTEGER,
            details TEXT,
            ip_address TEXT,
            created_at TEXT DEFAULT (datetime('now'))
        )",

        "CREATE TABLE IF NOT EXISTS wishlist (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            created_at TEXT DEFAULT (datetime('now')),
            UNIQUE(user_id, product_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS complaints (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            order_id INTEGER,
            type TEXT DEFAULT 'complaint',
            subject TEXT NOT NULL,
            message TEXT NOT NULL,
            status TEXT DEFAULT 'open',
            admin_reply TEXT,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )",

        "CREATE TABLE IF NOT EXISTS offers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            code TEXT NOT NULL UNIQUE,
            discount_type TEXT DEFAULT 'flat',
            discount_value REAL NOT NULL,
            min_order_amount REAL DEFAULT 0.00,
            is_active INTEGER DEFAULT 1,
            valid_until TEXT,
            created_at TEXT DEFAULT (datetime('now'))
        )",

        "CREATE TABLE IF NOT EXISTS b2b_enquiries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            seller_id INTEGER NOT NULL,
            requested_qty INTEGER NOT NULL,
            target_price REAL,
            business_name TEXT NOT NULL,
            notes TEXT,
            status TEXT DEFAULT 'pending',
            seller_quote REAL,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (customer_id) REFERENCES users(id),
            FOREIGN KEY (product_id) REFERENCES products(id),
            FOREIGN KEY (seller_id) REFERENCES sellers(id)
        )"
    ];

    foreach ($statements as $stmt) {
        $pdo->exec($stmt);
    }
}
