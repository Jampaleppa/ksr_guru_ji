-- ============================================================================
-- KSR GURU JI B2B Marketplace - Core Database Schema (53 Tables)
-- Engine: MySQL 8.0+ | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. USERS & ACCESS CONTROL
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    email_verified_at TIMESTAMP NULL DEFAULT NULL,
    phone_verified_at TIMESTAMP NULL DEFAULT NULL,
    status ENUM('active', 'inactive', 'suspended', 'pending') NOT NULL DEFAULT 'active',
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_users_email (email),
    UNIQUE KEY uk_users_phone (phone),
    KEY idx_users_status (status),
    KEY idx_users_deleted_at (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_roles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    role ENUM(
        'super_admin',
        'admin',
        'verifier',
        'business_buyer',
        'business_seller',
        'manufacturer',
        'procurement_manager',
        'finance_manager',
        'warehouse_manager',
        'delivery_partner',
        'support_agent'
    ) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_user_roles_user_role (user_id, role),
    KEY idx_user_roles_role (role),
    CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. BUSINESS PROFILES, KYC, VERIFICATION & MULTI-USER TENANCY
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS business_profiles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT UNSIGNED NOT NULL,
    legal_name VARCHAR(200) NOT NULL,
    trade_name VARCHAR(200) NOT NULL,
    business_type ENUM(
        'proprietorship',
        'partnership',
        'llp',
        'private_limited',
        'public_limited',
        'cooperative',
        'trust_institution'
    ) NOT NULL DEFAULT 'proprietorship',
    business_role ENUM('buyer', 'seller', 'both', 'manufacturer') NOT NULL DEFAULT 'buyer',
    gstin VARCHAR(15) NULL DEFAULT NULL,
    pan VARCHAR(10) NULL DEFAULT NULL,
    cin VARCHAR(21) NULL DEFAULT NULL,
    udyam_number VARCHAR(30) NULL DEFAULT NULL,
    fssai_number VARCHAR(20) NULL DEFAULT NULL,
    business_email VARCHAR(190) NULL DEFAULT NULL,
    business_phone VARCHAR(20) NULL DEFAULT NULL,
    website_url VARCHAR(255) NULL DEFAULT NULL,
    verification_status ENUM('pending', 'under_review', 'approved', 'rejected', 'suspended') NOT NULL DEFAULT 'pending',
    status ENUM('pending', 'active', 'inactive', 'suspended') NOT NULL DEFAULT 'pending',
    verified_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_business_profiles_gstin (gstin),
    KEY idx_business_profiles_owner (owner_user_id),
    KEY idx_business_profiles_verification (verification_status, status),
    KEY idx_business_profiles_deleted_at (deleted_at),
    CONSTRAINT fk_business_profiles_owner FOREIGN KEY (owner_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_documents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    document_type ENUM(
        'gst_certificate',
        'pan_card',
        'incorporation_certificate',
        'trade_license',
        'fssai_license',
        'cancelled_cheque',
        'address_proof',
        'authorization_letter',
        'other'
    ) NOT NULL,
    document_number VARCHAR(80) NULL DEFAULT NULL,
    file_path VARCHAR(500) NOT NULL COMMENT 'Private storage path outside public/',
    original_filename VARCHAR(255) NULL DEFAULT NULL,
    mime_type VARCHAR(100) NULL DEFAULT NULL,
    file_size INT UNSIGNED NOT NULL DEFAULT 0,
    verification_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    rejection_reason VARCHAR(500) NULL DEFAULT NULL,
    uploaded_by BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_business_documents_business (business_id),
    KEY idx_business_documents_status (verification_status),
    CONSTRAINT fk_business_documents_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_business_documents_uploader FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_verifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    verification_type ENUM('kyc_full', 'gst_check', 'pan_check', 'bank_check', 'manual_audit') NOT NULL DEFAULT 'kyc_full',
    status ENUM('pending', 'under_review', 'approved', 'rejected', 'suspended') NOT NULL,
    reviewed_by BIGINT UNSIGNED NULL DEFAULT NULL,
    reviewer_notes TEXT NULL DEFAULT NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_business_verifications_business (business_id),
    KEY idx_business_verifications_status (status),
    CONSTRAINT fk_business_verifications_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_business_verifications_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_branches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    branch_name VARCHAR(150) NOT NULL,
    branch_code VARCHAR(40) NOT NULL,
    gstin VARCHAR(15) NULL DEFAULT NULL,
    contact_name VARCHAR(120) NULL DEFAULT NULL,
    contact_phone VARCHAR(20) NULL DEFAULT NULL,
    is_head_office TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_business_branches_code (business_id, branch_code),
    CONSTRAINT fk_business_branches_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_addresses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    branch_id BIGINT UNSIGNED NULL DEFAULT NULL,
    address_type ENUM('registered', 'billing', 'shipping', 'warehouse') NOT NULL DEFAULT 'registered',
    label VARCHAR(100) NULL DEFAULT NULL,
    address_line1 VARCHAR(255) NOT NULL,
    address_line2 VARCHAR(255) NULL DEFAULT NULL,
    city VARCHAR(100) NOT NULL,
    district VARCHAR(100) NULL DEFAULT NULL,
    state VARCHAR(100) NOT NULL,
    pincode VARCHAR(10) NOT NULL,
    country VARCHAR(80) NOT NULL DEFAULT 'India',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_business_addresses_business (business_id, address_type),
    KEY idx_business_addresses_pincode (pincode),
    CONSTRAINT fk_business_addresses_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_business_addresses_branch FOREIGN KEY (branch_id) REFERENCES business_branches (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    role_in_business ENUM('owner', 'admin', 'procurement', 'finance', 'warehouse', 'viewer') NOT NULL DEFAULT 'viewer',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_business_users_pair (business_id, user_id),
    KEY idx_business_users_user (user_id),
    CONSTRAINT fk_business_users_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_business_users_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_permissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_user_id BIGINT UNSIGNED NOT NULL,
    permission_key VARCHAR(80) NOT NULL,
    is_allowed TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_business_permissions_key (business_user_id, permission_key),
    CONSTRAINT fk_business_permissions_bu FOREIGN KEY (business_user_id) REFERENCES business_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. SUPPLIERS & MANUFACTURERS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS supplier_profiles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    supplier_code VARCHAR(40) NOT NULL,
    dispatch_sla_hours INT UNSIGNED NOT NULL DEFAULT 24,
    min_order_value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    service_pincodes JSON NULL DEFAULT NULL,
    return_policy TEXT NULL DEFAULT NULL,
    rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    total_orders INT UNSIGNED NOT NULL DEFAULT 0,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_supplier_profiles_business (business_id),
    UNIQUE KEY uk_supplier_profiles_code (supplier_code),
    CONSTRAINT fk_supplier_profiles_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS manufacturers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NULL DEFAULT NULL,
    name VARCHAR(200) NOT NULL,
    slug VARCHAR(200) NOT NULL,
    country VARCHAR(80) NOT NULL DEFAULT 'India',
    website VARCHAR(255) NULL DEFAULT NULL,
    is_verified TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_manufacturers_slug (slug),
    KEY idx_manufacturers_business (business_id),
    CONSTRAINT fk_manufacturers_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. CATALOGUE: CATEGORIES, BRANDS, PRODUCTS, VARIANTS & UNITS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    parent_id BIGINT UNSIGNED NULL DEFAULT NULL,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL,
    description VARCHAR(500) NULL DEFAULT NULL,
    icon VARCHAR(80) NULL DEFAULT NULL,
    default_gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_categories_slug (slug),
    KEY idx_categories_parent (parent_id),
    KEY idx_categories_active_sort (is_active, sort_order),
    CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brands (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    manufacturer_id BIGINT UNSIGNED NULL DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(160) NOT NULL,
    logo_path VARCHAR(500) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_brands_slug (slug),
    CONSTRAINT fk_brands_manufacturer FOREIGN KEY (manufacturer_id) REFERENCES manufacturers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_units (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = global standard UOM',
    code VARCHAR(20) NOT NULL,
    name VARCHAR(60) NOT NULL,
    symbol VARCHAR(20) NOT NULL,
    is_base TINYINT(1) NOT NULL DEFAULT 1,
    conversion_factor DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_product_units_code_prod (code, product_id),
    KEY idx_product_units_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    brand_id BIGINT UNSIGNED NULL DEFAULT NULL,
    manufacturer_id BIGINT UNSIGNED NULL DEFAULT NULL,
    unit_id BIGINT UNSIGNED NOT NULL,
    sku VARCHAR(80) NOT NULL,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(260) NOT NULL,
    hsn_code VARCHAR(16) NULL DEFAULT NULL,
    gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    short_description VARCHAR(500) NULL DEFAULT NULL,
    description TEXT NULL DEFAULT NULL,
    attributes_json JSON NULL DEFAULT NULL,
    is_customizable TINYINT(1) NOT NULL DEFAULT 0,
    lead_time_days INT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('draft', 'active', 'inactive', 'archived') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_products_sku (sku),
    KEY idx_products_business (business_id),
    KEY idx_products_category (category_id),
    KEY idx_products_status (status),
    KEY idx_products_name (name),
    CONSTRAINT fk_products_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT,
    CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands (id) ON DELETE SET NULL,
    CONSTRAINT fk_products_manufacturer FOREIGN KEY (manufacturer_id) REFERENCES manufacturers (id) ON DELETE SET NULL,
    CONSTRAINT fk_products_unit FOREIGN KEY (unit_id) REFERENCES product_units (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE product_units
    ADD CONSTRAINT fk_product_units_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE;

CREATE TABLE IF NOT EXISTS product_variants (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    sku VARCHAR(80) NOT NULL,
    variant_name VARCHAR(150) NOT NULL,
    attributes_json JSON NULL DEFAULT NULL,
    barcode VARCHAR(64) NULL DEFAULT NULL,
    weight_grams DECIMAL(10,2) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_product_variants_sku (sku),
    KEY idx_product_variants_product (product_id),
    CONSTRAINT fk_product_variants_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    image_path VARCHAR(500) NOT NULL,
    alt_text VARCHAR(200) NULL DEFAULT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_product_images_product (product_id),
    CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT fk_product_images_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_documents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    document_type ENUM('datasheet', 'msds', 'quality_cert', 'brochure', 'other') NOT NULL DEFAULT 'datasheet',
    title VARCHAR(200) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_product_documents_product (product_id),
    CONSTRAINT fk_product_documents_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS packaging_rules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    pack_unit_name VARCHAR(60) NOT NULL COMMENT 'e.g., Box, Carton, Bag',
    units_per_pack INT UNSIGNED NOT NULL DEFAULT 1,
    packs_per_carton INT UNSIGNED NULL DEFAULT NULL,
    gross_weight_kg DECIMAL(10,3) NULL DEFAULT NULL,
    dimensions_cm VARCHAR(60) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_packaging_rules_product (product_id),
    CONSTRAINT fk_packaging_rules_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT fk_packaging_rules_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. WHOLESALE PRICING, TIERS, CONTRACTS & MOQ
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS wholesale_prices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    business_id BIGINT UNSIGNED NOT NULL,
    base_price DECIMAL(12,2) NOT NULL,
    mrp DECIMAL(12,2) NULL DEFAULT NULL,
    gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    tax_inclusive TINYINT(1) NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'INR',
    effective_from DATE NULL DEFAULT NULL,
    effective_to DATE NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_wholesale_prices_product (product_id, variant_id, is_active),
    KEY idx_wholesale_prices_business (business_id),
    CONSTRAINT fk_wholesale_prices_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT fk_wholesale_prices_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE,
    CONSTRAINT fk_wholesale_prices_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS price_tiers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    wholesale_price_id BIGINT UNSIGNED NOT NULL,
    min_qty INT UNSIGNED NOT NULL,
    max_qty INT UNSIGNED NULL DEFAULT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    discount_percent DECIMAL(5,2) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_price_tiers_wp (wholesale_price_id, min_qty),
    CONSTRAINT fk_price_tiers_wp FOREIGN KEY (wholesale_price_id) REFERENCES wholesale_prices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contract_prices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    buyer_business_id BIGINT UNSIGNED NOT NULL,
    seller_business_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    contracted_price DECIMAL(12,2) NOT NULL,
    min_committed_qty INT UNSIGNED NOT NULL DEFAULT 1,
    valid_from DATE NOT NULL,
    valid_to DATE NOT NULL,
    status ENUM('draft', 'active', 'expired', 'terminated') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_contract_prices_lookup (buyer_business_id, seller_business_id, product_id, status),
    CONSTRAINT fk_contract_prices_buyer FOREIGN KEY (buyer_business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_prices_seller FOREIGN KEY (seller_business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_prices_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_prices_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS minimum_order_rules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    business_id BIGINT UNSIGNED NOT NULL,
    min_order_qty INT UNSIGNED NOT NULL DEFAULT 1,
    qty_step INT UNSIGNED NOT NULL DEFAULT 1,
    min_order_value DECIMAL(12,2) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_moq_rules_product (product_id, variant_id, is_active),
    CONSTRAINT fk_moq_rules_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT fk_moq_rules_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE,
    CONSTRAINT fk_moq_rules_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. WAREHOUSES & INVENTORY MANAGEMENT
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS warehouses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    code VARCHAR(40) NOT NULL,
    address_line1 VARCHAR(255) NOT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NOT NULL,
    pincode VARCHAR(10) NOT NULL,
    contact_name VARCHAR(120) NULL DEFAULT NULL,
    contact_phone VARCHAR(20) NULL DEFAULT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_warehouses_business_code (business_id, code),
    KEY idx_warehouses_pincode (pincode),
    CONSTRAINT fk_warehouses_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    warehouse_id BIGINT UNSIGNED NOT NULL,
    business_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    sku VARCHAR(80) NOT NULL,
    qty_on_hand INT NOT NULL DEFAULT 0,
    qty_reserved INT NOT NULL DEFAULT 0,
    reorder_level INT NOT NULL DEFAULT 10,
    batch_number VARCHAR(60) NULL DEFAULT NULL,
    expiry_date DATE NULL DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_inventory_wh_prod (warehouse_id, product_id, variant_id),
    KEY idx_inventory_business (business_id),
    KEY idx_inventory_sku (sku),
    CONSTRAINT fk_inventory_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    inventory_id BIGINT UNSIGNED NOT NULL,
    warehouse_id BIGINT UNSIGNED NOT NULL,
    business_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    movement_type ENUM('opening', 'purchase_in', 'sale_out', 'adjustment_in', 'adjustment_out', 'return_in', 'transfer_in', 'transfer_out', 'damaged') NOT NULL,
    qty_change INT NOT NULL,
    balance_after INT NOT NULL,
    reference_type VARCHAR(50) NULL DEFAULT NULL,
    reference_id BIGINT UNSIGNED NULL DEFAULT NULL,
    reason VARCHAR(300) NULL DEFAULT NULL,
    created_by BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_stock_movements_inv (inventory_id),
    KEY idx_stock_movements_wh_prod (warehouse_id, product_id),
    KEY idx_stock_movements_created (created_at),
    CONSTRAINT fk_stock_movements_inventory FOREIGN KEY (inventory_id) REFERENCES inventory (id) ON DELETE CASCADE,
    CONSTRAINT fk_stock_movements_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
    CONSTRAINT fk_stock_movements_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_stock_movements_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT fk_stock_movements_actor FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_reservations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    inventory_id BIGINT UNSIGNED NOT NULL,
    warehouse_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    qty_reserved INT UNSIGNED NOT NULL,
    reference_type VARCHAR(50) NOT NULL COMMENT 'e.g., purchase_order, quotation',
    reference_id BIGINT UNSIGNED NOT NULL,
    status ENUM('active', 'fulfilled', 'released', 'expired') NOT NULL DEFAULT 'active',
    expires_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_stock_reservations_inv (inventory_id, status),
    KEY idx_stock_reservations_ref (reference_type, reference_id),
    CONSTRAINT fk_stock_reservations_inventory FOREIGN KEY (inventory_id) REFERENCES inventory (id) ON DELETE CASCADE,
    CONSTRAINT fk_stock_reservations_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE CASCADE,
    CONSTRAINT fk_stock_reservations_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. RFQ, QUOTATIONS & PURCHASE ORDERS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS rfqs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rfq_number VARCHAR(50) NOT NULL,
    buyer_business_id BIGINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    delivery_address_id BIGINT UNSIGNED NULL DEFAULT NULL,
    required_by_date DATE NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    status ENUM('draft', 'open', 'closed', 'awarded', 'cancelled') NOT NULL DEFAULT 'open',
    expires_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_rfqs_number (rfq_number),
    KEY idx_rfqs_buyer (buyer_business_id, status),
    CONSTRAINT fk_rfqs_buyer FOREIGN KEY (buyer_business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_rfqs_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_rfqs_address FOREIGN KEY (delivery_address_id) REFERENCES business_addresses (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rfq_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rfq_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NULL DEFAULT NULL,
    category_id BIGINT UNSIGNED NULL DEFAULT NULL,
    item_name VARCHAR(200) NOT NULL,
    specifications TEXT NULL DEFAULT NULL,
    requested_qty INT UNSIGNED NOT NULL,
    unit_id BIGINT UNSIGNED NULL DEFAULT NULL,
    target_unit_price DECIMAL(12,2) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rfq_items_rfq (rfq_id),
    CONSTRAINT fk_rfq_items_rfq FOREIGN KEY (rfq_id) REFERENCES rfqs (id) ON DELETE CASCADE,
    CONSTRAINT fk_rfq_items_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
    CONSTRAINT fk_rfq_items_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL,
    CONSTRAINT fk_rfq_items_unit FOREIGN KEY (unit_id) REFERENCES product_units (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rfq_suppliers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rfq_id BIGINT UNSIGNED NOT NULL,
    supplier_business_id BIGINT UNSIGNED NOT NULL,
    invited_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('invited', 'viewed', 'quoted', 'declined') NOT NULL DEFAULT 'invited',
    PRIMARY KEY (id),
    UNIQUE KEY uk_rfq_suppliers_pair (rfq_id, supplier_business_id),
    CONSTRAINT fk_rfq_suppliers_rfq FOREIGN KEY (rfq_id) REFERENCES rfqs (id) ON DELETE CASCADE,
    CONSTRAINT fk_rfq_suppliers_supplier FOREIGN KEY (supplier_business_id) REFERENCES business_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quotations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    quotation_number VARCHAR(50) NOT NULL,
    rfq_id BIGINT UNSIGNED NULL DEFAULT NULL,
    seller_business_id BIGINT UNSIGNED NOT NULL,
    buyer_business_id BIGINT UNSIGNED NOT NULL,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    gst_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    shipping_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    valid_until DATE NULL DEFAULT NULL,
    payment_terms VARCHAR(150) NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    status ENUM('draft', 'submitted', 'accepted', 'rejected', 'expired') NOT NULL DEFAULT 'submitted',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_quotations_number (quotation_number),
    KEY idx_quotations_rfq (rfq_id),
    KEY idx_quotations_seller (seller_business_id),
    KEY idx_quotations_buyer (buyer_business_id),
    CONSTRAINT fk_quotations_rfq FOREIGN KEY (rfq_id) REFERENCES rfqs (id) ON DELETE SET NULL,
    CONSTRAINT fk_quotations_seller FOREIGN KEY (seller_business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_quotations_buyer FOREIGN KEY (buyer_business_id) REFERENCES business_profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quotation_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    quotation_id BIGINT UNSIGNED NOT NULL,
    rfq_item_id BIGINT UNSIGNED NULL DEFAULT NULL,
    product_id BIGINT UNSIGNED NULL DEFAULT NULL,
    item_name VARCHAR(200) NOT NULL,
    qty INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    gst_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(14,2) NOT NULL,
    lead_time_days INT UNSIGNED NOT NULL DEFAULT 2,
    PRIMARY KEY (id),
    KEY idx_quotation_items_quote (quotation_id),
    CONSTRAINT fk_quotation_items_quote FOREIGN KEY (quotation_id) REFERENCES quotations (id) ON DELETE CASCADE,
    CONSTRAINT fk_quotation_items_rfq_item FOREIGN KEY (rfq_item_id) REFERENCES rfq_items (id) ON DELETE SET NULL,
    CONSTRAINT fk_quotation_items_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    po_number VARCHAR(50) NOT NULL,
    buyer_business_id BIGINT UNSIGNED NOT NULL,
    seller_business_id BIGINT UNSIGNED NOT NULL,
    quotation_id BIGINT UNSIGNED NULL DEFAULT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    billing_address_id BIGINT UNSIGNED NULL DEFAULT NULL,
    shipping_address_id BIGINT UNSIGNED NULL DEFAULT NULL,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    gst_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    shipping_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    payment_mode ENUM('prepaid', 'credit_net_15', 'credit_net_30', 'credit_net_45', 'cod') NOT NULL DEFAULT 'prepaid',
    status ENUM('draft', 'submitted', 'pending_approval', 'approved', 'accepted', 'confirmed', 'processing', 'partially_shipped', 'partially_fulfilled', 'shipped', 'dispatched', 'delivered', 'completed', 'rejected', 'cancelled', 'on_hold', 'disputed', 'returned') NOT NULL DEFAULT 'submitted',
    expected_delivery_date DATE NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_purchase_orders_number (po_number),
    KEY idx_purchase_orders_buyer (buyer_business_id, status),
    KEY idx_purchase_orders_seller (seller_business_id, status),
    CONSTRAINT fk_po_buyer FOREIGN KEY (buyer_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_po_seller FOREIGN KEY (seller_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_po_quotation FOREIGN KEY (quotation_id) REFERENCES quotations (id) ON DELETE SET NULL,
    CONSTRAINT fk_po_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_po_billing_addr FOREIGN KEY (billing_address_id) REFERENCES business_addresses (id) ON DELETE SET NULL,
    CONSTRAINT fk_po_shipping_addr FOREIGN KEY (shipping_address_id) REFERENCES business_addresses (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL DEFAULT NULL,
    sku VARCHAR(80) NOT NULL,
    product_name VARCHAR(255) NOT NULL,
    hsn_code VARCHAR(16) NULL DEFAULT NULL,
    qty INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    gst_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_po_items_po (purchase_order_id),
    CONSTRAINT fk_po_items_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_po_items_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT,
    CONSTRAINT fk_po_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_approvals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    approver_user_id BIGINT UNSIGNED NOT NULL,
    approval_level TINYINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    comments VARCHAR(500) NULL DEFAULT NULL,
    acted_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_purchase_approvals_po (purchase_order_id),
    CONSTRAINT fk_purchase_approvals_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_purchase_approvals_user FOREIGN KEY (approver_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. LOGISTICS, SHIPMENTS, GRN & DELIVERY PARTNERS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS delivery_partners (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    business_id BIGINT UNSIGNED NULL DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    partner_type ENUM('own_fleet', 'third_party_courier', 'local_transporter') NOT NULL DEFAULT 'local_transporter',
    phone VARCHAR(20) NOT NULL,
    vehicle_number VARCHAR(30) NULL DEFAULT NULL,
    service_pincodes JSON NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_delivery_partners_active (is_active),
    CONSTRAINT fk_delivery_partners_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_delivery_partners_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shipments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shipment_number VARCHAR(50) NOT NULL,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    warehouse_id BIGINT UNSIGNED NULL DEFAULT NULL,
    tracking_number VARCHAR(100) NULL DEFAULT NULL,
    carrier_name VARCHAR(120) NULL DEFAULT NULL,
    eway_bill_number VARCHAR(40) NULL DEFAULT NULL,
    status ENUM('packed', 'dispatched', 'in_transit', 'out_for_delivery', 'delivered', 'failed', 'returned') NOT NULL DEFAULT 'packed',
    dispatched_at TIMESTAMP NULL DEFAULT NULL,
    delivered_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_shipments_number (shipment_number),
    KEY idx_shipments_po (purchase_order_id),
    CONSTRAINT fk_shipments_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_shipments_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shipment_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shipment_id BIGINT UNSIGNED NOT NULL,
    purchase_order_item_id BIGINT UNSIGNED NOT NULL,
    qty_shipped INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_shipment_items_shipment (shipment_id),
    CONSTRAINT fk_shipment_items_shipment FOREIGN KEY (shipment_id) REFERENCES shipments (id) ON DELETE CASCADE,
    CONSTRAINT fk_shipment_items_po_item FOREIGN KEY (purchase_order_item_id) REFERENCES purchase_order_items (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS delivery_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shipment_id BIGINT UNSIGNED NOT NULL,
    delivery_partner_id BIGINT UNSIGNED NOT NULL,
    status ENUM('assigned', 'accepted', 'picked_up', 'delivered', 'cancelled') NOT NULL DEFAULT 'assigned',
    proof_of_delivery_path VARCHAR(500) NULL DEFAULT NULL,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_delivery_assignments_shipment (shipment_id),
    KEY idx_delivery_assignments_partner (delivery_partner_id),
    CONSTRAINT fk_delivery_assignments_shipment FOREIGN KEY (shipment_id) REFERENCES shipments (id) ON DELETE CASCADE,
    CONSTRAINT fk_delivery_assignments_partner FOREIGN KEY (delivery_partner_id) REFERENCES delivery_partners (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS goods_receipts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    grn_number VARCHAR(50) NOT NULL,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    shipment_id BIGINT UNSIGNED NULL DEFAULT NULL,
    received_by BIGINT UNSIGNED NOT NULL,
    status ENUM('pending_inspection', 'accepted', 'partially_accepted', 'rejected') NOT NULL DEFAULT 'accepted',
    remarks TEXT NULL DEFAULT NULL,
    received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_goods_receipts_number (grn_number),
    KEY idx_goods_receipts_po (purchase_order_id),
    CONSTRAINT fk_grn_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_grn_shipment FOREIGN KEY (shipment_id) REFERENCES shipments (id) ON DELETE SET NULL,
    CONSTRAINT fk_grn_receiver FOREIGN KEY (received_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. INVOICING, PAYMENTS, CREDIT LEDGER, REFUNDS & SETTLEMENTS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS invoices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_number VARCHAR(50) NOT NULL,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    seller_business_id BIGINT UNSIGNED NOT NULL,
    buyer_business_id BIGINT UNSIGNED NOT NULL,
    invoice_date DATE NOT NULL,
    due_date DATE NULL DEFAULT NULL,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    cgst_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    sgst_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    igst_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    pdf_path VARCHAR(500) NULL DEFAULT NULL,
    status ENUM('draft', 'issued', 'partially_paid', 'paid', 'overdue', 'cancelled') NOT NULL DEFAULT 'issued',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_invoices_number (invoice_number),
    KEY idx_invoices_po (purchase_order_id),
    KEY idx_invoices_buyer (buyer_business_id, status),
    KEY idx_invoices_seller (seller_business_id, status),
    CONSTRAINT fk_invoices_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE RESTRICT,
    CONSTRAINT fk_invoices_seller FOREIGN KEY (seller_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_invoices_buyer FOREIGN KEY (buyer_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NULL DEFAULT NULL,
    description VARCHAR(255) NOT NULL,
    hsn_code VARCHAR(16) NULL DEFAULT NULL,
    qty INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_invoice_items_invoice (invoice_id),
    CONSTRAINT fk_invoice_items_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE CASCADE,
    CONSTRAINT fk_invoice_items_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_number VARCHAR(50) NOT NULL,
    invoice_id BIGINT UNSIGNED NULL DEFAULT NULL,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    payer_business_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'INR',
    payment_method ENUM('upi', 'neft_rtgs', 'netbanking', 'card', 'credit_line', 'cash_on_delivery') NOT NULL,
    status ENUM('pending', 'authorized', 'captured', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    paid_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_payments_number (payment_number),
    KEY idx_payments_po (purchase_order_id),
    KEY idx_payments_invoice (invoice_id),
    CONSTRAINT fk_payments_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_payer FOREIGN KEY (payer_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_id BIGINT UNSIGNED NOT NULL,
    gateway_name VARCHAR(50) NOT NULL,
    gateway_order_id VARCHAR(120) NULL DEFAULT NULL,
    gateway_payment_id VARCHAR(120) NULL DEFAULT NULL,
    gateway_signature VARCHAR(255) NULL DEFAULT NULL,
    amount DECIMAL(14,2) NOT NULL,
    status ENUM('initiated', 'success', 'failed') NOT NULL DEFAULT 'initiated',
    raw_response JSON NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_payment_transactions_payment (payment_id),
    KEY idx_payment_transactions_gw (gateway_payment_id),
    CONSTRAINT fk_payment_transactions_payment FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS credit_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_id BIGINT UNSIGNED NOT NULL,
    credit_limit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    available_credit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    payment_terms_days INT UNSIGNED NOT NULL DEFAULT 15,
    status ENUM('active', 'frozen', 'closed') NOT NULL DEFAULT 'active',
    approved_by BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_credit_accounts_business (business_id),
    CONSTRAINT fk_credit_accounts_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_credit_accounts_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS credit_ledger (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    credit_account_id BIGINT UNSIGNED NOT NULL,
    entry_type ENUM('debit', 'credit', 'limit_adjustment', 'penalty') NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    balance_after DECIMAL(14,2) NOT NULL,
    reference_type VARCHAR(50) NULL DEFAULT NULL,
    reference_id BIGINT UNSIGNED NULL DEFAULT NULL,
    remarks VARCHAR(300) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_credit_ledger_account (credit_account_id, created_at),
    CONSTRAINT fk_credit_ledger_account FOREIGN KEY (credit_account_id) REFERENCES credit_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS refunds (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    refund_number VARCHAR(50) NOT NULL,
    payment_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    status ENUM('requested', 'approved', 'processed', 'rejected') NOT NULL DEFAULT 'requested',
    processed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_refunds_number (refund_number),
    KEY idx_refunds_payment (payment_id),
    CONSTRAINT fk_refunds_payment FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seller_settlements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    settlement_number VARCHAR(50) NOT NULL,
    seller_business_id BIGINT UNSIGNED NOT NULL,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    gross_amount DECIMAL(14,2) NOT NULL,
    platform_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tds_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    net_payout DECIMAL(14,2) NOT NULL,
    utr_number VARCHAR(80) NULL DEFAULT NULL,
    status ENUM('pending', 'scheduled', 'paid', 'on_hold') NOT NULL DEFAULT 'pending',
    settled_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_seller_settlements_number (settlement_number),
    KEY idx_seller_settlements_seller (seller_business_id, status),
    CONSTRAINT fk_seller_settlements_seller FOREIGN KEY (seller_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_seller_settlements_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. RETURNS, DISPUTES, NOTIFICATIONS, SUPPORT & AUDIT LOGS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS returns (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    return_number VARCHAR(50) NOT NULL,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    buyer_business_id BIGINT UNSIGNED NOT NULL,
    seller_business_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(500) NOT NULL,
    status ENUM('requested', 'approved', 'pickup_scheduled', 'received', 'refunded', 'rejected') NOT NULL DEFAULT 'requested',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_returns_number (return_number),
    KEY idx_returns_po (purchase_order_id),
    CONSTRAINT fk_returns_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE RESTRICT,
    CONSTRAINT fk_returns_buyer FOREIGN KEY (buyer_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_returns_seller FOREIGN KEY (seller_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS disputes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    dispute_number VARCHAR(50) NOT NULL,
    purchase_order_id BIGINT UNSIGNED NOT NULL,
    raised_by_business_id BIGINT UNSIGNED NOT NULL,
    against_business_id BIGINT UNSIGNED NOT NULL,
    category ENUM('quality', 'short_delivery', 'damaged', 'pricing', 'delayed_dispatch', 'other') NOT NULL DEFAULT 'other',
    description TEXT NOT NULL,
    status ENUM('open', 'under_review', 'resolved', 'escalated', 'closed') NOT NULL DEFAULT 'open',
    resolution_notes TEXT NULL DEFAULT NULL,
    resolved_by BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_disputes_number (dispute_number),
    KEY idx_disputes_po (purchase_order_id),
    CONSTRAINT fk_disputes_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON DELETE RESTRICT,
    CONSTRAINT fk_disputes_raised_by FOREIGN KEY (raised_by_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_disputes_against FOREIGN KEY (against_business_id) REFERENCES business_profiles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_disputes_resolver FOREIGN KEY (resolved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    channel ENUM('in_app', 'email', 'sms', 'whatsapp') NOT NULL DEFAULT 'in_app',
    title VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    reference_type VARCHAR(50) NULL DEFAULT NULL,
    reference_id BIGINT UNSIGNED NULL DEFAULT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_user_read (user_id, is_read),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS support_tickets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_number VARCHAR(50) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    business_id BIGINT UNSIGNED NULL DEFAULT NULL,
    subject VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
    status ENUM('open', 'in_progress', 'waiting_customer', 'resolved', 'closed') NOT NULL DEFAULT 'open',
    assigned_to BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_support_tickets_number (ticket_number),
    KEY idx_support_tickets_user (user_id, status),
    CONSTRAINT fk_support_tickets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_support_tickets_business FOREIGN KEY (business_id) REFERENCES business_profiles (id) ON DELETE SET NULL,
    CONSTRAINT fk_support_tickets_assignee FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    business_id BIGINT UNSIGNED NULL DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id BIGINT UNSIGNED NULL DEFAULT NULL,
    old_values JSON NULL DEFAULT NULL,
    new_values JSON NULL DEFAULT NULL,
    ip_address VARCHAR(45) NULL DEFAULT NULL,
    user_agent VARCHAR(500) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_logs_entity (entity_type, entity_id),
    KEY idx_audit_logs_user (user_id),
    KEY idx_audit_logs_business (business_id),
    KEY idx_audit_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sponsored_campaigns (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    seller_business_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NULL DEFAULT NULL,
    category_id BIGINT UNSIGNED NULL DEFAULT NULL,
    campaign_name VARCHAR(200) NOT NULL,
    placement ENUM('catalogue_top', 'category_banner', 'search_featured') NOT NULL DEFAULT 'catalogue_top',
    budget DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    spend DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    impressions BIGINT UNSIGNED NOT NULL DEFAULT 0,
    clicks BIGINT UNSIGNED NOT NULL DEFAULT 0,
    leads BIGINT UNSIGNED NOT NULL DEFAULT 0,
    rfq_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    orders_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('draft', 'active', 'paused', 'completed', 'cancelled') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_sponsored_campaigns_seller (seller_business_id, status),
    KEY idx_sponsored_campaigns_dates (status, start_date, end_date),
    CONSTRAINT fk_sponsored_campaigns_seller FOREIGN KEY (seller_business_id) REFERENCES business_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_sponsored_campaigns_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
    CONSTRAINT fk_sponsored_campaigns_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
