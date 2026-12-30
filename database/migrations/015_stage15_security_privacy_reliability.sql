-- ============================================================
-- KSR GURU JI — Stage 15 Security, Privacy & Reliability Centre Migration
-- Adds governance foundations for security events, privacy requests,
-- access reviews, incident handling and reliability monitoring.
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
-- Table: security_events
-- Immutable record of security-relevant events from trusted sources.
-- Stores opaque subject, actor, resource and integration references.
-- No passwords, OTPs, access tokens, API secrets, card data or raw
-- customer contact lists are stored in this table.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_events` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_uid`          VARCHAR(128)    NOT NULL UNIQUE COMMENT 'External or internal event id for idempotency and replay protection',
  `event_type`         VARCHAR(60)     NOT NULL COMMENT 'e.g. auth_failure, privilege_escalation, anomalous_access, config_change, data_exfiltration_attempt, integration_anomaly',
  `severity`           ENUM('info','low','medium','high','critical') NOT NULL DEFAULT 'info',
  `source`             VARCHAR(128)    NOT NULL COMMENT 'Trusted event source identifier (e.g. auth_service, api_gateway, waf, siem_feed)',
  `actor_ref`          VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to the actor (user, service, IP); no PII',
  `subject_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to the affected subject (user, resource, tenant)',
  `resource_ref`       VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to the target resource',
  `integration_ref`    VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to the integration involved (e.g. payment_gateway, whatsapp, email_provider)',
  `metadata`           JSON            DEFAULT NULL COMMENT 'Structured event context; must not contain secrets, tokens, passwords or raw PII',
  `received_at`        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the event was received by the collector',
  `occurred_at`        TIMESTAMP       NOT NULL COMMENT 'When the event actually occurred (source timestamp)',
  `correlation_id`     VARCHAR(128)    DEFAULT NULL COMMENT 'Links related events across sources',
  `signature_verified` TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = event signature verified from trusted source',
  `status`             ENUM('new','triaged','investigating','contained','resolved','false_positive') NOT NULL DEFAULT 'new',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_events_uid` (`event_uid`),
  KEY `idx_security_events_type` (`event_type`),
  KEY `idx_security_events_severity` (`severity`),
  KEY `idx_security_events_source` (`source`),
  KEY `idx_security_events_actor` (`actor_ref`),
  KEY `idx_security_events_subject` (`subject_ref`),
  KEY `idx_security_events_integration` (`integration_ref`),
  KEY `idx_security_events_status` (`status`),
  KEY `idx_security_events_occurred` (`occurred_at`),
  KEY `idx_security_events_correlation` (`correlation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Immutable security event log from trusted sources (staging only).';

-- --------------------------------------------------------
-- Table: incidents
-- Incident records opened from security events or manual reports.
-- Tracks ownership, containment, resolution and evidence.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `incidents` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `incident_uid`       VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique incident identifier',
  `title`              VARCHAR(255)    NOT NULL COMMENT 'Brief incident title',
  `description`        TEXT            DEFAULT NULL COMMENT 'Detailed description; no secrets or raw PII',
  `severity`           ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  `status`             ENUM('open','triaged','investigating','contained','resolved','closed') NOT NULL DEFAULT 'open',
  `source_event_uid`   VARCHAR(128)    DEFAULT NULL COMMENT 'Reference to originating security_events.event_uid',
  `owner_ref`          VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to incident owner (responder)',
  `opened_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `triaged_at`         TIMESTAMP       NULL DEFAULT NULL,
  `contained_at`       TIMESTAMP       NULL DEFAULT NULL,
  `resolved_at`        TIMESTAMP       NULL DEFAULT NULL,
  `closed_at`          TIMESTAMP       NULL DEFAULT NULL,
  `resolution_summary` TEXT            DEFAULT NULL COMMENT 'Resolution evidence and actions taken; no secrets',
  `lessons_learned`    TEXT            DEFAULT NULL COMMENT 'Post-incident review notes',
  `created_at`         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_incidents_uid` (`incident_uid`),
  KEY `idx_incidents_severity` (`severity`),
  KEY `idx_incidents_status` (`status`),
  KEY `idx_incidents_source_event` (`source_event_uid`),
  KEY `idx_incidents_owner` (`owner_ref`),
  KEY `idx_incidents_opened` (`opened_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Incident response records (staging only).';

-- --------------------------------------------------------
-- Table: privacy_requests
-- Tracks privacy requests (access, rectification, erasure, portability,
-- restriction, objection) with identity verification and evidence.
-- Does not promise deletion where a lawful retention obligation applies.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `privacy_requests` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_uid`         VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique request identifier',
  `request_type`        ENUM('access','rectification','erasure','portability','restriction','objection') NOT NULL,
  `subject_ref`         VARCHAR(128)    NOT NULL COMMENT 'Opaque reference to the data subject',
  `status`              ENUM('received','identity_verified','in_review','fulfilled','partially_fulfilled','rejected','withdrawn') NOT NULL DEFAULT 'received',
  `identity_verified`   TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = identity verification completed',
  `verification_method` VARCHAR(60)     DEFAULT NULL COMMENT 'Method used for identity verification',
  `verification_ref`    VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to verification evidence',
  `legal_basis`         VARCHAR(128)    DEFAULT NULL COMMENT 'Applicable legal basis (e.g. GDPR Art. 15, CCPA §1798.100)',
  `retention_obligation` TINYINT(1)     NOT NULL DEFAULT 0 COMMENT '1 = lawful retention obligation applies; erasure may be partial',
  `retention_reason`    VARCHAR(255)    DEFAULT NULL COMMENT 'Reason for retention obligation if applicable',
  `fulfilment_evidence` TEXT            DEFAULT NULL COMMENT 'Evidence of fulfilment; no raw personal data',
  `requested_at`        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `verified_at`         TIMESTAMP       NULL DEFAULT NULL,
  `completed_at`        TIMESTAMP       NULL DEFAULT NULL,
  `reviewer_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to reviewer',
  `notes`               TEXT            DEFAULT NULL COMMENT 'Internal review notes; no secrets or raw PII',
  `created_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_privacy_requests_uid` (`request_uid`),
  KEY `idx_privacy_requests_type` (`request_type`),
  KEY `idx_privacy_requests_status` (`status`),
  KEY `idx_privacy_requests_subject` (`subject_ref`),
  KEY `idx_privacy_requests_requested` (`requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Privacy request tracking with identity verification and evidence (staging only).';

-- --------------------------------------------------------
-- Table: access_reviews
-- Periodic admin/role access reviews with evidence and approvals.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `access_reviews` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `review_uid`          VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique review identifier',
  `review_type`         ENUM('periodic','on_demand','post_incident','role_change') NOT NULL DEFAULT 'periodic',
  `scope`               VARCHAR(255)    NOT NULL COMMENT 'Scope of review (e.g. admin_roles, privileged_access, integration_keys)',
  `status`              ENUM('scheduled','in_progress','completed','requires_action') NOT NULL DEFAULT 'scheduled',
  `reviewer_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to reviewer',
  `approver_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to independent approver for sensitive changes',
  `scheduled_at`        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `started_at`          TIMESTAMP       NULL DEFAULT NULL,
  `completed_at`        TIMESTAMP       NULL DEFAULT NULL,
  `findings_summary`    TEXT            DEFAULT NULL COMMENT 'Summary of findings; no secrets',
  `actions_required`    TEXT            DEFAULT NULL COMMENT 'Required remediation actions',
  `evidence_refs`       JSON            DEFAULT NULL COMMENT 'Opaque references to review evidence',
  `created_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_access_reviews_uid` (`review_uid`),
  KEY `idx_access_reviews_type` (`review_type`),
  KEY `idx_access_reviews_status` (`status`),
  KEY `idx_access_reviews_reviewer` (`reviewer_ref`),
  KEY `idx_access_reviews_scheduled` (`scheduled_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Admin/role access review records (staging only).';

-- --------------------------------------------------------
-- Table: backup_runs
-- Evidence of backup execution, encryption and restore tests.
-- Does not store backup credentials or raw backup data.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `backup_runs` (
  `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_uid`               VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique backup run identifier',
  `backup_type`           ENUM('full','incremental','differential','log') NOT NULL DEFAULT 'full',
  `scope`                 VARCHAR(255)    NOT NULL COMMENT 'What was backed up (e.g. database, object_store, config)',
  `status`                ENUM('scheduled','running','completed','failed','partial') NOT NULL DEFAULT 'scheduled',
  `storage_ref`           VARCHAR(255)    DEFAULT NULL COMMENT 'Opaque reference to encrypted backup location',
  `encryption_verified`   TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = encryption at rest verified',
  `integrity_verified`    TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = integrity check (checksum/hash) passed',
  `size_bytes`            BIGINT UNSIGNED DEFAULT NULL COMMENT 'Backup size in bytes',
  `duration_seconds`      INT UNSIGNED    DEFAULT NULL COMMENT 'Backup duration',
  `started_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at`          TIMESTAMP       NULL DEFAULT NULL,
  `restore_tested`        TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = restore tested in isolated environment',
  `restore_test_ref`      VARCHAR(128)    DEFAULT NULL COMMENT 'Reference to restore test evidence',
  `error_message`         TEXT            DEFAULT NULL COMMENT 'Error details if failed; no secrets',
  `created_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_backup_runs_uid` (`run_uid`),
  KEY `idx_backup_runs_type` (`backup_type`),
  KEY `idx_backup_runs_status` (`status`),
  KEY `idx_backup_runs_started` (`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Backup execution evidence and restore test records (staging only).';

-- --------------------------------------------------------
-- Table: integration_health_checks
-- Health check records for external integrations.
-- Does not expose credentials or raw provider responses.
-- Does not infer payment success from health status.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `integration_health_checks` (
  `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `check_uid`             VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique check identifier',
  `integration_ref`       VARCHAR(128)    NOT NULL COMMENT 'Opaque reference to the integration (e.g. payment_gateway, whatsapp, email, maps)',
  `check_type`            ENUM('api_connectivity','authentication','rate_limit','latency','data_quality','configuration') NOT NULL DEFAULT 'api_connectivity',
  `status`                ENUM('healthy','degraded','unhealthy','unknown') NOT NULL DEFAULT 'unknown',
  `latency_ms`            INT UNSIGNED    DEFAULT NULL COMMENT 'Response latency in milliseconds',
  `error_code`            VARCHAR(60)     DEFAULT NULL COMMENT 'Provider error code if any; no raw response body',
  `error_category`        VARCHAR(60)     DEFAULT NULL COMMENT 'Classification: transient, permanent, configuration, rate_limit',
  `checked_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `next_check_at`         TIMESTAMP       NULL DEFAULT NULL COMMENT 'Scheduled next check',
  `details`               JSON            DEFAULT NULL COMMENT 'Structured health details; no credentials or raw responses',
  `created_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_integration_health_uid` (`check_uid`),
  KEY `idx_integration_health_integration` (`integration_ref`),
  KEY `idx_integration_health_status` (`status`),
  KEY `idx_integration_health_checked` (`checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Integration health monitoring records (staging only).';

-- --------------------------------------------------------
-- Seed: Stage 15 feature flags — all DISABLED by default.
-- Enable only after staging review, security sign-off, threat modelling,
-- privacy review, access-control tests, restore drills and explicit approval.
-- --------------------------------------------------------
INSERT IGNORE INTO `feature_flags` (`name`, `description`, `is_enabled`, `scope`) VALUES
  ('ai_security_events_enabled', 'Enable security event ingestion and processing (staging only)', 0, 'staging_only'),
  ('ai_incident_management_enabled', 'Enable incident tracking and response workflow (staging only)', 0, 'staging_only'),
  ('ai_privacy_requests_enabled', 'Enable privacy request tracking and fulfilment (staging only)', 0, 'staging_only'),
  ('ai_access_reviews_enabled', 'Enable periodic access review workflow (staging only)', 0, 'staging_only'),
  ('ai_backup_monitoring_enabled', 'Enable backup run evidence and restore test tracking (staging only)', 0, 'staging_only'),
  ('ai_integration_health_enabled', 'Enable integration health check monitoring (staging only)', 0, 'staging_only'),
  ('ai_security_alerts_enabled', 'Enable security alert dispatch (staging only)', 0, 'staging_only'),
  ('ai_credential_rotation_enabled', 'Enable automated credential rotation (staging only)', 0, 'staging_only');

SET FOREIGN_KEY_CHECKS = 1;
-- End of 015_stage15_security_privacy_reliability.sql