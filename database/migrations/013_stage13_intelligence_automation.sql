-- ============================================================================
-- Stage 13: Intelligence & Automation Centre Migration
-- Migration: 013_stage13_intelligence_automation.sql
--
-- PURPOSE:
-- Central automation event intake, idempotent task queue, rule definitions,
-- operational metric snapshots, and bilingual complaint triage.
--
-- SECURITY & COMPLIANCE:
-- - Opaque references used everywhere; minimal metadata.
-- - No raw health data, payment credentials, Aadhaar, or full transcripts.
-- - AI proposals are advisory; mutations require human approval gates.
-- - Idempotency keys prevent duplicate processing.
-- ============================================================================

-- 1. Automation Event Registry (Inbound trusted operational signals)
CREATE TABLE IF NOT EXISTS `intel_events` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` VARCHAR(64) NOT NULL UNIQUE,
    `idempotency_key` VARCHAR(128) NOT NULL UNIQUE,
    `event_source` VARCHAR(64) NOT NULL COMMENT 'e.g. order_service, delivery_gateway, stock_monitor',
    `event_type` VARCHAR(64) NOT NULL COMMENT 'e.g. STOCK_BELOW_RESERVE, DELIVERY_DELAYED, COMPLAINT_RECEIVED',
    `entity_ref_hash` VARCHAR(128) NOT NULL,
    `payload_json` JSON NOT NULL COMMENT 'Schema-validated, size-limited minimal payload',
    `processing_status` ENUM('RECEIVED', 'TRIAGED', 'QUEUED', 'PROCESSED', 'FAILED', 'DEAD_LETTER') NOT NULL DEFAULT 'RECEIVED',
    `retry_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_source_type` (`event_source`, `event_type`),
    INDEX `idx_proc_status` (`processing_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Automation Task Queue (Controlled execution with human approval gates)
CREATE TABLE IF NOT EXISTS `intel_task_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `task_ref` VARCHAR(64) NOT NULL UNIQUE,
    `event_uuid` VARCHAR(64) NOT NULL,
    `assigned_agent` VARCHAR(64) NOT NULL COMMENT 'e.g. triage_agent, stock_adviser, support_router',
    `action_name` VARCHAR(128) NOT NULL,
    `priority` ENUM('LOW', 'NORMAL', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'NORMAL',
    `requires_human_approval` TINYINT(1) NOT NULL DEFAULT 1,
    `approval_state` ENUM('PENDING_APPROVAL', 'APPROVED', 'REJECTED', 'AUTO_PERMITTED') NOT NULL DEFAULT 'PENDING_APPROVAL',
    `approved_by_hash` VARCHAR(64) NULL,
    `execution_state` ENUM('QUEUED', 'IN_PROGRESS', 'COMPLETED', 'FAILED') NOT NULL DEFAULT 'QUEUED',
    `execution_result_json` JSON NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_agent_state` (`assigned_agent`, `execution_state`),
    INDEX `idx_approval` (`requires_human_approval`, `approval_state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Automation Rule Definitions
CREATE TABLE IF NOT EXISTS `intel_rule_definitions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rule_key` VARCHAR(64) NOT NULL UNIQUE,
    `name` VARCHAR(128) NOT NULL,
    `trigger_event_type` VARCHAR(64) NOT NULL,
    `condition_json` JSON NOT NULL,
    `action_template_json` JSON NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
    `requires_review` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Operational Metric Snapshots & Anomaly Tracking
CREATE TABLE IF NOT EXISTS `intel_metric_snapshots` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `snapshot_ref` VARCHAR(64) NOT NULL UNIQUE,
    `metric_key` VARCHAR(64) NOT NULL,
    `window_type` ENUM('HOURLY', 'DAILY', 'WEEKLY') NOT NULL DEFAULT 'DAILY',
    `recorded_value` DECIMAL(14, 4) NOT NULL,
    `threshold_value` DECIMAL(14, 4) NULL,
    `anomaly_detected` TINYINT(1) NOT NULL DEFAULT 0,
    `metadata_json` JSON NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_metric_window` (`metric_key`, `window_type`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Bilingual Complaint & Escalation Triage Logs
CREATE TABLE IF NOT EXISTS `intel_complaint_triage` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_ref` VARCHAR(64) NOT NULL UNIQUE,
    `customer_hash` VARCHAR(64) NOT NULL,
    `order_hash` VARCHAR(64) NULL,
    `language` ENUM('KANNADA', 'ENGLISH', 'BILINGUAL', 'OTHER') NOT NULL DEFAULT 'KANNADA',
    `category` VARCHAR(64) NOT NULL,
    `ai_assessment_summary` TEXT NULL,
    `human_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `assigned_team` VARCHAR(64) NOT NULL DEFAULT 'SUPPORT_OPS',
    `status` ENUM('OPEN', 'IN_REVIEW', 'RESOLVED', 'CLOSED') NOT NULL DEFAULT 'OPEN',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_status_lang` (`status`, `language`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
