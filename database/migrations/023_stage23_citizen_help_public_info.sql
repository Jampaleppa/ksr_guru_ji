-- ============================================================================
-- Stage 23 — Citizen Help & Public Information Centre (Staging Only)
-- Migration: 023_stage23_citizen_help_public_info.sql
--
-- PURPOSE:
-- Adds a citizen-help UI and schema foundation for official government
-- information, office directories, application guidance and grievance
-- references in Kannada and English.
--
-- TABLES:
-- ksr_citizen_service_sources   — official URL, jurisdiction, source
--                                 verification date, review/expiry dates
-- ksr_citizen_assistance_cases  — opaque customer reference, consent
--                                 reference, redacted summary, human-review
--                                 status
-- ksr_citizen_grievance_refs    — citizen acknowledgement reference,
--                                 official portal reference
--
-- SECURITY & COMPLIANCE:
-- - No live government API integration.
-- - No application submission.
-- - No identity verification.
-- - No Aadhaar/PAN handling — no numbers, OTPs, passwords, bank credentials
--   or document scans stored.
-- - No payment processing.
-- - No grievance filing.
-- - No live status lookup.
-- - No government endorsement.
-- - Citizens must complete transactions directly on official portals or
--   with authorised offices.
-- - Application-status claims require authorised integration and official
--   response.
-- - No scraping, impersonation, unofficial fee collection, or credential
--   / OTP collection.
-- - All feature flags disabled by default.
-- - Fraud awareness content directs users to official channels; must not
--   claim to be a government agency.
-- - Support both Kannada and English languages.
-- - Publish only verified official sources with jurisdiction and
--   review/expiry dates.
-- - Require human review for ambiguous, sensitive, or high-impact guidance.
--
-- STAGING ONLY — Do not apply to the KSR GURU JI production website,
-- production database, payment settings, seller settings, QR codes or
-- customer records without a separately reviewed change and explicit approval.
-- MySQL migrations require a dedicated staging database and were not executed
-- as part of this documentation update.
-- ============================================================================

-- ── Official government information sources ─────────────────────────────────

CREATE TABLE IF NOT EXISTS `ksr_citizen_service_sources` (
    `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `source_title`        VARCHAR(255)    NOT NULL,
    `official_url`        VARCHAR(500)    NOT NULL,
    `jurisdiction`        VARCHAR(128)    NOT NULL COMMENT 'Central | Karnataka | District',
    `source_type`         VARCHAR(64)     NOT NULL COMMENT 'scheme | office | advisory | helpline | form',
    `source_verified_at`  DATETIME        NOT NULL,
    `review_expires_at`   DATETIME        NOT NULL,
    `language`            VARCHAR(16)     NOT NULL DEFAULT 'en+kn',
    `human_review_status` VARCHAR(32)     NOT NULL DEFAULT 'pending',
    `reviewed_by`         VARCHAR(64)     DEFAULT NULL,
    `reviewed_at`         DATETIME        DEFAULT NULL,
    `is_active`           TINYINT(1)      NOT NULL DEFAULT 1,
    `notes`               TEXT            DEFAULT NULL,
    `created_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_service_source` (`official_url`, `jurisdiction`),
    KEY `idx_source_jurisdiction` (`jurisdiction`),
    KEY `idx_source_type` (`source_type`),
    KEY `idx_source_active` (`is_active`),
    KEY `idx_source_verified` (`source_verified_at`),
    KEY `idx_source_expires` (`review_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Citizen assistance cases (no direct identifiers) ────────────────────────

CREATE TABLE IF NOT EXISTS `ksr_citizen_assistance_cases` (
    `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_reference` VARCHAR(64)     NOT NULL COMMENT 'Opaque customer reference',
    `consent_reference`  VARCHAR(64)     NOT NULL COMMENT 'Explicit consent reference',
    `category`           VARCHAR(64)     NOT NULL COMMENT 'scheme | ration | office | grievance | advisory',
    `redacted_summary`   TEXT            NOT NULL COMMENT 'Redacted summary — no PII',
    `human_review_status` VARCHAR(32)   NOT NULL DEFAULT 'pending_review',
    `reviewed_by`        VARCHAR(64)     DEFAULT NULL,
    `reviewed_at`        DATETIME        DEFAULT NULL,
    `language`           VARCHAR(16)     NOT NULL DEFAULT 'en+kn',
    `is_high_impact`     TINYINT(1)      NOT NULL DEFAULT 0,
    `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_case_customer` (`customer_reference`),
    KEY `idx_case_category` (`category`),
    KEY `idx_case_review_status` (`human_review_status`),
    KEY `idx_case_high_impact` (`is_high_impact`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Grievance references (no grievance filing — reference only) ─────────────

CREATE TABLE IF NOT EXISTS `ksr_citizen_grievance_refs` (
    `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_reference`   VARCHAR(64)     NOT NULL COMMENT 'Opaque citizen acknowledgement reference',
    `official_portal_ref`  VARCHAR(128)    NOT NULL COMMENT 'Official portal reference / acknowledgement number',
    `grievance_category`   VARCHAR(64)     NOT NULL,
    `language`             VARCHAR(16)     NOT NULL DEFAULT 'en+kn',
    `source_portal`        VARCHAR(255)    NOT NULL COMMENT 'Name of the official portal the citizen must use',
    `portal_url`           VARCHAR(500)    NOT NULL,
    `status`               VARCHAR(32)     NOT NULL DEFAULT 'reference_recorded',
    `created_at`           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_grievance_ref` (`customer_reference`, `official_portal_ref`),
    KEY `idx_grievance_status` (`status`),
    KEY `idx_grievance_category` (`grievance_category`)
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
VALUES ('citizen_help_public_information', 0, 'Stage 23 Citizen Help & Public Information Centre — disabled until staging review and explicit approval')
ON DUPLICATE KEY UPDATE
    `description` = VALUES(`description`),
    `updated_at`  = CURRENT_TIMESTAMP;

-- ============================================================================
-- END OF STAGE 23 MIGRATION
-- ============================================================================
