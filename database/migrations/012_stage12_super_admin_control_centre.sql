-- ============================================================================
-- Stage 12: Super Admin & Control Centre Migration
-- Migration: 012_stage12_super_admin_control_centre.sql
--
-- PURPOSE:
-- Central governance, role templates, permissions, audit events,
-- agent registry, and privileged change dual-approval workflow.
--
-- SECURITY & COMPLIANCE:
-- - Append-only audit logs with correlation IDs.
-- - No plaintext passwords, OTPs, or financial secrets.
-- - Maker-checker rule: a requester cannot approve their own change.
-- - Role templates are definitions, not active accounts.
-- ============================================================================

-- 1. Governance Role Templates
CREATE TABLE IF NOT EXISTS `gov_roles` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `role_name` VARCHAR(64) NOT NULL UNIQUE,
    `description` VARCHAR(255) NOT NULL,
    `is_system_reserved` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed standard role templates
INSERT IGNORE INTO `gov_roles` (`role_name`, `description`) VALUES
('super_admin', 'Platform governance and approved privileged administration'),
('operations_manager', 'Operational visibility and incident handling'),
('support_agent', 'Customer support functions only'),
('finance_reviewer', 'Payment and settlement review'),
('security_auditor', 'Security and audit visibility'),
('read_only_auditor', 'Read-only audit access');

-- 2. Permissions Registry
CREATE TABLE IF NOT EXISTS `gov_permissions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `permission_key` VARCHAR(128) NOT NULL UNIQUE,
    `module` VARCHAR(64) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Role-Permission Mappings
CREATE TABLE IF NOT EXISTS `gov_role_permissions` (
    `role_id` BIGINT UNSIGNED NOT NULL,
    `permission_id` BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`role_id`, `permission_id`),
    CONSTRAINT `fk_grp_role` FOREIGN KEY (`role_id`) REFERENCES `gov_roles` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_grp_perm` FOREIGN KEY (`permission_id`) REFERENCES `gov_permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Subject Role Assignments (Opaque subject hashes)
CREATE TABLE IF NOT EXISTS `gov_subject_roles` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `subject_hash` VARCHAR(64) NOT NULL COMMENT 'Opaque reference to authenticated user or service principal',
    `role_id` BIGINT UNSIGNED NOT NULL,
    `assigned_by_hash` VARCHAR(64) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `expires_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_subject_active` (`subject_hash`, `is_active`),
    CONSTRAINT `fk_gsr_role` FOREIGN KEY (`role_id`) REFERENCES `gov_roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Append-Only Audit Event Log
CREATE TABLE IF NOT EXISTS `gov_audit_events` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_id` VARCHAR(64) NOT NULL UNIQUE,
    `correlation_id` VARCHAR(64) NOT NULL,
    `actor_hash` VARCHAR(64) NOT NULL COMMENT 'Opaque actor ID or service identifier',
    `action` VARCHAR(128) NOT NULL,
    `resource_type` VARCHAR(64) NOT NULL,
    `resource_ref_hash` VARCHAR(128) NOT NULL,
    `ip_context_hash` VARCHAR(64) NULL,
    `result` ENUM('SUCCESS', 'FAILURE', 'FORBIDDEN', 'EXCEPTION') NOT NULL,
    `metadata_json` JSON NULL COMMENT 'Strictly minimal context; no PII/credentials',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_correlation` (`correlation_id`),
    INDEX `idx_actor_time` (`actor_hash`, `created_at`),
    INDEX `idx_action_res` (`action`, `resource_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. AI Agent Registry & Operational Status
CREATE TABLE IF NOT EXISTS `gov_agent_registry` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `agent_key` VARCHAR(64) NOT NULL UNIQUE,
    `agent_name` VARCHAR(128) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `version` VARCHAR(32) NOT NULL DEFAULT '1.0.0',
    `status` ENUM('ACTIVE', 'DEGRADED', 'DISABLED', 'TESTING') NOT NULL DEFAULT 'DISABLED',
    `allowed_tools_json` JSON NULL,
    `last_heartbeat_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Privileged Change Dual-Approval Queue (Maker-Checker)
CREATE TABLE IF NOT EXISTS `gov_change_approvals` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `change_ref` VARCHAR(64) NOT NULL UNIQUE,
    `target_resource` VARCHAR(64) NOT NULL,
    `target_ref` VARCHAR(128) NOT NULL,
    `action_proposed` VARCHAR(128) NOT NULL,
    `payload_json` JSON NOT NULL,
    `status` ENUM('PENDING', 'APPROVED', 'REJECTED', 'APPLIED', 'FAILED') NOT NULL DEFAULT 'PENDING',
    `maker_hash` VARCHAR(64) NOT NULL,
    `checker_hash` VARCHAR(64) NULL,
    `rejection_reason` VARCHAR(255) NULL,
    `approved_at` DATETIME NULL,
    `applied_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
