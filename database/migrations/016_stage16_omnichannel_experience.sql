-- ============================================================
-- KSR GURU JI — Stage 16 Omnichannel Customer Experience Centre Migration
-- Adds unified support workflow across website/app chat, WhatsApp,
-- voice/callback and human support. Kannada and English first-class.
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
-- Table: support_threads
-- Unified support thread across all channels (web chat, WhatsApp,
-- voice/callback, email). One thread per customer issue.
-- Stores opaque customer, consent, provider and content references.
-- Does not store raw phone numbers or message bodies.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `support_threads` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `thread_uid`          VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique thread identifier',
  `customer_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to customer; NULL = anonymous',
  `channel`             ENUM('web_chat','whatsapp','voice_callback','email','sms') NOT NULL,
  `language`            ENUM('en','kn') NOT NULL DEFAULT 'en' COMMENT 'Kannada (kn) or English (en)',
  `category`            ENUM('order','delivery','payment','product','account','technical','complaint','privacy','other') NOT NULL DEFAULT 'other',
  `priority`            ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  `status`              ENUM('open','in_progress','waiting_customer','waiting_human','resolved','closed') NOT NULL DEFAULT 'open',
  `consent_ref`         VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to channel consent record',
  `provider_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to provider conversation (e.g. WhatsApp conversation_id)',
  `assigned_agent_ref`  VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to assigned human agent',
  `ai_confidence`       DECIMAL(3,2)    DEFAULT NULL COMMENT 'AI classification confidence 0.00-1.00',
  `ai_suggested_category` ENUM('order','delivery','payment','product','account','technical','complaint','privacy','other') DEFAULT NULL,
  `resolution_code`     VARCHAR(60)     DEFAULT NULL COMMENT 'Standardised resolution code',
  `feedback_score`      TINYINT UNSIGNED DEFAULT NULL COMMENT 'Customer satisfaction 1-5; not required for service',
  `feedback_comment`    TEXT            DEFAULT NULL COMMENT 'Optional customer feedback',
  `opened_at`           TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `first_response_at`   TIMESTAMP       NULL DEFAULT NULL,
  `resolved_at`         TIMESTAMP       NULL DEFAULT NULL,
  `closed_at`           TIMESTAMP       NULL DEFAULT NULL,
  `created_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_support_threads_uid` (`thread_uid`),
  KEY `idx_support_threads_customer` (`customer_ref`),
  KEY `idx_support_threads_channel` (`channel`),
  KEY `idx_support_threads_status` (`status`),
  KEY `idx_support_threads_priority` (`priority`),
  KEY `idx_support_threads_category` (`category`),
  KEY `idx_support_threads_agent` (`assigned_agent_ref`),
  KEY `idx_support_threads_opened` (`opened_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Unified support threads across all channels (staging only).';

-- --------------------------------------------------------
-- Table: support_messages
-- Message metadata for each support thread. Content is stored
-- in a separately controlled encrypted content store; this table
-- holds only opaque content_ref values. No raw message bodies,
-- phone numbers, payment credentials, OTPs, passwords or full
-- card/bank details.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `support_messages` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `message_uid`         VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique message identifier',
  `thread_id`           BIGINT UNSIGNED NOT NULL COMMENT 'References support_threads.id',
  `direction`           ENUM('inbound','outbound') NOT NULL,
  `sender_type`         ENUM('customer','ai_agent','human_agent','system') NOT NULL,
  `sender_ref`          VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to sender',
  `content_ref`         VARCHAR(128)    NOT NULL COMMENT 'Opaque reference to encrypted content store',
  `content_type`        ENUM('text','template','media','location','contact','interactive') NOT NULL DEFAULT 'text',
  `language`            ENUM('en','kn') NOT NULL DEFAULT 'en',
  `ai_generated`        TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = AI suggested/generated response',
  `ai_confidence`       DECIMAL(3,2)    DEFAULT NULL COMMENT 'AI confidence if AI-generated',
  `template_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Reference to approved template if used',
  `provider_message_id` VARCHAR(128)    DEFAULT NULL COMMENT 'Provider message ID (e.g. WhatsApp message ID)',
  `status`              ENUM('sent','delivered','read','failed') NOT NULL DEFAULT 'sent',
  `error_code`          VARCHAR(60)     DEFAULT NULL COMMENT 'Error code if failed; no raw error details',
  `sent_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `delivered_at`        TIMESTAMP       NULL DEFAULT NULL,
  `read_at`             TIMESTAMP       NULL DEFAULT NULL,
  `created_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_support_messages_uid` (`message_uid`),
  KEY `idx_support_messages_thread` (`thread_id`),
  KEY `idx_support_messages_direction` (`direction`),
  KEY `idx_support_messages_sender` (`sender_type`),
  KEY `idx_support_messages_status` (`status`),
  KEY `idx_support_messages_sent` (`sent_at`),
  CONSTRAINT `fk_support_messages_thread` FOREIGN KEY (`thread_id`)
    REFERENCES `support_threads` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Support message metadata; content in encrypted store (staging only).';

-- --------------------------------------------------------
-- Table: support_handoffs
-- Records of human handover events with reason, assignment
-- and audit trail. Escalation triggers: explicit request,
-- low AI confidence, payment/refund/account issues,
-- safety/health/legal matters, privacy requests, unresolved complaints.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `support_handoffs` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `handoff_uid`         VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique handoff identifier',
  `thread_id`           BIGINT UNSIGNED NOT NULL COMMENT 'References support_threads.id',
  `from_agent_ref`      VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to previous agent (AI or human)',
  `to_agent_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to new human agent',
  `reason`              ENUM('explicit_request','low_confidence','payment_issue','refund_issue','account_issue','safety_health_legal','privacy_request','unresolved_complaint','supervisor_escalation','other') NOT NULL,
  `ai_confidence_at_handoff` DECIMAL(3,2) DEFAULT NULL COMMENT 'AI confidence at time of handoff',
  `supervisor_ref`      VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to supervisor if escalated',
  `handoff_notes`       TEXT            DEFAULT NULL COMMENT 'Handoff context; no secrets or raw PII',
  `accepted_at`         TIMESTAMP       NULL DEFAULT NULL COMMENT 'When new agent accepted',
  `completed_at`        TIMESTAMP       NULL DEFAULT NULL COMMENT 'When handoff resolved',
  `created_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_support_handoffs_uid` (`handoff_uid`),
  KEY `idx_support_handoffs_thread` (`thread_id`),
  KEY `idx_support_handoffs_reason` (`reason`),
  KEY `idx_support_handoffs_to_agent` (`to_agent_ref`),
  KEY `idx_support_handoffs_created` (`created_at`),
  CONSTRAINT `fk_support_handoffs_thread` FOREIGN KEY (`thread_id`)
    REFERENCES `support_threads` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Human handoff records with reason and audit trail (staging only).';

-- --------------------------------------------------------
-- Table: support_feedback
-- Customer satisfaction feedback linked to thread resolution.
-- Does not condition service on feedback.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `support_feedback` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `feedback_uid`        VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique feedback identifier',
  `thread_id`           BIGINT UNSIGNED NOT NULL COMMENT 'References support_threads.id',
  `customer_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to customer',
  `score`               TINYINT UNSIGNED NOT NULL COMMENT 'Satisfaction score 1-5',
  `comment`             TEXT            DEFAULT NULL COMMENT 'Optional free-text feedback',
  `resolution_helpful`  TINYINT(1)      DEFAULT NULL COMMENT 'Was the resolution helpful?',
  `response_timely`     TINYINT(1)      DEFAULT NULL COMMENT 'Was the response timely?',
  `agent_courteous`     TINYINT(1)      DEFAULT NULL COMMENT 'Was the agent courteous?',
  `submitted_at`        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_support_feedback_uid` (`feedback_uid`),
  KEY `idx_support_feedback_thread` (`thread_id`),
  KEY `idx_support_feedback_score` (`score`),
  KEY `idx_support_feedback_submitted` (`submitted_at`),
  CONSTRAINT `fk_support_feedback_thread` FOREIGN KEY (`thread_id`)
    REFERENCES `support_threads` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Customer satisfaction feedback (staging only).';

-- --------------------------------------------------------
-- Table: channel_consents
-- Channel-specific consent records (WhatsApp opt-in, voice callback
-- consent, etc.). Explicit consent, verified opt-in, opt-out suppression.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `channel_consents` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `consent_uid`         VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique consent identifier',
  `customer_ref`        VARCHAR(128)    NOT NULL COMMENT 'Opaque reference to customer',
  `channel`             ENUM('whatsapp','voice_callback','email','sms','push') NOT NULL,
  `status`              ENUM('pending','verified','opted_out','expired','revoked') NOT NULL DEFAULT 'pending',
  `consent_method`      ENUM('explicit_opt_in','double_opt_in','verbal','web_form','api') NOT NULL,
  `verified_at`         TIMESTAMP       NULL DEFAULT NULL COMMENT 'When consent was verified',
  `opted_out_at`        TIMESTAMP       NULL DEFAULT NULL COMMENT 'When customer opted out',
  `expires_at`          TIMESTAMP       NULL DEFAULT NULL COMMENT 'Consent expiry if applicable',
  `provider_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to provider consent record',
  `metadata`            JSON            DEFAULT NULL COMMENT 'Consent context; no raw PII',
  `created_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_channel_consents_uid` (`consent_uid`),
  KEY `idx_channel_consents_customer` (`customer_ref`),
  KEY `idx_channel_consents_channel` (`channel`),
  KEY `idx_channel_consents_status` (`status`),
  KEY `idx_channel_consents_verified` (`verified_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Channel-specific consent records (staging only).';

-- --------------------------------------------------------
-- Seed: Stage 16 feature flags — all DISABLED by default.
-- Enable only after security review and explicit staging approval.
-- --------------------------------------------------------
INSERT IGNORE INTO `feature_flags` (`name`, `description`, `is_enabled`, `scope`) VALUES
  ('ai_omnichannel_inbox_enabled', 'Enable unified inbox foundation (staging only)', 0, 'staging_only'),
  ('ai_web_chat_enabled', 'Enable website/app chat channel (staging only)', 0, 'staging_only'),
  ('ai_whatsapp_inbound_enabled', 'Enable WhatsApp inbound processing (staging only)', 0, 'staging_only'),
  ('ai_whatsapp_outbound_enabled', 'Enable WhatsApp outbound with approved templates (staging only)', 0, 'staging_only'),
  ('ai_voice_callback_enabled', 'Enable voice callback workflow (staging only)', 0, 'staging_only'),
  ('ai_human_handoff_enabled', 'Enable human handoff workflow (staging only)', 0, 'staging_only'),
  ('ai_support_ai_suggestions_enabled', 'Enable AI answer suggestions from approved knowledge (staging only)', 0, 'staging_only'),
  ('ai_support_feedback_enabled', 'Enable customer satisfaction feedback (staging only)', 0, 'staging_only'),
  ('ai_kannada_support_enabled', 'Enable Kannada language support (staging only)', 0, 'staging_only');

SET FOREIGN_KEY_CHECKS = 1;
-- End of 016_stage16_omnichannel_experience.sql