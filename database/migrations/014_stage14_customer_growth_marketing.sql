-- ============================================================================
-- Stage 14: Customer Growth & Marketing Centre Migration
-- Migration: 014_stage14_customer_growth_marketing.sql
--
-- PURPOSE:
-- Customer acquisition, bilingual (Kannada/English) campaign planning,
-- WhatsApp promotion consent/policy, high-entropy referral codes,
-- append-only loyalty ledger, and feedback insights.
--
-- SECURITY & COMPLIANCE:
-- - Store opaque customer references—never raw phone numbers or email addresses.
-- - Explicit, recorded opt-in required; service consent != marketing consent.
-- - WhatsApp dispatch strictly gated to independently authenticated outbox.
-- - Referral codes stored as SHA-256 hashes only.
-- - Loyalty ledger is append-only; reversals are new ledger entries.
-- - Funnel tracks: eligible, queued, sent, delivered, clicked, converted, unsubscribed.
-- ============================================================================

-- 1. Marketing Consent & Opt-In Registry
CREATE TABLE IF NOT EXISTS `growth_consent_registry` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_hash` VARCHAR(64) NOT NULL COMMENT 'SHA-256 opaque hash of customer identifier',
    `channel` ENUM('WHATSAPP', 'SMS', 'IN_APP', 'EMAIL') NOT NULL,
    `purpose` VARCHAR(64) NOT NULL DEFAULT 'PROMOTIONAL_MARKETING',
    `consent_state` ENUM('OPTED_IN', 'OPTED_OUT', 'REVOKED') NOT NULL DEFAULT 'OPTED_OUT',
    `consent_source` VARCHAR(64) NOT NULL COMMENT 'e.g. checkout_checkbox, profile_settings, bot_explicit_yes',
    `opted_in_at` DATETIME NULL,
    `opted_out_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_customer_channel_purpose` (`customer_hash`, `channel`, `purpose`),
    INDEX `idx_consent_lookup` (`channel`, `consent_state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Marketing Campaigns & Approval Workflows
CREATE TABLE IF NOT EXISTS `growth_campaigns` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `campaign_key` VARCHAR(64) NOT NULL UNIQUE,
    `name` VARCHAR(128) NOT NULL,
    `channel` ENUM('WHATSAPP', 'IN_APP_BANNER', 'SMS') NOT NULL,
    `language` ENUM('KANNADA', 'ENGLISH', 'BILINGUAL') NOT NULL DEFAULT 'KANNADA',
    `template_key` VARCHAR(64) NOT NULL COMMENT 'Approved WhatsApp template reference',
    `target_segment` VARCHAR(64) NOT NULL,
    `status` ENUM('DRAFT', 'AUDIENCE_CHECKED', 'PENDING_APPROVAL', 'APPROVED', 'RUNNING', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'DRAFT',
    `human_approver_hash` VARCHAR(64) NULL,
    `approved_at` DATETIME NULL,
    `start_time` DATETIME NULL,
    `end_time` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Campaign Analytics Events (Funnel stages)
CREATE TABLE IF NOT EXISTS `growth_campaign_events` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `campaign_id` BIGINT UNSIGNED NOT NULL,
    `customer_hash` VARCHAR(64) NOT NULL,
    `event_type` ENUM(
        'eligible',
        'queued',
        'sent',
        'delivered',
        'clicked',
        'converted',
        'failed',
        'unsubscribed'
    ) NOT NULL,
    `idempotency_key` VARCHAR(128) NOT NULL UNIQUE,
    `metadata_json` JSON NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_camp_event` (`campaign_id`, `event_type`),
    INDEX `idx_cust_event` (`customer_hash`, `event_type`),
    CONSTRAINT `fk_gce_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `growth_campaigns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. High-Entropy Referral Registry (Store hash only)
CREATE TABLE IF NOT EXISTS `growth_referrals` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code_hash` VARCHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 of high-entropy referral code',
    `referrer_customer_hash` VARCHAR(64) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `redemption_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `max_redemptions` INT UNSIGNED NOT NULL DEFAULT 10,
    `expires_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_referrer` (`referrer_customer_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Referral Redemptions (Order-linked, anti-self-referral)
CREATE TABLE IF NOT EXISTS `growth_referral_redemptions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `referral_id` BIGINT UNSIGNED NOT NULL,
    `referee_customer_hash` VARCHAR(64) NOT NULL,
    `order_hash` VARCHAR(64) NOT NULL UNIQUE COMMENT 'One referral redemption per order',
    `qualification_state` ENUM('PENDING_DELIVERY', 'QUALIFIED', 'REVERSED_REFUND', 'REJECTED') NOT NULL DEFAULT 'PENDING_DELIVERY',
    `benefit_points` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_referee` (`referee_customer_hash`),
    CONSTRAINT `fk_grr_referral` FOREIGN KEY (`referral_id`) REFERENCES `growth_referrals` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Append-Only Customer Loyalty Ledger
CREATE TABLE IF NOT EXISTS `growth_loyalty_ledger` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entry_uuid` VARCHAR(64) NOT NULL UNIQUE,
    `customer_hash` VARCHAR(64) NOT NULL,
    `entry_type` ENUM(
        'EARNED_ORDER_COMPLETED',
        'EARNED_REFERRAL_QUALIFIED',
        'REDEEMED_DISCOUNT',
        'REVERSAL_REFUNDED_ORDER',
        'EXPIRED_ADJUSTMENT'
    ) NOT NULL,
    `points_delta` INT NOT NULL COMMENT 'Positive for earned, negative for redemption or reversal',
    `reference_order_hash` VARCHAR(64) NULL,
    `rule_version` VARCHAR(32) NOT NULL DEFAULT 'v1',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_customer_loyalty` (`customer_hash`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Verified Customer Feedback & Insights
CREATE TABLE IF NOT EXISTS `growth_feedback_insights` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `customer_hash` VARCHAR(64) NOT NULL,
    `order_hash` VARCHAR(64) NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL COMMENT '1 to 5',
    `sentiment` ENUM('POSITIVE', 'NEUTRAL', 'NEGATIVE') NOT NULL,
    `feedback_text` TEXT NULL,
    `is_moderated` TINYINT(1) NOT NULL DEFAULT 0,
    `is_verified_purchase` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_customer_order_feedback` (`customer_hash`, `order_hash`),
    INDEX `idx_sentiment_rating` (`sentiment`, `rating`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
