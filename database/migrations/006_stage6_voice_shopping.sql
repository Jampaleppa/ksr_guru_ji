-- database/migrations/006_stage6_voice_shopping.sql
-- Stage 6: Voice Bridge and WhatsApp Shopping
--
-- STAGING ONLY. Do NOT apply to the existing KSR GURU JI production
-- marketplace database. Run on a dedicated staging database only, after
-- 005_stage5_communications.sql.
--
-- Feature flags are inserted DISABLED by default. Do not enable until
-- staging sign-off and explicit approval.

-- WhatsApp shopping command aliases / recent search results per WhatsApp contact.
-- Results and carts are associated with a WhatsApp contact (recipient), not
-- shared between recipients.
CREATE TABLE IF NOT EXISTS `ai_wa_search_results` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `contact_id` VARCHAR(64) NOT NULL COMMENT 'WhatsApp contact / phone number identifier',
    `query` VARCHAR(255) NOT NULL COMMENT 'Raw customer search query',
    `marketplace_response_json` LONGTEXT NOT NULL COMMENT 'Read-only staging marketplace API response (raw)',
    `fetched_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` TIMESTAMP NOT NULL COMMENT 'Search results expire after 30 minutes',
    PRIMARY KEY (`id`),
    KEY `idx_contact_fetched` (`contact_id`, `fetched_at`),
    KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recipient-specific cart (staging draft only, never a live order).
CREATE TABLE IF NOT EXISTS `ai_wa_cart` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `contact_id` VARCHAR(64) NOT NULL COMMENT 'WhatsApp contact / phone number identifier',
    `sku` VARCHAR(64) NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `price_paise` INT UNSIGNED NOT NULL COMMENT 'Integer paise price from marketplace revalidation',
    `qty` INT UNSIGNED NOT NULL DEFAULT 1,
    `seller_ref` VARCHAR(128) DEFAULT NULL,
    `seller_name` VARCHAR(128) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_contact_sku` (`contact_id`, `sku`),
    KEY `idx_contact` (`contact_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Staging order draft (status = staging_draft_only). Not a live order.
CREATE TABLE IF NOT EXISTS `ai_wa_order_drafts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `contact_id` VARCHAR(64) NOT NULL COMMENT 'WhatsApp contact / phone number identifier',
    `delivery_area` VARCHAR(128) DEFAULT NULL COMMENT 'Staging delivery area (e.g. Gajendragad)',
    `platform_fee_paise` INT UNSIGNED NOT NULL DEFAULT 500 COMMENT 'Local platform fee ₹5 in paise',
    `delivery_fee_paise` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Gajendragad staging delivery ₹15 = 1500 paise',
    `subtotal_paise` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Sum of cart line prices in paise',
    `total_paise` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'subtotal + platform + delivery fee',
    `status` VARCHAR(32) NOT NULL DEFAULT 'staging_draft_only',
    `confirmed_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'When customer ran CONFIRM',
    `revalidated_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Last stock/price revalidation time',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_contact_latest_draft` (`contact_id`),
    KEY `idx_contact` (`contact_id`),
    KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- WhatsApp shopping feature flags (STAGING ONLY).
CREATE TABLE IF NOT EXISTS `ai_feature_flags` (
    `name` VARCHAR(64) NOT NULL,
    `enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ai_feature_flags` (`name`, `enabled`) VALUES
    ('whatsapp_shopping', 0),
    ('voice_bridge', 0)
ON DUPLICATE KEY UPDATE `enabled` = VALUES(`enabled`);
