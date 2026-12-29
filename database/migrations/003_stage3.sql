-- ============================================================
-- KSR GURU JI — Stage 3 Commerce / Tool Integration Migration
-- Adds controlled agent tools and a marketplace gateway boundary
-- so the AI layer does not directly modify the production marketplace.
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
-- Table: feature_flags
-- Global feature switches. All Stage 3 commerce/tool
-- integrations stay OFF until the staging migration, API
-- authentication, role-based access, consent, audit, rate
-- limits, monitoring and rollback plan are tested.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `feature_flags` (
  `id`              int(11)      NOT NULL AUTO_INCREMENT,
  `name`            varchar(100) NOT NULL UNIQUE COMMENT 'Flag key, e.g. ai_commerce_gateway_enabled',
  `description`     varchar(255) DEFAULT NULL,
  `is_enabled`      tinyint(1)   NOT NULL DEFAULT 0 COMMENT '0 = disabled (default), 1 = enabled',
  `scope`           enum('all','staging_only','production_disabled') NOT NULL DEFAULT 'staging_only',
  `enabled_by`      int(11)      DEFAULT NULL COMMENT 'User who enabled the flag',
  `enabled_at`      datetime     DEFAULT NULL,
  `updated_at`      timestamp    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_feature_flags_name` (`name`),
  KEY `idx_feature_flags_enabled` (`is_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Feature flags. Stage 3 commerce tools are disabled by default.';

-- --------------------------------------------------------
-- Table: commerce_gateway_audit
-- Audit trail for every call that crosses the commerce
-- gateway boundary between the AI layer and the marketplace.
-- Immutable: rows are inserted, never updated or deleted.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `commerce_gateway_audit` (
  `id`                int(11)     NOT NULL AUTO_INCREMENT,
  `gateway_call_id`   varchar(64) NOT NULL UNIQUE COMMENT 'Unique idempotency id for the gateway call',
  `agent_name`        varchar(100) DEFAULT NULL COMMENT 'AI agent that initiated the call',
  `tool_name`         varchar(100) NOT NULL COMMENT 'Controlled tool being invoked',
  `action`            varchar(60) NOT NULL COMMENT 'lookup | reserve | cancel | refund | sync',
  `target`            varchar(100) NOT NULL COMMENT 'Marketplace system being reached',
  `environment`       enum('staging','production') NOT NULL DEFAULT 'staging' COMMENT 'Must be staging unless explicitly approved',
  `request_payload`   longtext    DEFAULT NULL COMMENT 'Sanitised request (no passwords, OTPs, bank credentials)',
  `response_payload`  longtext    DEFAULT NULL COMMENT 'Sanitised response',
  `http_status`       int(11)     DEFAULT NULL,
  `result`            enum('ok','staged','escalated','rejected','error') NOT NULL DEFAULT 'rejected',
  `risk_level`        enum('low','medium','high') NOT NULL DEFAULT 'medium',
  `requires_approval` tinyint(1)  NOT NULL DEFAULT 1 COMMENT '1 = needs human approval before any production effect',
  `approved_by`       int(11)     DEFAULT NULL COMMENT 'Human approver user id',
  `approved_at`       datetime    DEFAULT NULL,
  `created_at`        timestamp   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gateway_call_id` (`gateway_call_id`),
  KEY `idx_gateway_audit_agent`   (`agent_name`),
  KEY `idx_gateway_audit_tool`    (`tool_name`),
  KEY `idx_gateway_audit_action`  (`action`),
  KEY `idx_gateway_audit_target`  (`target`),
  KEY `idx_gateway_audit_env`     (`environment`),
  KEY `idx_gateway_audit_result`  (`result`),
  KEY `idx_gateway_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Immutable audit trail for AI-to-marketplace gateway calls. Staging environment only.';

-- --------------------------------------------------------
-- Table: demo_marketplace_orders
-- Demo marketplace path. Records exist ONLY in staging and
-- represent synthetic demo orders that the AI/tool layer may
-- create and stage. Never confused with real customer orders.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `demo_marketplace_orders` (
  `id`                int(11)     NOT NULL AUTO_INCREMENT,
  `order_uid`         varchar(64) NOT NULL UNIQUE COMMENT 'DEMO-{date}-{random}, never a real order id',
  `session_token`     varchar(128) DEFAULT NULL COMMENT 'AI session that created the demo order',
  `agent_name`        varchar(100) DEFAULT NULL,
  `product_code`      varchar(60) DEFAULT NULL COMMENT 'Demo product code, not a real SKU',
  `product_name`      varchar(200) DEFAULT NULL,
  `quantity`          int(11)     NOT NULL DEFAULT 1,
  `price_paise`       bigint(20)  NOT NULL DEFAULT 0 COMMENT 'Synthetic demo price in paise',
  `currency`          varchar(8)  NOT NULL DEFAULT 'INR',
  `status`            enum('staged','approved','cancelled','rejected') NOT NULL DEFAULT 'staged',
  `gateway_audit_id`  int(11)     DEFAULT NULL COMMENT 'Link to commerce_gateway_audit row',
  `customer_note`     text        DEFAULT NULL COMMENT 'Demo customer note; no real personal data',
  `created_at`        timestamp   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        timestamp   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_demo_order_uid` (`order_uid`),
  KEY `idx_demo_session`     (`session_token`),
  KEY `idx_demo_agent`       (`agent_name`),
  KEY `idx_demo_status`      (`status`),
  KEY `idx_demo_created`     (`created_at`),
  CONSTRAINT `fk_demo_gateway_audit` FOREIGN KEY (`gateway_audit_id`)
    REFERENCES `commerce_gateway_audit` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Demo marketplace orders (staging only). Synthetic data, never real customer orders.';

-- --------------------------------------------------------
-- Seed: feature flags for Stage 3 — all DISABLED by default.
-- Enable only after staging review and explicit approval.
-- --------------------------------------------------------
INSERT IGNORE INTO `feature_flags` (`name`, `description`, `is_enabled`, `scope`) VALUES
  ('ai_commerce_gateway_enabled', 'Allow AI agents to call the commerce gateway (staging only)', 0, 'staging_only'),
  ('ai_demo_marketplace_orders_enabled', 'Allow AI agents to create staged demo marketplace orders', 0, 'staging_only'),
  ('ai_controlled_tools_enabled', 'Allow controlled agent tool execution', 0, 'staging_only');

SET FOREIGN_KEY_CHECKS = 1;
-- End of 003_stage3.sql
