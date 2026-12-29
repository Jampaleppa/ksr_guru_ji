-- ============================================================================
-- Stage 11: AI Business Operations & Management Migration
-- Migration: 011_stage11_business_operations.sql
--
-- PURPOSE:
-- Marketplace operations, inventory snapshots, order fulfilment, delivery
-- coordination, COD/UPI reconciliation visibility, and seller settlement reporting.
--
-- SECURITY & COMPLIANCE:
-- - Applied only to separate AI staging database.
-- - No raw bank account credentials, UPI PINs, OTPs, Aadhaar, or PAN data stored.
-- - External references are hashed/tokenised.
-- - Financial status requires bank/acquirer confirmation or authorised reconciliation.
-- ============================================================================

-- 1. Seller inventory snapshots & reserved quantity tracking
CREATE TABLE IF NOT EXISTS `ops_inventory_snapshots` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `seller_hash` VARCHAR(64) NOT NULL COMMENT 'Opaque hash of seller identity',
    `sku` VARCHAR(64) NOT NULL,
    `product_name` VARCHAR(255) NOT NULL,
    `category` VARCHAR(64) NOT NULL,
    `available_quantity` INT NOT NULL DEFAULT 0,
    `reserved_quantity` INT NOT NULL DEFAULT 0,
    `low_stock_threshold` INT NOT NULL DEFAULT 5,
    `is_low_stock` TINYINT(1) GENERATED ALWAYS AS (available_quantity <= low_stock_threshold) STORED,
    `is_stale` TINYINT(1) NOT NULL DEFAULT 0,
    `last_revalidated_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_seller_sku` (`seller_hash`, `sku`),
    INDEX `idx_low_stock` (`is_low_stock`, `category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Order fulfilment task queue & exception capture
CREATE TABLE IF NOT EXISTS `ops_fulfilment_tasks` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_hash` VARCHAR(64) NOT NULL COMMENT 'Opaque reference to marketplace order',
    `seller_hash` VARCHAR(64) NOT NULL,
    `state` ENUM(
        'created',
        'stock_revalidated',
        'seller_accepted',
        'preparing',
        'ready_for_pickup',
        'delivery_assigned',
        'picked_up',
        'delivered',
        'exception_raised',
        'cancelled'
    ) NOT NULL DEFAULT 'created',
    `items_count` INT UNSIGNED NOT NULL DEFAULT 1,
    `exception_code` VARCHAR(64) NULL COMMENT 'e.g. OUT_OF_STOCK, SELLER_TIMEOUT, ADDRESS_UNREACHABLE',
    `exception_notes` TEXT NULL,
    `authorised_by` VARCHAR(64) NULL COMMENT 'Service or operator hash that authorised state transition',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_order_seller` (`order_hash`, `seller_hash`),
    INDEX `idx_state` (`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Delivery assignments & confirmation tracking
CREATE TABLE IF NOT EXISTS `ops_delivery_assignments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_hash` VARCHAR(64) NOT NULL,
    `rider_hash` VARCHAR(64) NOT NULL COMMENT 'Opaque reference to rider or delivery fleet partner',
    `pickup_hub_hash` VARCHAR(64) NOT NULL,
    `status` ENUM('assigned', 'accepted', 'arrived_pickup', 'picked_up', 'in_transit', 'delivered', 'failed', 'returned') NOT NULL DEFAULT 'assigned',
    `trusted_delivery_ref` VARCHAR(128) NULL COMMENT 'External partner confirmation or encrypted proof token',
    `failed_reason` VARCHAR(128) NULL,
    `picked_up_at` DATETIME NULL,
    `delivered_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_order_hash` (`order_hash`),
    INDEX `idx_rider_status` (`rider_hash`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Payment reconciliation evidence (UPI, COD, Bank Transfer)
CREATE TABLE IF NOT EXISTS `ops_payment_reconciliations` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_hash` VARCHAR(64) NOT NULL,
    `payment_method` ENUM('UPI', 'COD', 'BANK_TRANSFER') NOT NULL,
    `expected_amount_cents` BIGINT NOT NULL,
    `reconciled_amount_cents` BIGINT NULL,
    `reconciliation_state` ENUM('pending', 'matched', 'disputed', 'reversed', 'refunded') NOT NULL DEFAULT 'pending',
    `bank_confirmation_ref` VARCHAR(128) NULL COMMENT 'Authoritative acquirer settlement ID or bank reference',
    `cod_handover_verified_by` VARCHAR(64) NULL COMMENT 'Finance reviewer operator hash for COD verification',
    `dispute_reason` VARCHAR(255) NULL,
    `reconciled_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_order_recon` (`order_hash`),
    INDEX `idx_state_method` (`reconciliation_state`, `payment_method`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Seller settlement batches (Maker-Checker approved)
CREATE TABLE IF NOT EXISTS `ops_seller_settlement_batches` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `batch_ref` VARCHAR(64) NOT NULL UNIQUE,
    `seller_hash` VARCHAR(64) NOT NULL,
    `period_start` DATE NOT NULL,
    `period_end` DATE NOT NULL,
    `gross_sales_cents` BIGINT NOT NULL DEFAULT 0,
    `deductions_cents` BIGINT NOT NULL DEFAULT 0,
    `net_settlement_cents` BIGINT NOT NULL DEFAULT 0,
    `status` ENUM('draft', 'reviewed', 'approved', 'paid', 'rejected') NOT NULL DEFAULT 'draft',
    `maker_hash` VARCHAR(64) NULL COMMENT 'Operator who drafted the batch',
    `checker_hash` VARCHAR(64) NULL COMMENT 'Independent operator who approved the batch',
    `paid_reference_hash` VARCHAR(128) NULL COMMENT 'Hashed bank payout reference',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_seller_batch` (`seller_hash`, `status`),
    INDEX `idx_period` (`period_start`, `period_end`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Daily operations metrics reporting snapshots
CREATE TABLE IF NOT EXISTS `ops_daily_metrics` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `metric_date` DATE NOT NULL,
    `metric_name` VARCHAR(64) NOT NULL,
    `metric_value` DECIMAL(14, 4) NOT NULL,
    `dimensions_json` JSON NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_date_metric` (`metric_date`, `metric_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
