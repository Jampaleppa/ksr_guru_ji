-- ============================================================================
-- Stage 9 — Local Business, Agriculture & Community Services (Staging Only)
-- ============================================================================
-- Version: 0.9.0
-- Date: 29 December 2026
--
-- STAGING ONLY — Do not apply to the KSR GURU JI production website,
-- production database, payment settings, seller settings, QR codes or
-- customer records without a separately reviewed change and explicit approval.
-- MySQL migrations require a dedicated staging database and were not executed
-- as part of this documentation update.
--
-- Deploy the updated package separately from the existing marketplace.
-- Web root must be public/ only.
-- Use the separate KSR AI staging MySQL database from previous stages.
-- Apply migrations 001 through 008, then this migration.
--
-- Seed statements are included and are idempotent using uq_local_service_name_city.
-- Set LOCAL_SERVICES_ENABLED=false and LOCAL_SERVICE_REQUESTS_ENABLED=false
-- until staging review and explicit approval.
-- ============================================================================

-- ── Local service directory (agriculture, veterinary, dairy, electrician,
--    plumber, mechanic, repair, employment, community, blood-donation) ───────

CREATE TABLE IF NOT EXISTS `local_service_profiles` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `service_name`      VARCHAR(255) NOT NULL,
    `category`          VARCHAR(64)  NOT NULL DEFAULT 'community',
    `provider_type`     VARCHAR(64)  NOT NULL DEFAULT 'organisation',
    `source_name`       VARCHAR(255) DEFAULT NULL,
    `source_url`        VARCHAR(500) DEFAULT NULL,
    `destination_url`   VARCHAR(500) DEFAULT NULL,
    `address`           TEXT DEFAULT NULL,
    `city`              VARCHAR(128) NOT NULL DEFAULT 'Gadag',
    `district`          VARCHAR(128) DEFAULT NULL,
    `pincode`           VARCHAR(16)  DEFAULT NULL,
    `latitude`          DECIMAL(10,7) DEFAULT NULL,
    `longitude`         DECIMAL(10,7) DEFAULT NULL,
    `phone`             VARCHAR(32)  DEFAULT NULL,
    `email`             VARCHAR(191) DEFAULT NULL,
    `language`          VARCHAR(32)  DEFAULT 'en+kn',
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'source_listed',
    `review_expires_at` DATE         DEFAULT NULL,
    `reviewer_notes`    TEXT DEFAULT NULL,
    `reviewed_by`       INT UNSIGNED DEFAULT NULL,
    `is_emergency`      TINYINT(1)   NOT NULL DEFAULT 0,
    `operates_24x7`     TINYINT(1)   NOT NULL DEFAULT 0,
    `blood_donation`    TINYINT(1)   NOT NULL DEFAULT 0,
    `verified_contact`  TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_local_service_name_city` (`service_name`, `city`),
    KEY `idx_local_status` (`status`),
    KEY `idx_local_category` (`category`),
    KEY `idx_local_city` (`city`),
    KEY `idx_local_emergency` (`is_emergency`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Customer service requests (enquiries only — not confirmed bookings) ─────

CREATE TABLE IF NOT EXISTS `local_service_requests` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id`        VARCHAR(128) NOT NULL,
    `service_id`        INT UNSIGNED NOT NULL,
    `customer_name`     VARCHAR(128) DEFAULT NULL,
    `customer_phone`    VARCHAR(32)  DEFAULT NULL,
    `customer_email`    VARCHAR(191) DEFAULT NULL,
    `enquiry_type`      VARCHAR(64)  NOT NULL DEFAULT 'general',
    `message`           TEXT DEFAULT NULL,
    `consent_text`      TEXT NOT NULL,
    `consented_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ip_address`        VARCHAR(45)  DEFAULT NULL,
    `user_agent`        VARCHAR(500) DEFAULT NULL,
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'requested',
    `requested_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `reviewed_at`       DATETIME     DEFAULT NULL,
    `reviewer_notes`    TEXT DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_request_session` (`session_id`),
    KEY `idx_request_service` (`service_id`),
    KEY `idx_request_status` (`status`),
    CONSTRAINT `fk_request_service`
        FOREIGN KEY (`service_id`) REFERENCES `local_service_profiles` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Seed: Gadag district local services (idempotent) ─────────────────────────

INSERT INTO `local_service_profiles`
    (`service_name`, `category`, `provider_type`, `source_name`, `source_url`,
     `destination_url`, `address`, `city`, `district`, `pincode`,
     `phone`, `email`, `language`, `status`, `review_expires_at`, `reviewer_notes`,
     `is_emergency`, `operates_24x7`, `blood_donation`, `verified_contact`)
VALUES
    ('District Agriculture Office — Gadag', 'agriculture', 'government', 'Karnataka Raitha Mitra',
     'https://raitamitra.karnataka.gov.in/', NULL,
     'Gadag-Betageri, Gadag District', 'Gadag', 'Gadag', '582101',
     NULL, NULL, 'en+kn', 'source_listed',
     NULL, 'Official source-listed only. Contact withheld until direct verification.',
     0, 0, 0, 0),

    ('District Veterinary Hospital — Gadag', 'veterinary', 'government', 'Karnataka Animal Husbandry & Veterinary Services',
     NULL, NULL,
     'Gadag-Betageri, Gadag District', 'Gadag', 'Gadag', '582101',
     NULL, NULL, 'en+kn', 'source_listed',
     NULL, 'Source-listed only. Phone withheld until KSR verification.',
     0, 0, 0, 0),

    ('District Dairy Cooperative — Gadag', 'dairy', 'cooperative', 'Karnataka Milk Federation',
     NULL, NULL,
     'Gadag-Betageri, Gadag District', 'Gadag', 'Gadag', '582101',
     NULL, NULL, 'en+kn', 'source_listed',
     NULL, 'Source-listed only. Contact withheld until direct verification.',
     0, 0, 0, 0),

    ('District Blood Bank — Gadag', 'blood-donation', 'government', 'Karnataka State Blood Transfusion Council',
     NULL, NULL,
     'Gadag-Betageri, Gadag District', 'Gadag', 'Gadag', '582101',
     NULL, NULL, 'en+kn', 'source_listed',
     NULL, 'Authorised blood-bank contact only after verification. No public donor list.',
     0, 0, 1, 0),

    ('Emergency Response 112 — Gadag', 'community', 'government', 'India Emergency Response Support System',
     'https://erss.mha.gov.in/', 'tel:112',
     'Gadag District', 'Gadag', 'Gadag', '582101',
     '112', NULL, 'en+kn', 'verified',
     DATE_ADD(CURDATE(), INTERVAL 365 DAY),
     'India single emergency number — Police, Fire, Ambulance. Works without SIM.',
     1, 1, 0, 1)

ON DUPLICATE KEY UPDATE
    `category`          = VALUES(`category`),
    `provider_type`     = VALUES(`provider_type`),
    `source_name`       = VALUES(`source_name`),
    `source_url`        = VALUES(`source_url`),
    `destination_url`   = VALUES(`destination_url`),
    `address`           = VALUES(`address`),
    `city`              = VALUES(`city`),
    `district`          = VALUES(`district`),
    `pincode`           = VALUES(`pincode`),
    `phone`             = VALUES(`phone`),
    `email`             = VALUES(`email`),
    `language`          = VALUES(`language`),
    `status`            = VALUES(`status`),
    `review_expires_at` = VALUES(`review_expires_at`),
    `reviewer_notes`    = VALUES(`reviewer_notes`),
    `reviewed_by`       = VALUES(`reviewed_by`),
    `is_emergency`      = VALUES(`is_emergency`),
    `operates_24x7`     = VALUES(`operates_24x7`),
    `blood_donation`    = VALUES(`blood_donation`),
    `verified_contact`  = VALUES(`verified_contact`),
    `updated_at`        = CURRENT_TIMESTAMP;

-- ── Feature flags (disabled by default — staging only) ───────────────────────

CREATE TABLE IF NOT EXISTS `ai_feature_flags` (
    `flag_name` VARCHAR(128) NOT NULL,
    `enabled`   TINYINT(1)   NOT NULL DEFAULT 0,
    `description` VARCHAR(255) DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`flag_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('local_services_enabled', 0, 'Stage 9 Local Business, Agriculture & Community Services Directory — disabled until staging review and explicit approval')
ON DUPLICATE KEY UPDATE
    `description` = VALUES(`description`),
    `updated_at`  = CURRENT_TIMESTAMP;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('local_service_requests_enabled', 0, 'Stage 9 Local Service Customer Request (enquiry) intake — disabled until auth/consent/rate limits tested')
ON DUPLICATE KEY UPDATE
    `description` = VALUES(`description`),
    `updated_at`  = CURRENT_TIMESTAMP;

-- ============================================================================
-- END OF STAGE 9 MIGRATION
-- ============================================================================
