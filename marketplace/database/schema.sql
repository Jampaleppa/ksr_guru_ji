-- ============================================================================
// KSR GURU JI Marketplace - Database Schema
-- 20 tables + supporting tables, portable SQLite/MySQL.
// Run via marketplace/install.php (auto-detects driver).
-- ============================================================================

-- 0. Platform configuration (R40 ₹5/platform charge, R41 ₹15 Gajendragad, R42 outside Gajendragad, R45 reconcile ₹2)
CREATE TABLE IF NOT EXISTS platform_config (
    config_key TEXT PRIMARY KEY,
    config_value TEXT NOT NULL,
    description TEXT,
    updated_by INTEGER,
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- 1. Users: customer, seller, admin, delivery partner (R7)
CREATE TABLE IF NOT EXISTS users (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    name            TEXT NOT NULL,
    mobile          TEXT NOT NULL UNIQUE,
    email           TEXT UNIQUE,
    password_hash   TEXT NOT NULL,
    role            TEXT NOT NULL DEFAULT 'customer',
    status          TEXT NOT NULL DEFAULT 'active',
    failed_attempts INTEGER DEFAULT 0,
    locked_until    TEXT,
    preferred_lang  TEXT DEFAULT 'en',
    address         TEXT,
    pincode         TEXT,
    city            TEXT DEFAULT 'Gajendragad',
    last_login_at   TEXT,
    created_at      TEXT DEFAULT (datetime('now')),
    updated_at      TEXT DEFAULT (datetime('now'))
);

-- 2. OTP codes (seller registration OTP + login OTP) (R7)
CREATE TABLE IF NOT EXISTS otp_codes (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    mobile        TEXT NOT NULL,
    otp           TEXT NOT NULL,
    purpose       TEXT NOT NULL CHECK (purpose IN ('login','seller_register','reset_password','verify_mobile')),
    expires_at    TEXT NOT NULL,
    used_at       TEXT,
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);

-- 3. Sellers (shop registration core) (R7–R16, R67)
CREATE TABLE IF NOT EXISTS sellers (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id          INTEGER NOT NULL UNIQUE,
    owner_name       TEXT NOT NULL,
    business_name    TEXT NOT NULL,
    mobile           TEXT NOT NULL,
    email            TEXT,
    gst_number       TEXT,
    pan_number       TEXT,
    bank_account_name TEXT,
    bank_account_number TEXT,
    bank_ifsc        TEXT,
    bank_name        TEXT,
    upi_id           TEXT,
    commission_rate  REAL DEFAULT 5.00,
    approval_status  TEXT DEFAULT 'pending',
    rejection_reason TEXT,
    approved_by      INTEGER,
    approved_at      TEXT,
    created_at       TEXT DEFAULT (datetime('now')),
    updated_at       TEXT DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 3b. Shops (R12, R13)
CREATE TABLE IF NOT EXISTS shops (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    seller_id      INTEGER NOT NULL,
    shop_name      TEXT NOT NULL,
    slug           TEXT NOT NULL UNIQUE,
    tagline        TEXT,
    description    TEXT,
    logo_path      TEXT,
    banner_path    TEXT,
    address        TEXT NOT NULL,
    city           TEXT DEFAULT 'Gajendragad',
    pincode        TEXT DEFAULT '582114',
    delivery_locations TEXT,
    category_ids   TEXT,
    is_active      INTEGER DEFAULT 1,
    rating_avg     REAL DEFAULT 0.00,
    created_at     TEXT DEFAULT (datetime('now')),
    updated_at     TEXT DEFAULT (datetime('now')),
    FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
);

-- 4. Shop branches (R14, R51)
CREATE TABLE IF NOT EXISTS shop_branches (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    seller_id      INTEGER NOT NULL,
    branch_name    TEXT NOT NULL,
    address        TEXT NOT NULL,
    city           TEXT NOT NULL,
    pincode        TEXT NOT NULL,
    state          TEXT NOT NULL,
    is_primary     INTEGER NOT NULL DEFAULT 0 CHECK (is_primary IN (0,1)),
    created_at     TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at     TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (seller_id) REFERENCES sellers(id)
);

-- 5. Seller documents (R10, R50)
CREATE TABLE IF NOT EXISTS seller_documents (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    seller_id   INTEGER NOT NULL,
    doc_type    TEXT NOT NULL,
    doc_number  TEXT,
    file_path   TEXT NOT NULL,
    status      TEXT DEFAULT 'pending',
    reviewed_by INTEGER,
    reviewed_at TEXT,
    created_at  TEXT DEFAULT (datetime('now')),
    FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
);

-- 6. Categories & subcategories (R11, R20, R53)
CREATE TABLE IF NOT EXISTS categories (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    parent_id    INTEGER,
    name         TEXT NOT NULL,
    name_kn      TEXT,
    slug         TEXT NOT NULL UNIQUE,
    icon         TEXT,
    image_path   TEXT,
    sort_order   INTEGER DEFAULT 0,
    is_active    INTEGER DEFAULT 1,
    created_at   TEXT DEFAULT (datetime('now')),
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
);

-- 7. Products (R17–R28, R39, R43, R67)
CREATE TABLE IF NOT EXISTS products (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    seller_id        INTEGER NOT NULL,
    shop_id          INTEGER NOT NULL,
    category_id      INTEGER NOT NULL,
    name             TEXT NOT NULL,
    name_kn          TEXT,
    slug             TEXT NOT NULL,
    sku              TEXT NOT NULL,
    barcode          TEXT,
    description      TEXT,
    description_kn   TEXT,
    selling_price    REAL NOT NULL,
    mrp              REAL,
    wholesale_price  REAL,
    wholesale_min_qty INTEGER DEFAULT 10,
    unit             TEXT DEFAULT '1 kg',
    offer_label      TEXT,
    offer_percent    REAL DEFAULT 0.00,
    update_frequency TEXT DEFAULT 'as_needed',
    is_active        INTEGER DEFAULT 1,
    approval_status  TEXT DEFAULT 'approved',
    is_trending      INTEGER DEFAULT 0,
    sales_count      INTEGER DEFAULT 0,
    rating_avg       REAL DEFAULT 0.00,
    created_at       TEXT DEFAULT (datetime('now')),
    updated_at       TEXT DEFAULT (datetime('now')),
    FOREIGN KEY (seller_id) REFERENCES sellers(id),
    FOREIGN KEY (category_id) REFERENCES categories(id),
    FOREIGN KEY (shop_id) REFERENCES shops(id)
);

-- 8. Product images (R18)
CREATE TABLE IF NOT EXISTS product_images (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id  INTEGER NOT NULL,
    seller_id   INTEGER NOT NULL,
    image_path  TEXT NOT NULL,
    is_primary  INTEGER DEFAULT 0,
    sort_order  INTEGER DEFAULT 0,
    created_at  TEXT DEFAULT (datetime('now')),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
);

-- 9. Product variants (R21, R22)
CREATE TABLE IF NOT EXISTS product_variants (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id  INTEGER NOT NULL,
    name        TEXT NOT NULL,
    value       TEXT NOT NULL,
    price_adjust DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    stock_qty   INTEGER NOT NULL DEFAULT 0,
    sku         TEXT,
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (product_id) REFERENCES products(id)
);

-- 10. Inventory (R22, R67)
CREATE TABLE IF NOT EXISTS inventory (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id     INTEGER NOT NULL UNIQUE,
    seller_id      INTEGER NOT NULL,
    shop_id        INTEGER NOT NULL,
    stock_qty      INTEGER DEFAULT 0,
    reserved_qty   INTEGER DEFAULT 0,
    low_stock_alert INTEGER DEFAULT 5,
    updated_at     TEXT DEFAULT (datetime('now')),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops(id) ON DELETE CASCADE
);

-- 11. Price history (R28)
CREATE TABLE IF NOT EXISTS price_history (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id     INTEGER NOT NULL,
    seller_id      INTEGER NOT NULL,
    old_price      REAL NOT NULL,
    new_price      REAL NOT NULL,
    old_wholesale  REAL,
    new_wholesale  REAL,
    changed_by     INTEGER NOT NULL,
    reason         TEXT,
    created_at     TEXT DEFAULT (datetime('now')),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (seller_id) REFERENCES sellers(id) ON DELETE CASCADE
);

-- 12. Carts (common cart across shops) (R29, R30)
CREATE TABLE IF NOT EXISTS carts (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id    INTEGER NOT NULL,
    type       TEXT NOT NULL DEFAULT 'b2c' CHECK (type IN ('b2c','b2b')),
    status     TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','converted','abandoned')),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- 13. Cart items (R29, R30)
CREATE TABLE IF NOT EXISTS cart_items (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    cart_id    INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    variant_id INTEGER,
    quantity   INTEGER NOT NULL DEFAULT 1,
    price      DECIMAL(10,2) NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (cart_id) REFERENCES carts(id),
    FOREIGN KEY (product_id) REFERENCES products(id),
    FOREIGN KEY (variant_id) REFERENCES product_variants(id)
);

-- 14. Orders (master order across shops) (R30, R40, R41)
CREATE TABLE IF NOT EXISTS orders (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    order_number      TEXT NOT NULL UNIQUE,
    user_id           INTEGER NOT NULL,
    subtotal          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    platform_charge   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    delivery_fee      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    delivery_city     TEXT,
    delivery_pincode  TEXT,
    delivery_zone     TEXT NOT NULL DEFAULT 'outside' CHECK (delivery_zone IN ('gajendragad','outside')),
    payment_mode      TEXT NOT NULL CHECK (payment_mode IN ('upi','cod','bank_transfer')),
    payment_status    TEXT NOT NULL DEFAULT 'pending' CHECK (payment_status IN ('pending','paid','failed','refunded')),
    order_status      TEXT NOT NULL DEFAULT 'new' CHECK (order_status IN ('new','accepted','processing','ready_for_pickup','dispatched','completed','cancelled','returned')),
    created_at        TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at        TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- 15. Seller orders (separate seller-wise fulfilment) (R31, R46)
CREATE TABLE IF NOT EXISTS seller_orders (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id       INTEGER NOT NULL,
    seller_id      INTEGER NOT NULL,
    subtotal       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    platform_charge DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    commission     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    seller_payout  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status         TEXT NOT NULL DEFAULT 'new' CHECK (status IN ('new','accepted','processing','ready_for_pickup','dispatched','completed','cancelled','returns_refunds')),
    created_at     TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at     TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (seller_id) REFERENCES sellers(id)
);

-- 16. Order items (R31, R40)
CREATE TABLE IF NOT EXISTS order_items (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id     INTEGER NOT NULL,
    seller_order_id INTEGER,
    product_id   INTEGER NOT NULL,
    variant_id   INTEGER,
    quantity     INTEGER NOT NULL DEFAULT 1,
    unit_price   DECIMAL(10,2) NOT NULL,
    platform_charge DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_price  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_at   TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (seller_order_id) REFERENCES seller_orders(id),
    FOREIGN KEY (product_id) REFERENCES products(id),
    FOREIGN KEY (variant_id) REFERENCES product_variants(id)
);

-- 17. Payments (R5, R56, R57, R72)
CREATE TABLE IF NOT EXISTS payments (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id    INTEGER NOT NULL,
    user_id     INTEGER NOT NULL,
    amount      DECIMAL(10,2) NOT NULL,
    mode        TEXT NOT NULL CHECK (mode IN ('upi','cod','bank_transfer')),
    status      TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','paid','failed','refunded')),
    upi_txn_id  TEXT,
    upi_qr_ref  TEXT,
    bank_ref    TEXT,
    paid_at     TEXT,
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- 18. Settlements (R48, R59, R60)
CREATE TABLE IF NOT EXISTS settlements (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    seller_id      INTEGER NOT NULL,
    period_from    TEXT NOT NULL,
    period_to      TEXT NOT NULL,
    gross_sales    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    commission     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    net_payable    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    paid_amount    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status         TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','paid','failed')),
    paid_at        TEXT,
    created_at     TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (seller_id) REFERENCES sellers(id)
);

-- 19. Delivery assignments (R4, R58, R73)
CREATE TABLE IF NOT EXISTS delivery_assignments (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    seller_order_id  INTEGER NOT NULL,
    delivery_user_id INTEGER,
    status           TEXT NOT NULL DEFAULT 'unassigned' CHECK (status IN ('unassigned','assigned','picked_up','in_transit','delivered','failed')),
    assigned_at      TEXT,
    picked_up_at     TEXT,
    delivered_at     TEXT,
    notes            TEXT,
    created_at       TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at       TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (seller_order_id) REFERENCES seller_orders(id),
    FOREIGN KEY (delivery_user_id) REFERENCES users(id)
);

-- 20. Reviews (R38, R61)
CREATE TABLE IF NOT EXISTS reviews (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id  INTEGER NOT NULL,
    user_id     INTEGER NOT NULL,
    order_id    INTEGER,
    rating      INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
    title       TEXT,
    comment     TEXT,
    status      TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (product_id) REFERENCES products(id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (order_id) REFERENCES orders(id)
);

-- Supporting tables
-- Wishlist (R34)
CREATE TABLE IF NOT EXISTS wishlists (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id    INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (product_id) REFERENCES products(id),
    UNIQUE (user_id, product_id)
);

-- Complaints & suggestions (R62)
CREATE TABLE IF NOT EXISTS complaints (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER NOT NULL,
    type        TEXT NOT NULL CHECK (type IN ('complaint','suggestion')),
    subject     TEXT NOT NULL,
    message     TEXT NOT NULL,
    status      TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','in_progress','resolved','closed')),
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Offers & promotions (R63)
CREATE TABLE IF NOT EXISTS offers (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    title       TEXT NOT NULL,
    code        TEXT,
    discount_type TEXT NOT NULL CHECK (discount_type IN ('flat','percent')),
    discount_value DECIMAL(10,2) NOT NULL,
    min_order   DECIMAL(10,2) DEFAULT 0.00,
    max_discount DECIMAL(10,2),
    starts_at   TEXT,
    ends_at     TEXT,
    is_active   INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

-- B2B enquiries (R6, R43)
CREATE TABLE IF NOT EXISTS b2b_enquiries (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER NOT NULL,
    product_id  INTEGER,
    shop_id     INTEGER,
    quantity    INTEGER NOT NULL,
    message     TEXT,
    status      TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','quoted','accepted','rejected')),
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (product_id) REFERENCES products(id),
    FOREIGN KEY (shop_id) REFERENCES sellers(id)
);

-- Notifications (WhatsApp & in-app) (R73)
CREATE TABLE IF NOT EXISTS notifications (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER NOT NULL,
    type        TEXT NOT NULL DEFAULT 'in_app' CHECK (type IN ('in_app','whatsapp')),
    channel     TEXT DEFAULT 'in_app',
    title       TEXT NOT NULL,
    message     TEXT NOT NULL,
    status      TEXT NOT NULL DEFAULT 'unread' CHECK (status IN ('unread','read','sent','failed')),
    created_at  TEXT NOT NULL DEFAULT (datetime('own')),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Audit logs (R65)
CREATE TABLE IF NOT EXISTS audit_logs (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER,
    action      TEXT NOT NULL,
    entity      TEXT,
    entity_id   INTEGER,
    details     TEXT,
    ip_address  TEXT,
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Indexes for common lookups
CREATE INDEX IF NOT EXISTS idx_users_mobile   ON users(mobile);
CREATE INDEX IF NOT EXISTS idx_users_role     ON users(role);
CREATE INDEX IF NOT EXISTS idx_sellers_user   ON sellers(user_id);
CREATE INDEX IF NOT EXISTS idx_sellers_status ON sellers(approval_status);
CREATE INDEX IF NOT EXISTS idx_products_seller ON products(seller_id);
CREATE INDEX IF NOT EXISTS idx_products_cat   ON products(category_id);
CREATE INDEX IF NOT EXISTS idx_orders_user    ON orders(customer_id);
CREATE INDEX IF NOT EXISTS idx_orders_number  ON orders(order_number);
CREATE INDEX IF NOT EXISTS idx_seller_orders  ON seller_orders(seller_id);
CREATE INDEX IF NOT EXISTS idx_payments_order ON payments(order_id);

-- Insert default platform config (R40, R41, R45)
INSERT OR IGNORE INTO platform_config (config_key, config_value, description)
VALUES ('platform_charge_per_product', '5.00', '₹5 per-product platform charge applies.'),
       ('delivery_flat_gajendragad', '15.00', 'Flat delivery fee within Gajendragad.'),
       ('delivery_outside_fee_per_km', '10.00', 'Per-km delivery fee outside Gajendragad.'),
       ('gajendragad_pincodes', '582114', 'Comma-separated Gajendragad pincodes.'),
       ('notes', 'Only ₹5 per-product platform charge applies. The proposed additional ₹2 is superseded and NOT applied.', 'Platform policy note.');
