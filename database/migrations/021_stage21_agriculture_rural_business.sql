-- ============================================================================
-- Stage 21 — Agriculture, Farmers & Rural Business Centre (Staging Only)
-- Migration: 021_stage21_agriculture_rural_business.sql
--
-- PURPOSE:
-- Farmer profile references and verification workflow.
-- Crop/season record foundation.
-- Agricultural input, produce, equipment-rental and farm-service listing model.
-- Buyer trade requests and wholesale enquiries.
-- Source registry for weather, market-price, scheme and crop-advisory information.
-- Farm-service requests and Kannada/English assistance design.
--
-- SECURITY & COMPLIANCE:
-- - Keep direct identifiers and contact details out of these new operational tables;
--   use opaque references and approved secure identity/contact systems.
-- - Capture purpose-specific consent before using farmer profile information
--   or contacting a farmer.
-- - Review and verify sellers/listings before publication. Do not claim seller or
--   product verification until evidence is checked.
-- - No payment collection, wallet movement, automatic purchase, booking,
--   government application or outbound messaging is implemented by this stage.
-- - Trade requests are enquiries, not confirmed orders or contracts.
--
-- STAGING ONLY — Do not apply to the KSR GURU JI production website,
-- production database, payment settings, seller settings, QR codes or
-- customer records without a separately reviewed change and explicit approval.
-- MySQL migrations require a dedicated staging database and were not executed
-- as part of this documentation update.
-- ============================================================================

-- ── Farmer profile references (opaque, no direct identifiers) ───────────────

CREATE TABLE IF NOT EXISTS `agri_farmer_profiles` (
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `farmer_reference`  VARCHAR(64)     NOT NULL COMMENT 'Opaque SHA-256 reference to farmer identity',
    `consent_reference` VARCHAR(64)     NOT NULL COMMENT 'Purpose-specific consent reference',
    `district`          VARCHAR(128)    DEFAULT NULL,
    `farm_size_acres`   DECIMAL(6,2)    DEFAULT NULL COMMENT 'Farm size in acres',
    `primary_crop`      VARCHAR(128)    DEFAULT NULL,
    `language_pref`     VARCHAR(16)     NOT NULL DEFAULT 'en+kn',
    `status`            VARCHAR(32)     NOT NULL DEFAULT 'pending_verification',
    `reviewed_by`       VARCHAR(64)     DEFAULT NULL,
    `reviewed_at`       DATETIME        DEFAULT NULL,
    `created_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_farmer_reference` (`farmer_reference`),
    KEY `idx_farmer_status` (`status`),
    KEY `idx_farmer_district` (`district`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Crop & season records ───────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `agri_crop_seasons` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `season_name`     VARCHAR(128)    NOT NULL,
    `crop_type`       VARCHAR(128)    NOT NULL,
    `district`        VARCHAR(128)    DEFAULT NULL,
    `planting_from`   DATE            DEFAULT NULL,
    `planting_to`     DATE            DEFAULT NULL,
    `harvest_from`    DATE            DEFAULT NULL,
    `harvest_to`      DATE            DEFAULT NULL,
    `source_title`    VARCHAR(255)    DEFAULT NULL,
    `source_url`      VARCHAR(500)    DEFAULT NULL,
    `verified_at`     DATETIME        DEFAULT NULL,
    `review_expires_at` DATE          DEFAULT NULL,
    `status`          VARCHAR(32)     NOT NULL DEFAULT 'source_listed',
    `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_crop_season_district` (`season_name`, `crop_type`, `district`),
    KEY `idx_crop_status` (`status`),
    KEY `idx_crop_district` (`district`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Agricultural listings: inputs, produce, equipment rental, farm services ─

CREATE TABLE IF NOT EXISTS `agri_listings` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `seller_reference` VARCHAR(64)    NOT NULL COMMENT 'Opaque seller reference',
    `category`        VARCHAR(64)    NOT NULL COMMENT 'input | produce | equipment-rental | farm-service',
    `title`           VARCHAR(255)   NOT NULL,
    `description`     TEXT           DEFAULT NULL,
    `unit`            VARCHAR(32)    DEFAULT NULL COMMENT 'kg | litre | acre | hour | day | piece',
    `price`           DECIMAL(12,2)  DEFAULT NULL,
    `currency`        CHAR(3)        NOT NULL DEFAULT 'INR',
    `district`        VARCHAR(128)   DEFAULT NULL,
    `availability`    VARCHAR(64)    DEFAULT NULL,
    `status`          VARCHAR(32)    NOT NULL DEFAULT 'pending_approval',
    `approved_by`     VARCHAR(64)    DEFAULT NULL,
    `approved_at`     DATETIME       DEFAULT NULL,
    `source_verified` TINYINT(1)     NOT NULL DEFAULT 0,
    `created_at`      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_listing_category` (`category`),
    KEY `idx_listing_status` (`status`),
    KEY `idx_listing_district` (`district`),
    KEY `idx_listing_seller` (`seller_reference`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Buyer trade requests & wholesale enquiries ─────────────────────────────

CREATE TABLE IF NOT EXISTS `agri_trade_requests` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `buyer_reference`  VARCHAR(64)    NOT NULL COMMENT 'Opaque buyer reference',
    `listing_id`       BIGINT UNSIGNED DEFAULT NULL,
    `category`         VARCHAR(64)    NOT NULL,
    `quantity_needed`  VARCHAR(64)    DEFAULT NULL,
    `budget_max`       DECIMAL(12,2)  DEFAULT NULL,
    `currency`         CHAR(3)        NOT NULL DEFAULT 'INR',
    `district`         VARCHAR(128)   DEFAULT NULL,
    `contact_preference` VARCHAR(32) DEFAULT NULL,
    `message`          TEXT           DEFAULT NULL,
    `status`           VARCHAR(32)    NOT NULL DEFAULT 'open',
    `responded_by`     VARCHAR(64)    DEFAULT NULL,
    `responded_at`     DATETIME       DEFAULT NULL,
    `created_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_trade_status` (`status`),
    KEY `idx_trade_category` (`category`),
    KEY `idx_trade_listing` (`listing_id`),
    CONSTRAINT `fk_trade_listing` FOREIGN KEY (`listing_id`) REFERENCES `agri_listings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── External source registry: weather, market price, scheme, advisory ───────

CREATE TABLE IF NOT EXISTS `agri_source_registry` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `source_type`      VARCHAR(64)    NOT NULL COMMENT 'weather | market-price | scheme | advisory',
    `source_title`     VARCHAR(255)   NOT NULL,
    `official_url`     VARCHAR(500)   NOT NULL,
    `jurisdiction`     VARCHAR(128)   NOT NULL COMMENT 'Central | Karnataka | District',
    `location_coverage` VARCHAR(255)  DEFAULT NULL,
    `source_verified_at` DATETIME    DEFAULT NULL,
    `review_expires_at` DATETIME     DEFAULT NULL,
    `data_freshness`   VARCHAR(64)    DEFAULT NULL,
    `status`           VARCHAR(32)    NOT NULL DEFAULT 'pending_review',
    `reviewer_notes`   TEXT           DEFAULT NULL,
    `created_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_source_url` (`official_url`),
    KEY `idx_source_type` (`source_type`),
    KEY `idx_source_status` (`status`),
    KEY `idx_source_jurisdiction` (`jurisdiction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Feature flag (disabled by default — staging only) ───────────────────────

CREATE TABLE IF NOT EXISTS `ai_feature_flags` (
    `flag_name` VARCHAR(128) NOT NULL,
    `enabled`   TINYINT(1)   NOT NULL DEFAULT 0,
    `description` VARCHAR(255) DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`flag_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('agriculture_rural_business', 0, 'Stage 21 Agriculture Farmers Rural Business Centre — disabled until staging review and explicit approval')
ON DUPLICATE KEY UPDATE
    `description` = VALUES(`description`),
    `updated_at`  = CURRENT_TIMESTAMP;

-- ============================================================================
-- END OF STAGE 21 MIGRATION
-- ============================================================================
