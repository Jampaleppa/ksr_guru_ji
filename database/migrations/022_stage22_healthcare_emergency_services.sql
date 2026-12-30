-- ============================================================================
-- Stage 22 — Healthcare, Pharmacy & Emergency Services Centre (Staging Only)
-- Migration: 022_stage22_healthcare_emergency_services.sql
--
-- PURPOSE:
-- Extends Stage 8 healthcare directory foundation with provider capability
-- review, minimal referral records, pharmacy and diagnostic directory
-- navigation, emergency-directory review, and bilingual-friendly service
-- navigation page.
--
-- SECURITY & COMPLIANCE:
-- - Immediate emergencies: direct users to India's 112 emergency number.
--   This platform does not dispatch ambulances.
-- - No diagnosis, symptom triage, medical report interpretation,
--   prescriptions or treatment recommendations.
-- - No AI medicine dispensing or claims of pharmacy stock availability.
-- - No medical history, symptoms, prescriptions, laboratory reports or
--   patient contact data in the new tables.
-- - Referral records use opaque requester references and explicit consent
--   references. Provider response and availability require human/provider
--   confirmation.
-- - Provider capabilities and emergency readiness must be verified against
--   current evidence and expire for re-review.
-- - Source-listed directory entries are not KSR endorsements or proof of
--   clinical quality.
-- - No ambulance dispatch, pharmacy order/payment, medicine fulfilment,
--   prescription handling, clinical decision support, provider booking
--   guarantee, or live third-party integration is implemented by this stage.
--
-- STAGING ONLY — Do not apply to the KSR GURU JI production website,
-- production database, payment settings, seller settings, QR codes or
-- customer records without a separately reviewed change and explicit approval.
-- MySQL migrations require a dedicated staging database and were not executed
-- as part of this documentation update.
-- ============================================================================

-- ── Provider capability review records ──────────────────────────────────────

CREATE TABLE IF NOT EXISTS `health_provider_capabilities` (
    `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `provider_reference` VARCHAR(64)     NOT NULL COMMENT 'Opaque provider reference',
    `category`           VARCHAR(64)     NOT NULL COMMENT 'pharmacy | diagnostic | hospital | clinic | emergency',
    `capability_type`    VARCHAR(64)     NOT NULL,
    `capability_title`   VARCHAR(255)    NOT NULL,
    `evidence_title`     VARCHAR(255)    DEFAULT NULL,
    `evidence_url`       VARCHAR(500)    DEFAULT NULL,
    `district`           VARCHAR(128)    DEFAULT NULL,
    `jurisdiction`       VARCHAR(128)    DEFAULT NULL,
    `verified_at`        DATETIME        DEFAULT NULL,
    `review_expires_at`  DATETIME        DEFAULT NULL,
    `status`             VARCHAR(32)     NOT NULL DEFAULT 'pending_review',
    `reviewer_notes`     TEXT            DEFAULT NULL,
    `is_emergency_ready` TINYINT(1)      NOT NULL DEFAULT 0,
    `operates_24x7`      TINYINT(1)      NOT NULL DEFAULT 0,
    `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_provider_capability` (`provider_reference`, `capability_type`),
    KEY `idx_provider_category` (`category`),
    KEY `idx_provider_status` (`status`),
    KEY `idx_provider_district` (`district`),
    KEY `idx_provider_emergency` (`is_emergency_ready`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Consent-referenced referral records (no patient contact data) ─────────

CREATE TABLE IF NOT EXISTS `health_referral_requests` (
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `requester_reference` VARCHAR(64)  NOT NULL COMMENT 'Opaque requester reference',
    `consent_reference`   VARCHAR(64)  NOT NULL COMMENT 'Explicit consent reference',
    `provider_reference`   VARCHAR(64) DEFAULT NULL,
    `referral_type`       VARCHAR(64)  NOT NULL COMMENT 'pharmacy | diagnostic | specialist | emergency-directory',
    `reason_category`     VARCHAR(128) DEFAULT NULL,
    `priority`            VARCHAR(32)  NOT NULL DEFAULT 'routine',
    `status`              VARCHAR(32)  NOT NULL DEFAULT 'pending_provider_response',
    `provider_response`   TEXT         DEFAULT NULL,
    `responded_by`        VARCHAR(64)  DEFAULT NULL,
    `responded_at`        DATETIME     DEFAULT NULL,
    `district`            VARCHAR(128) DEFAULT NULL,
    `language_pref`       VARCHAR(16)  NOT NULL DEFAULT 'en+kn',
    `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_referral_status` (`status`),
    KEY `idx_referral_type` (`referral_type`),
    KEY `idx_referral_requester` (`requester_reference`),
    KEY `idx_referral_provider` (`provider_reference`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Emergency directory review records ─────────────────────────────────────

CREATE TABLE IF NOT EXISTS `health_emergency_directory` (
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `entry_title`       VARCHAR(255)   NOT NULL,
    `entry_type`        VARCHAR(64)    NOT NULL COMMENT 'hospital | ambulance-station | emergency-helpline',
    `jurisdiction`      VARCHAR(128)   NOT NULL,
    `district`          VARCHAR(128)   DEFAULT NULL,
    `city`              VARCHAR(128)   DEFAULT NULL,
    `official_url`      VARCHAR(500)   DEFAULT NULL,
    `contact_channel`   VARCHAR(128)   DEFAULT NULL COMMENT 'tel:112 | web | in-person',
    `source_title`      VARCHAR(255)   DEFAULT NULL,
    `source_url`        VARCHAR(500)   DEFAULT NULL,
    `source_verified_at` DATETIME     DEFAULT NULL,
    `review_expires_at` DATETIME      DEFAULT NULL,
    `is_24x7`           TINYINT(1)     NOT NULL DEFAULT 0,
    `status`            VARCHAR(32)    NOT NULL DEFAULT 'pending_review',
    `reviewer_notes`    TEXT           DEFAULT NULL,
    `language`          VARCHAR(16)    NOT NULL DEFAULT 'en+kn',
    `created_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_emergency_entry` (`entry_title`, `jurisdiction`, `district`),
    KEY `idx_emergency_type` (`entry_type`),
    KEY `idx_emergency_status` (`status`),
    KEY `idx_emergency_district` (`district`),
    KEY `idx_emergency_24x7` (`is_24x7`)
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
VALUES ('healthcare_emergency_services', 0, 'Stage 22 Healthcare Pharmacy Emergency Services Centre — disabled until staging review and explicit approval')
ON DUPLICATE KEY UPDATE
    `description` = VALUES(`description`),
    `updated_at`  = CURRENT_TIMESTAMP;

-- ============================================================================
-- END OF STAGE 22 MIGRATION
-- ============================================================================
