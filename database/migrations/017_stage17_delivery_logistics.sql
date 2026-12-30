-- ============================================================
-- KSR GURU JI — Stage 17 Delivery, Logistics & Fleet Management Migration
-- Adds delivery partner records, assignment, delivery status events,
-- proof-of-delivery references, COD collection ledger, route/fee planning
-- and failed-delivery handling.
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
-- Table: delivery_partners
-- Delivery partner records with verification status.
-- Stores only metadata; precise location stored in separate
-- secured location service. No customer PII in this table.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `delivery_partners` (
  `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `partner_uid`           VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique partner identifier',
  `display_name`          VARCHAR(120)    NOT NULL COMMENT 'Partner display name',
  `phone_hash`            CHAR(64)        NOT NULL COMMENT 'SHA-256 hash of phone; no raw PII',
  `email_hash`            CHAR(64)        DEFAULT NULL COMMENT 'SHA-256 hash of email',
  `vehicle_type`          ENUM('bicycle','motorcycle','auto_rickshaw','van','truck','other') NOT NULL,
  `vehicle_registration`  VARCHAR(60)     DEFAULT NULL COMMENT 'Vehicle registration reference',
  `driving_licence_ref`   VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to verified licence',
  `insurance_ref`         VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to insurance verification',
  `verification_status`   ENUM('pending','verified','suspended','revoked') NOT NULL DEFAULT 'pending',
  `verified_at`           TIMESTAMP       NULL DEFAULT NULL COMMENT 'When all docs verified',
  `compliance_flags`      JSON            DEFAULT NULL COMMENT 'Local compliance checks; no raw docs',
  `is_active`             TINYINT(1)      NOT NULL DEFAULT 0 COMMENT 'Eligible for assignment',
  `rating`                DECIMAL(3,2)    DEFAULT NULL COMMENT 'Performance rating 0.00-5.00',
  `total_deliveries`      INT UNSIGNED    NOT NULL DEFAULT 0,
  `successful_deliveries` INT UNSIGNED    NOT NULL DEFAULT 0,
  `created_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_delivery_partners_uid` (`partner_uid`),
  KEY `idx_delivery_partners_status` (`verification_status`),
  KEY `idx_delivery_partners_active` (`is_active`),
  KEY `idx_delivery_partners_rating` (`rating`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Delivery partner metadata; location in secured service (staging only).';

-- --------------------------------------------------------
-- Table: delivery_assignments
-- Assignment of orders to delivery partners. Seller-ready
-- confirmation must precede dispatch. Order and payment
-- mutation kept out of delivery subsystem.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `delivery_assignments` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `assignment_uid`         VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique assignment identifier',
  `order_ref`              VARCHAR(128)    NOT NULL COMMENT 'Opaque reference to order',
  `partner_id`             BIGINT UNSIGNED NOT NULL COMMENT 'References delivery_partners.id',
  `seller_ref`             VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to seller',
  `assignment_type`        ENUM('standard','express','scheduled','cod','return') NOT NULL DEFAULT 'standard',
  `status`                 ENUM('pending','accepted','en_route','at_pickup','picked_up','en_route_delivery','delivered','failed','returned','cancelled') NOT NULL DEFAULT 'pending',
  `priority`               ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
  `pickup_location_ref`    VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to secured location service',
  `dropoff_location_ref`   VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to secured location service',
  `route_ref`              VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to route plan',
  `estimated_fee`          DECIMAL(10,2)   DEFAULT NULL COMMENT 'Estimated delivery fee; not hardcoded',
  `distance_km`            DECIMAL(8,2)    DEFAULT NULL COMMENT 'Estimated distance',
  `estimated_duration_min` INT UNSIGNED    DEFAULT NULL COMMENT 'Estimated duration in minutes',
  `assigned_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `accepted_at`            TIMESTAMP       NULL DEFAULT NULL,
  `picked_up_at`           TIMESTAMP       NULL DEFAULT NULL,
  `delivered_at`           TIMESTAMP       NULL DEFAULT NULL,
  `completed_at`           TIMESTAMP       NULL DEFAULT NULL,
  `cancelled_at`           TIMESTAMP       NULL DEFAULT NULL,
  `cancellation_reason`    VARCHAR(120)    DEFAULT NULL COMMENT 'No raw customer data',
  `created_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_delivery_assignments_uid` (`assignment_uid`),
  KEY `idx_delivery_assignments_order` (`order_ref`),
  KEY `idx_delivery_assignments_partner` (`partner_id`),
  KEY `idx_delivery_assignments_status` (`status`),
  KEY `idx_delivery_assignments_type` (`assignment_type`),
  KEY `idx_delivery_assignments_assigned` (`assigned_at`),
  CONSTRAINT `fk_delivery_assignments_partner` FOREIGN KEY (`partner_id`)
    REFERENCES `delivery_partners` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Order-to-partner delivery assignments (staging only).';

-- --------------------------------------------------------
-- Table: delivery_status_events
-- Immutable status events for delivery tracking. Each event
-- is append-only; no customer PII. Location references point
-- to secured location service.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `delivery_status_events` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_uid`              VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique event identifier',
  `assignment_id`          BIGINT UNSIGNED NOT NULL COMMENT 'References delivery_assignments.id',
  `event_type`             ENUM('assigned','accepted','en_route','arrived_pickup','picked_up','en_route_delivery','arrived_dropoff','delivered','failed','reattempt_scheduled','returned','cancelled') NOT NULL,
  `event_source`           ENUM('partner_app','dispatcher','system','customer','webhook') NOT NULL,
  `location_ref`           VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to secured location service',
  `notes`                  VARCHAR(255)    DEFAULT NULL COMMENT 'Operational notes; no secrets or PII',
  `metadata`               JSON            DEFAULT NULL COMMENT 'Structured event data; no raw PII',
  `occurred_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_delivery_status_events_uid` (`event_uid`),
  KEY `idx_delivery_status_events_assignment` (`assignment_id`),
  KEY `idx_delivery_status_events_type` (`event_type`),
  KEY `idx_delivery_status_events_source` (`event_source`),
  KEY `idx_delivery_status_events_occurred` (`occurred_at`),
  CONSTRAINT `fk_delivery_status_events_assignment` FOREIGN KEY (`assignment_id`)
    REFERENCES `delivery_assignments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Immutable delivery status event log (staging only).';

-- --------------------------------------------------------
-- Table: delivery_proofs
-- Proof-of-delivery references. Images/signatures stored in
-- encrypted object storage; table values are secure object
-- references, not raw files. No customer PII stored here.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `delivery_proofs` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `proof_uid`              VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique proof identifier',
  `assignment_id`          BIGINT UNSIGNED NOT NULL COMMENT 'References delivery_assignments.id',
  `proof_type`             ENUM('photo','signature','otp','barcode','nfc','other') NOT NULL,
  `object_ref`             VARCHAR(128)    NOT NULL COMMENT 'Encrypted object storage reference',
  `content_hash`           CHAR(64)        NOT NULL COMMENT 'SHA-256 of content for integrity',
  `captured_by_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to capturer (partner/customer)',
  `captured_at`            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `verified_at`            TIMESTAMP       NULL DEFAULT NULL COMMENT 'When verified by authorised personnel',
  `verification_status`    ENUM('pending','verified','rejected','disputed') NOT NULL DEFAULT 'pending',
  `verification_notes`     VARCHAR(255)    DEFAULT NULL COMMENT 'Verification notes; no PII',
  `created_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_delivery_proofs_uid` (`proof_uid`),
  KEY `idx_delivery_proofs_assignment` (`assignment_id`),
  KEY `idx_delivery_proofs_type` (`proof_type`),
  KEY `idx_delivery_proofs_status` (`verification_status`),
  KEY `idx_delivery_proofs_captured` (`captured_at`),
  CONSTRAINT `fk_delivery_proofs_assignment` FOREIGN KEY (`assignment_id`)
    REFERENCES `delivery_assignments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Proof-of-delivery secure references (staging only).';

-- --------------------------------------------------------
-- Table: cod_ledger
-- Cash-on-delivery collection ledger. Append-only financial
-- evidence. Reconciliation by authorised finance personnel
-- against actual handover and bank/cash records. Never infer
-- payment success from client-side event.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cod_ledger` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ledger_uid`             VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique ledger entry identifier',
  `assignment_id`          BIGINT UNSIGNED NOT NULL COMMENT 'References delivery_assignments.id',
  `partner_id`             BIGINT UNSIGNED NOT NULL COMMENT 'References delivery_partners.id',
  `order_ref`              VARCHAR(128)    NOT NULL COMMENT 'Opaque reference to order',
  `amount`                 DECIMAL(12,2)   NOT NULL COMMENT 'COD amount collected',
  `currency`               CHAR(3)         NOT NULL DEFAULT 'INR',
  `collection_method`      ENUM('cash','upi','card','wallet','other') NOT NULL DEFAULT 'cash',
  `transaction_ref`        VARCHAR(128)    DEFAULT NULL COMMENT 'External transaction reference',
  `collected_at`           TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `deposited_at`           TIMESTAMP       NULL DEFAULT NULL COMMENT 'When deposited to business account',
  `deposit_ref`            VARCHAR(128)    DEFAULT NULL COMMENT 'Bank deposit reference',
  `reconciliation_status`  ENUM('pending','matched','discrepancy','written_off') NOT NULL DEFAULT 'pending',
  `reconciled_by_ref`      VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to finance personnel',
  `reconciled_at`          TIMESTAMP       NULL DEFAULT NULL,
  `discrepancy_notes`      VARCHAR(255)    DEFAULT NULL COMMENT 'Reconciliation notes; no PII',
  `created_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cod_ledger_uid` (`ledger_uid`),
  KEY `idx_cod_ledger_assignment` (`assignment_id`),
  KEY `idx_cod_ledger_partner` (`partner_id`),
  KEY `idx_cod_ledger_order` (`order_ref`),
  KEY `idx_cod_ledger_status` (`reconciliation_status`),
  KEY `idx_cod_ledger_collected` (`collected_at`),
  CONSTRAINT `fk_cod_ledger_assignment` FOREIGN KEY (`assignment_id`)
    REFERENCES `delivery_assignments` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cod_ledger_partner` FOREIGN KEY (`partner_id`)
    REFERENCES `delivery_partners` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='COD collection ledger; append-only financial evidence (staging only).';

-- --------------------------------------------------------
-- Table: failed_deliveries
-- Failed delivery handling: re-attempt, return-to-seller,
-- partner reassignment. Tracks reason and resolution.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `failed_deliveries` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `failure_uid`            VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique failure identifier',
  `assignment_id`          BIGINT UNSIGNED NOT NULL COMMENT 'References delivery_assignments.id',
  `failure_reason`         ENUM('customer_unavailable','address_not_found','customer_refused','access_denied','payment_failed','damaged','other') NOT NULL,
  `attempt_number`         TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Which attempt this was',
  `max_attempts`           TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Configured max attempts',
  `resolution_action`      ENUM('reattempt','reassign_partner','return_to_seller','customer_reschedule','cancel') DEFAULT NULL,
  `next_attempt_at`        TIMESTAMP       NULL DEFAULT NULL COMMENT 'Scheduled re-attempt time',
  `reassigned_partner_id`  BIGINT UNSIGNED DEFAULT NULL COMMENT 'If reassigned',
  `return_initiated_at`    TIMESTAMP       NULL DEFAULT NULL,
  `return_completed_at`    TIMESTAMP       NULL DEFAULT NULL,
  `resolved_at`            TIMESTAMP       NULL DEFAULT NULL,
  `resolution_notes`       VARCHAR(255)    DEFAULT NULL COMMENT 'Resolution context; no PII',
  `created_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_failed_deliveries_uid` (`failure_uid`),
  KEY `idx_failed_deliveries_assignment` (`assignment_id`),
  KEY `idx_failed_deliveries_reason` (`failure_reason`),
  KEY `idx_failed_deliveries_action` (`resolution_action`),
  KEY `idx_failed_deliveries_next_attempt` (`next_attempt_at`),
  CONSTRAINT `fk_failed_deliveries_assignment` FOREIGN KEY (`assignment_id`)
    REFERENCES `delivery_assignments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_failed_deliveries_reassigned_partner` FOREIGN KEY (`reassigned_partner_id`)
    REFERENCES `delivery_partners` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Failed delivery handling and resolution (staging only).';

-- --------------------------------------------------------
-- Table: route_plans
-- Route and fee planning references. Uses approved mapping
-- provider. Estimated fee/time disclosed before checkout.
-- The ₹15 Gajendragad delivery fee is a business-rule reference,
-- not hardcoded; outside-city fees require approved distance/zone policy.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `route_plans` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `route_uid`              VARCHAR(128)    NOT NULL UNIQUE COMMENT 'Unique route identifier',
  `origin_location_ref`    VARCHAR(128)    NOT NULL COMMENT 'Opaque reference to secured location service',
  `destination_location_ref` VARCHAR(128)  NOT NULL COMMENT 'Opaque reference to secured location service',
  `distance_km`            DECIMAL(8,2)    NOT NULL,
  `estimated_duration_min` INT UNSIGNED    NOT NULL,
  `estimated_fee`          DECIMAL(10,2)   NOT NULL COMMENT 'Based on approved distance/zone policy',
  `zone_type`              ENUM('local','regional','intercity','custom') NOT NULL DEFAULT 'local',
  `provider_ref`           VARCHAR(128)    DEFAULT NULL COMMENT 'Mapping provider reference',
  `polyline_ref`           VARCHAR(128)    DEFAULT NULL COMMENT 'Opaque reference to route geometry',
  `is_active`              TINYINT(1)      NOT NULL DEFAULT 1,
  `expires_at`             TIMESTAMP       NULL DEFAULT NULL COMMENT 'Route validity',
  `created_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_route_plans_uid` (`route_uid`),
  KEY `idx_route_plans_origin` (`origin_location_ref`),
  KEY `idx_route_plans_destination` (`destination_location_ref`),
  KEY `idx_route_plans_zone` (`zone_type`),
  KEY `idx_route_plans_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Route and fee planning references (staging only).';

-- --------------------------------------------------------
-- Seed: Stage 17 feature flags — all DISABLED by default.
-- Enable individually only after security, privacy, operational
-- and end-to-end sign-off.
-- --------------------------------------------------------
INSERT IGNORE INTO `feature_flags` (`name`, `description`, `is_enabled`, `scope`) VALUES
  ('ai_delivery_partner_registration_enabled', 'Enable delivery partner registration/verification (staging only)', 0, 'staging_only'),
  ('ai_delivery_dispatch_enabled', 'Enable dispatch assignment workflow (staging only)', 0, 'staging_only'),
  ('ai_delivery_status_tracking_enabled', 'Enable delivery status event tracking (staging only)', 0, 'staging_only'),
  ('ai_delivery_proof_enabled', 'Enable proof-of-delivery references (staging only)', 0, 'staging_only'),
  ('ai_cod_ledger_enabled', 'Enable COD collection ledger (staging only)', 0, 'staging_only'),
  ('ai_failed_delivery_handling_enabled', 'Enable failed delivery/return handling (staging only)', 0, 'staging_only'),
  ('ai_route_fee_planning_enabled', 'Enable route/fee planning (staging only)', 0, 'staging_only'),
  ('ai_gps_location_enabled', 'Enable GPS/location integration (staging only)', 0, 'staging_only');

SET FOREIGN_KEY_CHECKS = 1;
-- End of 017_stage17_delivery_logistics.sql