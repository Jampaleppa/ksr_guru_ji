-- ============================================================
-- KSR GURU JI — Stage 4 Identity & Request Security Migration
-- Adds identity reference tables, admin auth foundation,
-- platform signed-request keys and an audit trail so that
-- customer/admin-linked workflows run through authenticated,
-- authorised, validated and audited requests.
--
-- STAGING ONLY. Feature flags default to DISABLED.
-- Do not connect this migration or its feature flags to the
-- production marketplace, production database, payment settings,
-- seller settings, QR codes or customer records without a
-- separately reviewed change and explicit approval.
--
-- Compatible with MySQL 5.7+ / 8.0+
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

-- --------------------------------------------------------
-- Table: identity_reference
-- One verified identity reference per customer (user).
-- Holds only the minimum identity metadata needed to link a
-- customer to their verified documents. No raw ID numbers or
-- credential material is stored here; hashes/references only.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `identity_reference` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`           BIGINT UNSIGNED NOT NULL COMMENT 'Links to users.id',
  `ksr_id`            VARCHAR(50)     DEFAULT NULL COMMENT 'KSR handle, mirrors users.ksr_id',
  `id_type`           VARCHAR(40)     DEFAULT NULL COMMENT 'e.g. aadhaar, pan, passport, driving_license',
  `id_reference_hash` VARCHAR(128)    DEFAULT NULL COMMENT 'One-way hash of the ID number, never the raw value',
  `id_document_url`   VARCHAR(500)    DEFAULT NULL COMMENT 'Reference to stored document (staging only, synthetic)',
  `verification_status` ENUM('unverified','pending','verified','rejected','expired')
                    NOT NULL DEFAULT 'unverified',
  `verified_at`       TIMESTAMP       NULL DEFAULT NULL,
  `verified_by`       BIGINT UNSIGNED DEFAULT NULL COMMENT 'admin_users.id who performed verification',
  `consent_given_at`  TIMESTAMP       NULL DEFAULT NULL COMMENT 'When the customer gave identity consent',
  `consent_version`   VARCHAR(20)     DEFAULT NULL COMMENT 'Version of consent terms accepted',
  `created_at`        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_identity_user` (`user_id`),
  UNIQUE KEY `uq_identity_ksr_id` (`ksr_id`),
  KEY `idx_identity_status` (`verification_status`),
  KEY `idx_identity_id_type` (`id_type`),
  CONSTRAINT `fk_identity_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_identity_verified_by` FOREIGN KEY (`verified_by`)
    REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Verified customer identity references (staging only). Synthetic data, no raw credentials.';

-- --------------------------------------------------------
-- Table: identity_verification_audit
-- Audit trail of every identity verification/authorisation
-- operation, so identity changes are traceable.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `identity_verification_audit` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `identity_id`   BIGINT UNSIGNED NOT NULL COMMENT 'Links to identity_reference.id',
  `action`        VARCHAR(60)     NOT NULL COMMENT 'create, update, verify, reject, expire, consent',
  `actor_id`      BIGINT UNSIGNED DEFAULT NULL COMMENT 'admin_users.id or user id who triggered it',
  `actor_type`    ENUM('admin','customer','system') NOT NULL DEFAULT 'system',
  `ip_address`    VARCHAR(45)     DEFAULT NULL,
  `request_id`    VARCHAR(128)    DEFAULT NULL COMMENT 'Signed platform request that caused this change',
  `details`       JSON            DEFAULT NULL COMMENT 'Structured change details, no secrets',
  `created_at`    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_identity` (`identity_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_identity` FOREIGN KEY (`identity_id`)
    REFERENCES `identity_reference` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_id`)
    REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Audit trail for identity verification operations.';

-- --------------------------------------------------------
-- Table: platform_api_keys
-- Keys for signed platform (system-to-system) requests.
-- Every platform request must present a valid key and a
-- valid signature; keys are scoped and rate-limited.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `platform_api_keys` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`            VARCHAR(100)  NOT NULL COMMENT 'Human-readable key name',
  `key_prefix`      VARCHAR(24)   NOT NULL UNIQUE COMMENT 'Public prefix used to look up the key',
  `key_hash`        VARCHAR(255)  NOT NULL COMMENT 'One-way hash of the full secret key',
  `owner_type`      ENUM('admin','partner','system') NOT NULL DEFAULT 'admin',
  `owner_id`        BIGINT UNSIGNED DEFAULT NULL COMMENT 'Admin user / partner / system id',
  `scopes`          JSON          NOT NULL COMMENT 'Allowed operation scopes, e.g. ["identity.read","orders.write"]',
  `rate_limit_per_min` INT UNSIGNED NOT NULL DEFAULT 60 COMMENT 'Max signed requests per minute',
  `is_active`       TINYINT(1)    NOT NULL DEFAULT 1,
  `last_used_at`    TIMESTAMP     NULL DEFAULT NULL,
  `expires_at`      TIMESTAMP     NULL DEFAULT NULL,
  `created_at`      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_api_key_owner` (`owner_type`, `owner_id`),
  KEY `idx_api_key_active` (`is_active`),
  KEY `idx_api_key_expires` (`expires_at`),
  CONSTRAINT `fk_api_key_owner` FOREIGN KEY (`owner_id`)
    REFERENCES `admin_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Platform API keys for signed system-to-system requests.';

-- --------------------------------------------------------
-- Table: platform_signed_requests
-- Audit log of every signed platform request, used for
-- request validation, replay detection and auditing.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `platform_signed_requests` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `api_key_id`     BIGINT UNSIGNED NOT NULL COMMENT 'Links to platform_api_keys.id',
  `request_id`     VARCHAR(128)  NOT NULL UNIQUE COMMENT 'Client-generated idempotency/request id',
  `method`         VARCHAR(10)   NOT NULL,
  `path`           VARCHAR(500)  NOT NULL,
  `signature`      VARCHAR(255)  NOT NULL COMMENT 'HMAC signature of the request',
  `timestamp`      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ip_address`     VARCHAR(45)   DEFAULT NULL,
  `user_agent`     VARCHAR(255)  DEFAULT NULL,
  `status`         ENUM('valid','invalid_signature','replay','expired','rate_limited','blocked')
               NOT NULL DEFAULT 'valid',
  `created_at`     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_signed_request_key` (`api_key_id`),
  KEY `idx_signed_request_status` (`status`),
  KEY `idx_signed_request_created` (`created_at`),
  CONSTRAINT `fk_signed_request_key` FOREIGN KEY (`api_key_id`)
    REFERENCES `platform_api_keys` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Audit of signed platform requests (request validation + replay/audit).';

-- --------------------------------------------------------
-- Seed: Stage 4 feature flags — all DISABLED by default.
-- Enable only after staging review, API authentication,
-- role-based access, consent, audit, rate limits, monitoring
-- and rollback testing, and with explicit approval.
-- --------------------------------------------------------
INSERT IGNORE INTO `feature_flags` (`name`, `description`, `is_enabled`, `scope`) VALUES
  ('ai_identity_verification_enabled', 'Allow identity verification workflow for customers (staging only)', 0, 'staging_only'),
  ('ai_platform_signed_requests_enabled', 'Allow signed platform API requests (staging only)', 0, 'staging_only'),
  ('ai_admin_auth_require_signed_request', 'Require signed platform requests for admin APIs (staging only)', 0, 'staging_only');

SET FOREIGN_KEY_CHECKS = 1;
-- End of 004_stage4_identity.sql
