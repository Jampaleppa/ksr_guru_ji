-- ============================================================
-- KSR GURU JI — Stage 5 Communications Migration
-- Adds communication records, WhatsApp policy/template registry,
-- webhook security and customer service window/consent controls
-- so customer-support channels run through policy-checked,
-- consent-gated inbound/outbound processing.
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
-- Table: communications
-- Inbound and outbound communication records across
-- customer-support channels (WhatsApp, telehealth, SMS, email).
-- Each record represents one message/event handled through the
-- controlled worker. No raw one-time codes, credentials or bank
-- details are stored here; message bodies may contain customer data
-- and are treated as personal data (staging: synthetic only).
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `communications` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid`              VARCHAR(64)     NOT NULL UNIQUE COMMENT 'External/provider message id or internal uid, idempotency key',
  `channel`          ENUM('whatsapp','telehealth','sms','email','webchat') NOT NULL DEFAULT 'whatsapp' COMMENT 'Channel the message arrived on or was sent over',
  `direction`        ENUM('inbound','outbound') NOT NULL COMMENT 'inbound = customer -> platform, outbound = platform -> customer',
  `user_id`          BIGINT UNSIGNED DEFAULT NULL COMMENT 'Links to users.id; NULL when the customer is not yet identified',
  `conversation_id`  VARCHAR(128)    DEFAULT NULL COMMENT 'Conversation thread id so related messages stay together',
  `message_type`     ENUM('text','image','audio','video','document','location','contact','system','template') NOT NULL DEFAULT 'text',
  `body`             TEXT            DEFAULT NULL COMMENT 'Message body (personal data, staging synthetic only)',
  `status`           ENUM('received','queued','processing','sent','delivered','read','failed','blocked','rejected') NOT NULL DEFAULT 'received',
  `policy_result`    ENUM('allowed','blocked','flagged','needs_review') NOT NULL DEFAULT 'allowed' COMMENT 'Result of the policy/consent gate for this message',
  `webhook_verified` TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = inbound webhook signature verified before processing',
  `service_window_ok` TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1 = message fell within the customer service window',
  `consent_ok`       TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = customer consent recorded for this channel/direction',
  `error_code`       VARCHAR(40)     DEFAULT NULL COMMENT 'Provider or gateway error code when status is failed/rejected',
  `provider`         VARCHAR(60)     DEFAULT NULL COMMENT 'Provider used, e.g. meta_whatsapp, telehealth_api',
  `provider_message_id` VARCHAR(128) DEFAULT NULL COMMENT 'Provider-assigned message id for delivery tracking',
  `created_at`       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_communications_uid` (`uid`),
  KEY `idx_communications_user` (`user_id`),
  KEY `idx_communications_channel` (`channel`),
  KEY `idx_communications_direction` (`direction`),
  KEY `idx_communications_status` (`status`),
  KEY `idx_communications_policy` (`policy_result`),
  KEY `idx_communications_created` (`created_at`),
  CONSTRAINT `fk_communications_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Communication records across customer-support channels (staging only).';

-- --------------------------------------------------------
-- Table: whatsapp_policy_templates
-- WhatsApp policy/template registry. Templates define what may be
-- sent, under which policy category, and whether they require
-- customer consent or fall inside the 24-hour service window.
-- Only approved, synthetic template names are registered here.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `whatsapp_policy_templates` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `template_name`    VARCHAR(100)   NOT NULL UNIQUE COMMENT 'Approved WhatsApp template name (synthetic/staging only)',
  `namespace`        VARCHAR(100)   DEFAULT NULL COMMENT 'WhatsApp business namespace the template belongs to',
  `category`         ENUM('marketing','utility','authentication','service') NOT NULL DEFAULT 'service' COMMENT 'WhatsApp message template category',
  `language`         VARCHAR(10)    NOT NULL DEFAULT 'en' COMMENT 'Template language code',
  `components`       JSON           DEFAULT NULL COMMENT 'Template body/button components, no secrets',
  `requires_consent` TINYINT(1)     NOT NULL DEFAULT 0 COMMENT '1 = customer consent must be recorded before sending',
  `inside_service_window_only` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = may only be sent inside the customer service window unless consented',
  `approval_status`   ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' COMMENT 'WhatsApp template approval status',
  `is_active`        TINYINT(1)     NOT NULL DEFAULT 0 COMMENT '1 = template may be used',
  `created_at`       TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_template_name` (`template_name`),
  KEY `idx_template_category` (`category`),
  KEY `idx_template_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='WhatsApp policy/template registry (staging only, synthetic template names).';

-- --------------------------------------------------------
-- Table: whatsapp_webhook_security
-- Audit of every inbound WhatsApp webhook event: signature
-- verification result, replay detection and source validation.
-- Immutable: rows are inserted, never updated or deleted.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `whatsapp_webhook_security` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `webhook_id`       VARCHAR(128)   NOT NULL UNIQUE COMMENT 'Webhook event id for idempotency/replay detection',
  `event_type`       VARCHAR(60)    NOT NULL COMMENT 'messages, message_status, template_status, etc.',
  `source`           VARCHAR(128)   DEFAULT NULL COMMENT 'Provider webhook source (e.g. Meta webhook id)',
  `signature`        VARCHAR(255)   NOT NULL COMMENT 'Inbound webhook signature/header value',
  `signature_valid`  TINYINT(1)     NOT NULL DEFAULT 0 COMMENT '1 = HMAC signature verified',
  `replay_detected`  TINYINT(1)     NOT NULL DEFAULT 0 COMMENT '1 = duplicate webhook id already processed',
  `ip_address`       VARCHAR(45)    DEFAULT NULL COMMENT 'Source IP of the webhook call',
  `user_agent`       VARCHAR(255)   DEFAULT NULL,
  `payload_hash`     VARCHAR(128)   DEFAULT NULL COMMENT 'Hash of the sanitised payload (no secrets)',
  `processed_at`     TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status`           ENUM('accepted','rejected','quarantined') NOT NULL DEFAULT 'accepted',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_webhook_id` (`webhook_id`),
  KEY `idx_webhook_event` (`event_type`),
  KEY `idx_webhook_status` (`status`),
  KEY `idx_webhook_processed` (`processed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Audit of inbound WhatsApp webhook events (signature verification + replay detection).';

-- --------------------------------------------------------
-- Table: customer_service_window
-- Customer service window and consent controls. Records the
-- last inbound message timestamp per customer (start of the
-- 24-hour WhatsApp service window) and whether consent has
-- been given for outbound messages on each channel.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customer_service_window` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`          BIGINT UNSIGNED NOT NULL UNIQUE COMMENT 'Links to users.id',
  `last_inbound_at`  TIMESTAMP       NULL DEFAULT NULL COMMENT 'Timestamp of the last inbound message; starts the 24h service window',
  `window_expires_at` TIMESTAMP      NULL DEFAULT NULL COMMENT 'Computed end of the service window (last_inbound_at + 24h)',
  `consent_whatsapp` TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = customer consented to outbound WhatsApp messages',
  `consent_sms`      TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = customer consented to outbound SMS',
  `consent_email`    TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = customer consented to outbound email',
  `consent_version`  VARCHAR(20)     DEFAULT NULL COMMENT 'Version of consent terms accepted',
  `consent_given_at` TIMESTAMP       NULL DEFAULT NULL COMMENT 'When the customer gave consent',
  `opted_out_at`     TIMESTAMP       NULL DEFAULT NULL COMMENT 'When the customer opted out of outbound messages',
  `created_at`       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_service_window_user` (`user_id`),
  KEY `idx_window_expires` (`window_expires_at`),
  KEY `idx_window_consent` (`consent_whatsapp`,`consent_sms`,`consent_email`),
  CONSTRAINT `fk_service_window_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Customer service window and outbound consent controls (staging only).';

-- --------------------------------------------------------
-- Seed: WhatsApp policy templates (synthetic, staging only).
-- All templates are inactive by default until reviewed.
-- --------------------------------------------------------
INSERT IGNORE INTO `whatsapp_policy_templates`
  (`template_name`, `namespace`, `category`, `language`, `components`, `requires_consent`, `inside_service_window_only`, `approval_status`, `is_active`) VALUES
  ('ksr_order_update', 'ksr_guru_ji', 'utility', 'en',
   '{"body":"Your KSR GURU JI order {{1}} is {{2}}."}', 0, 1, 'approved', 0),
  ('ksr_appointment_reminder', 'ksr_guru_ji', 'utility', 'en',
   '{"body":"Reminder: your {{1}} appointment on {{2}} at {{3}}."}', 0, 1, 'approved', 0),
  ('ksr_promo_weekly', 'ksr_guru_ji', 'marketing', 'en',
   '{"body":"This week at KSR GURU JI: {{1}}."}', 1, 1, 'approved', 0);

-- --------------------------------------------------------
-- Seed: Stage 5 feature flags — all DISABLED by default.
-- Enable only after staging review, API authentication,
-- role-based access, consent, audit, rate limits, monitoring
-- and rollback testing, and with explicit approval.
-- --------------------------------------------------------
INSERT IGNORE INTO `feature_flags` (`name`, `description`, `is_enabled`, `scope`) VALUES
  ('ai_whatsapp_inbound_enabled', 'Allow inbound WhatsApp webhook processing (staging only)', 0, 'staging_only'),
  ('ai_whatsapp_outbound_enabled', 'Allow outbound WhatsApp message processing (staging only)', 0, 'staging_only'),
  ('ai_consent_required_for_outbound', 'Require customer consent before outbound messages (staging only)', 0, 'staging_only'),
  ('ai_service_window_enforcement', 'Enforce customer service window gates (staging only)', 0, 'staging_only');

SET FOREIGN_KEY_CHECKS = 1;
-- End of 005_stage5_communications.sql
