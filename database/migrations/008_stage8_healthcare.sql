-- ============================================================================
-- Stage 8 — Healthcare Essential Services Directory (Staging Only)
-- ============================================================================
-- Version: 0.8.0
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
-- Apply migrations 003 through 007, then this migration.
--
-- Seed statements are included and are idempotent using uq_health_facility_name_city.
-- Set HEALTHCARE_DIRECTORY_ENABLED=true only after migration succeeds and
-- staging review approves it. KSR GURU JI is not a medical provider and makes
-- no emergency dispatch claim.
-- ============================================================================

-- ── Health facility profiles ────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `health_facility_profiles` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `facility_name`     VARCHAR(255) NOT NULL,
    `category`          VARCHAR(64)  NOT NULL DEFAULT 'clinic',
    `facility_type`     VARCHAR(64)  NOT NULL DEFAULT 'government',
    `source_title`      VARCHAR(255) DEFAULT NULL,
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
    `is_emergency`      TINYINT(1)   NOT NULL DEFAULT 0,
    `operates_24x7`     TINYINT(1)   NOT NULL DEFAULT 0,
    `has_ambulance`     TINYINT(1)   NOT NULL DEFAULT 0,
    `has_icu`           TINYINT(1)   NOT NULL DEFAULT 0,
    `has_blood_bank`    TINYINT(1)   NOT NULL DEFAULT 0,
    `trauma_care`       TINYINT(1)   NOT NULL DEFAULT 0,
    `maternity_services`TINYINT(1)   NOT NULL DEFAULT 0,
    `dialysis`          TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_health_facility_name_city` (`facility_name`, `city`),
    KEY `idx_health_status` (`status`),
    KEY `idx_health_category` (`category`),
    KEY `idx_health_city` (`city`),
    KEY `idx_health_emergency` (`is_emergency`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Patient appointment consents ──────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `health_appointment_consents` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id`        VARCHAR(128) NOT NULL,
    `facility_id`       INT UNSIGNED NOT NULL,
    `consent_type`      VARCHAR(64)  NOT NULL DEFAULT 'appointment',
    `consent_text`      TEXT NOT NULL,
    `consented_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ip_address`        VARCHAR(45)  DEFAULT NULL,
    `user_agent`        VARCHAR(500) DEFAULT NULL,
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'active',
    PRIMARY KEY (`id`),
    KEY `idx_consent_session` (`session_id`),
    KEY `idx_consent_facility` (`facility_id`),
    CONSTRAINT `fk_consent_facility`
        FOREIGN KEY (`facility_id`) REFERENCES `health_facility_profiles` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Patient appointment requests ──────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `health_appointment_requests` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id`        VARCHAR(128) NOT NULL,
    `facility_id`       INT UNSIGNED NOT NULL,
    `patient_name`      VARCHAR(128) DEFAULT NULL,
    `patient_age`       INT UNSIGNED DEFAULT NULL,
    `patient_phone`     VARCHAR(32)  DEFAULT NULL,
    `reason`            TEXT DEFAULT NULL,
    `preferred_date`    DATE         DEFAULT NULL,
    `preferred_time`    TIME         DEFAULT NULL,
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'requested',
    `requested_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `reviewed_at`       DATETIME     DEFAULT NULL,
    `reviewer_notes`    TEXT DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_request_session` (`session_id`),
    KEY `idx_request_facility` (`facility_id`),
    KEY `idx_request_status` (`status`),
    CONSTRAINT `fk_request_facility`
        FOREIGN KEY (`facility_id`) REFERENCES `health_facility_profiles` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Appointment events (eligibility checks, status changes, reminders) ─────

CREATE TABLE IF NOT EXISTS `health_appointment_events` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_id`        INT UNSIGNED NOT NULL,
    `event_type`        VARCHAR(64)  NOT NULL,
    `event_note`        TEXT DEFAULT NULL,
    `eligibility_ok`    TINYINT(1)   DEFAULT NULL,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_event_request` (`request_id`),
    CONSTRAINT `fk_event_request`
        FOREIGN KEY (`request_id`) REFERENCES `health_appointment_requests` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Seed: Gadag district healthcare facilities (idempotent) ─────────────────

INSERT INTO `health_facility_profiles`
    (`facility_name`, `category`, `facility_type`, `source_title`, `source_url`,
     `destination_url`, `address`, `city`, `district`, `pincode`,
     `phone`, `email`, `language`, `status`, `review_expires_at`, `reviewer_notes`,
     `is_emergency`, `operates_24x7`, `has_ambulance`, `has_icu`,
     `has_blood_bank`, `trauma_care`, `maternity_services`, `dialysis`)
VALUES
    ('District Hospital Gadag', 'hospital', 'government', 'Karnataka Health & Family Welfare — District Hospitals',
     'https://arogyakarnataka.org/', NULL,
     'Gadag-Betageri, Gadag District', 'Gadag', 'Gadag', '582101',
     '08372-228100', NULL, 'en+kn', 'verified',
     DATE_ADD(CURDATE(), INTERVAL 180 DAY),
     'Verified against Arogya Karnataka listing. 24x7 emergency care.',
     1, 1, 1, 1, 1, 1, 1, 0),

    ('Taluk Hospital Gajendragad', 'hospital', 'government', 'Karnataka Health & Family Welfare — Taluk Hospitals',
     'https://arogyakarnataka.org/', NULL,
     'Gajendragad, Gadag District', 'Gajendragad', 'Gadag', '582114',
     NULL, NULL, 'en+kn', 'source_listed',
     NULL, 'Source-listed only. No phone published by official source; contacts withheld until verification.',
     0, 0, 0, 0, 0, 0, 0, 0),

    ('Primary Health Centre — Shirhatti', 'clinic', 'government', 'National Health Mission — PHC Listing',
     'https://nhm.gov.in/', NULL,
     'Shirhatti, Gadag District', 'Shirhatti', 'Gadag', '582120',
     NULL, NULL, 'en+kn', 'source_listed',
     NULL, 'Source-listed only. Phone withheld until KSR verification.',
     0, 0, 0, 0, 0, 0, 0, 0),

    ('Gadag Government Maternity Home', 'maternity', 'government', 'Karnataka Health & Family Welfare — Maternity Homes',
     'https://arogyakarnataka.org/', NULL,
     'Gadag-Betageri, Gadag District', 'Gadag', 'Gadag', '582101',
     NULL, NULL, 'en+kn', 'source_listed',
     NULL, 'Source-listed only. Maternity services listed; phone withheld until verification.',
     0, 0, 0, 0, 0, 0, 1, 0),

    ('Emergency Response 112 — Gadag', 'emergency', 'government', 'India Emergency Response Support System',
     'https://erss.mha.gov.in/', 'tel:112',
     'Gadag District', 'Gadag', 'Gadag', '582101',
     '112', NULL, 'en+kn', 'verified',
     DATE_ADD(CURDATE(), INTERVAL 365 DAY),
     'India single emergency number — Police, Fire, Ambulance. Works without SIM.',
     1, 1, 1, 0, 0, 1, 0, 0)

ON DUPLICATE KEY UPDATE
    `category`          = VALUES(`category`),
    `facility_type`     = VALUES(`facility_type`),
    `source_title`      = VALUES(`source_title`),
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
    `is_emergency`      = VALUES(`is_emergency`),
    `operates_24x7`     = VALUES(`operates_24x7`),
    `has_ambulance`     = VALUES(`has_ambulance`),
    `has_icu`           = VALUES(`has_icu`),
    `has_blood_bank`    = VALUES(`has_blood_bank`),
    `trauma_care`       = VALUES(`trauma_care`),
    `maternity_services`= VALUES(`maternity_services`),
    `dialysis`          = VALUES(`dialysis`),
    `updated_at`        = CURRENT_TIMESTAMP;

-- ── Feature flag (disabled by default — staging only) ───────────────────────

CREATE TABLE IF NOT EXISTS `ai_feature_flags` (
    `flag_name` VARCHAR(128) NOT NULL,
    `enabled`   TINYINT(1)   NOT NULL DEFAULT 0,
    `description` VARCHAR(255) DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`flag_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('healthcare_directory', 0, 'Stage 8 Healthcare Essential Services Directory — disabled until staging review and explicit approval')
ON DUPLICATE KEY UPDATE
    `description` = VALUES(`description`),
    `updated_at`  = CURRENT_TIMESTAMP;

-- ============================================================================
-- END OF STAGE 8 MIGRATION
-- ============================================================================
