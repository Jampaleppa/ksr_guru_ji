-- ============================================================================
-- Stage 10 — Business & Employment Ecosystem (Staging Only)
-- ============================================================================
-- Version: 0.10.0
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
-- Apply migrations 001 through 009, then this migration.
--
-- Seed statements are included and are idempotent using unique constraints.
-- Set all Stage 10 flags to false until authentication/authorization,
-- CSRF protection, rate limits, consent text/versioning, retention/deletion
-- policy, admin audit log, spam/fraud controls and notification templates
-- are tested. Do not enable integrations until explicit approval.
-- ============================================================================

-- ── Enquiry tracking (seller recruitment / onboarding / partnership enquiries) ─

CREATE TABLE IF NOT EXISTS `business_enquiries` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `enquiry_type`      VARCHAR(64)  NOT NULL DEFAULT 'seller_onboarding',
    `business_name`     VARCHAR(255) DEFAULT NULL,
    `contact_name`      VARCHAR(128) DEFAULT NULL,
    `contact_phone`     VARCHAR(32)  DEFAULT NULL,
    `contact_email`     VARCHAR(191) DEFAULT NULL,
    `category`          VARCHAR(64)  DEFAULT NULL,
    `message`           TEXT DEFAULT NULL,
    `consent_text`      TEXT NOT NULL,
    `consented_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ip_address`        VARCHAR(45)  DEFAULT NULL,
    `user_agent`        VARCHAR(500) DEFAULT NULL,
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'pending_review',
    `reviewed_at`       DATETIME     DEFAULT NULL,
    `reviewer_notes`    TEXT DEFAULT NULL,
    `reviewed_by`       INT UNSIGNED DEFAULT NULL,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_enquiry_type` (`enquiry_type`),
    KEY `idx_enquiry_status` (`status`),
    KEY `idx_enquiry_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Seller onboarding / human-reviewed shop verification ─────────────────────

CREATE TABLE IF NOT EXISTS `seller_onboarding` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `business_name`     VARCHAR(255) NOT NULL,
    `contact_name`      VARCHAR(128) DEFAULT NULL,
    `contact_phone`     VARCHAR(32)  DEFAULT NULL,
    `contact_email`     VARCHAR(191) DEFAULT NULL,
    `category`          VARCHAR(64)  DEFAULT NULL,
    `city`              VARCHAR(128) DEFAULT NULL,
    `district`          VARCHAR(128) DEFAULT NULL,
    `pincode`           VARCHAR(16)  DEFAULT NULL,
    `udayam_number`     VARCHAR(32)  DEFAULT NULL,
    `business_category` VARCHAR(64)  DEFAULT NULL,
    `source_name`       VARCHAR(255) DEFAULT NULL,
    `source_url`        VARCHAR(500) DEFAULT NULL,
    `verification_status` VARCHAR(32) NOT NULL DEFAULT 'pending_review',
    `verification_reason` TEXT DEFAULT NULL,
    `reviewed_at`       DATETIME     DEFAULT NULL,
    `reviewed_by`       INT UNSIGNED DEFAULT NULL,
    `consent_text`      TEXT NOT NULL,
    `consented_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ip_address`        VARCHAR(45)  DEFAULT NULL,
    `user_agent`        VARCHAR(500) DEFAULT NULL,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_seller_business_city` (`business_name`, `city`),
    KEY `idx_seller_status` (`verification_status`),
    KEY `idx_seller_category` (`business_category`),
    KEY `idx_seller_city` (`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Business campaign briefs (draft only — no publishing or spend) ───────────

CREATE TABLE IF NOT EXISTS `business_campaign_briefs` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `business_name`     VARCHAR(255) NOT NULL,
    `contact_name`      VARCHAR(128) DEFAULT NULL,
    `contact_phone`     VARCHAR(32)  DEFAULT NULL,
    `contact_email`     VARCHAR(191) DEFAULT NULL,
    `campaign_title`    VARCHAR(255) DEFAULT NULL,
    `campaign_type`     VARCHAR(64)  DEFAULT NULL,
    `budget_estimate`   DECIMAL(12,2) DEFAULT NULL,
    `brief`             TEXT DEFAULT NULL,
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'draft',
    `reviewed_at`       DATETIME     DEFAULT NULL,
    `reviewer_notes`    TEXT DEFAULT NULL,
    `reviewed_by`       INT UNSIGNED DEFAULT NULL,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_campaign_status` (`status`),
    KEY `idx_campaign_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Employer job listing requests (moderated job marketplace foundation) ─────

CREATE TABLE IF NOT EXISTS `job_listings` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `employer_name`     VARCHAR(255) NOT NULL,
    `contact_name`      VARCHAR(128) DEFAULT NULL,
    `contact_phone`     VARCHAR(32)  DEFAULT NULL,
    `contact_email`     VARCHAR(191) DEFAULT NULL,
    `job_title`         VARCHAR(255) NOT NULL,
    `category`          VARCHAR(64)  DEFAULT NULL,
    `city`              VARCHAR(128) DEFAULT NULL,
    `district`          VARCHAR(128) DEFAULT NULL,
    `description`       TEXT DEFAULT NULL,
    `salary_range`      VARCHAR(64)  DEFAULT NULL,
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'pending_review',
    `review_reason`     TEXT DEFAULT NULL,
    `reviewed_at`       DATETIME     DEFAULT NULL,
    `reviewed_by`       INT UNSIGNED DEFAULT NULL,
    `consent_text`      TEXT NOT NULL,
    `consented_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ip_address`        VARCHAR(45)  DEFAULT NULL,
    `user_agent`        VARCHAR(500) DEFAULT NULL,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_job_status` (`status`),
    KEY `idx_job_category` (`category`),
    KEY `idx_job_city` (`city`),
    KEY `idx_job_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Job application intake (consent + pseudonymous applicant reference hash) ─

CREATE TABLE IF NOT EXISTS `job_applications` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `job_id`            INT UNSIGNED NOT NULL,
    `applicant_ref_hash` VARCHAR(128) NOT NULL,
    `contact_email`     VARCHAR(191) DEFAULT NULL,
    `contact_phone`     VARCHAR(32)  DEFAULT NULL,
    `cover_note`        TEXT DEFAULT NULL,
    `consent_text`      TEXT NOT NULL,
    `consented_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ip_address`        VARCHAR(45)  DEFAULT NULL,
    `user_agent`        VARCHAR(500) DEFAULT NULL,
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'submitted',
    `reviewed_at`       DATETIME     DEFAULT NULL,
    `reviewer_notes`    TEXT DEFAULT NULL,
    `reviewed_by`       INT UNSIGNED DEFAULT NULL,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_application_job` (`job_id`),
    KEY `idx_application_status` (`status`),
    CONSTRAINT `fk_application_job`
        FOREIGN KEY (`job_id`) REFERENCES `job_listings` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Wholesale / partnership / franchise enquiries ────────────────────────────

CREATE TABLE IF NOT EXISTS `partner_enquiries` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `enquiry_type`      VARCHAR(64)  NOT NULL DEFAULT 'wholesale_supplier',
    `business_name`     VARCHAR(255) NOT NULL,
    `contact_name`      VARCHAR(128) DEFAULT NULL,
    `contact_phone`     VARCHAR(32)  DEFAULT NULL,
    `contact_email`     VARCHAR(191) DEFAULT NULL,
    `city`              VARCHAR(128) DEFAULT NULL,
    `district`          VARCHAR(128) DEFAULT NULL,
    `message`           TEXT DEFAULT NULL,
    `consent_text`      TEXT NOT NULL,
    `consented_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ip_address`        VARCHAR(45)  DEFAULT NULL,
    `user_agent`        VARCHAR(500) DEFAULT NULL,
    `status`            VARCHAR(32)  NOT NULL DEFAULT 'pending_review',
    `reviewed_at`       DATETIME     DEFAULT NULL,
    `reviewer_notes`    TEXT DEFAULT NULL,
    `reviewed_by`       INT UNSIGNED DEFAULT NULL,
    `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_partner_type` (`enquiry_type`),
    KEY `idx_partner_status` (`status`),
    KEY `idx_partner_city` (`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Feature flags (disabled by default — staging only) ───────────────────────

CREATE TABLE IF NOT EXISTS `ai_feature_flags` (
    `flag_name` VARCHAR(128) NOT NULL,
    `enabled`   TINYINT(1)   NOT NULL DEFAULT 0,
    `description` VARCHAR(255) DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`flag_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('business_enquiries_enabled', 0, 'Stage 10 Business Enquiry intake — disabled until auth/CSRF/rate limits tested')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`), `updated_at` = CURRENT_TIMESTAMP;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('seller_onboarding_enabled', 0, 'Stage 10 Seller Onboarding / shop verification — disabled until human review tested')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`), `updated_at` = CURRENT_TIMESTAMP;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('business_campaigns_enabled', 0, 'Stage 10 Business campaign briefs — draft only, no publishing or spend')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`), `updated_at` = CURRENT_TIMESTAMP;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('job_listings_enabled', 0, 'Stage 10 Job listing requests — disabled until moderation tested')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`), `updated_at` = CURRENT_TIMESTAMP;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('job_applications_enabled', 0, 'Stage 10 Job application intake — disabled until consent/pseudonymisation tested')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`), `updated_at` = CURRENT_TIMESTAMP;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('partner_enquiries_enabled', 0, 'Stage 10 Wholesale/partnership/franchise enquiries — disabled until review tested')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`), `updated_at` = CURRENT_TIMESTAMP;

-- ============================================================================
-- END OF STAGE 10 MIGRATION
-- ============================================================================
