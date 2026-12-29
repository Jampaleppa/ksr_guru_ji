-- ============================================================================
-- Stage 7 — Student, Public Office and Emergency Directory (Staging Only)
-- ============================================================================
-- Version: 0.7.0
-- Date: 28 December 2026
--
-- STAGING ONLY — Do not apply to the KSR GURU JI production website,
-- production database, payment settings, seller settings, QR codes or
-- customer records without a separately reviewed change and explicit approval.
-- MySQL migrations require a dedicated staging database and were not executed
-- as part of this documentation update.
--
-- Deploy the updated package separately from the existing marketplace.
-- Web root must be public/ only.
-- Use the separate KSR AI staging MySQL database from previous stages.
-- Apply migrations 003 through 006, then this migration.
--
-- Seed statements are included and are idempotent using uq_directory_source_title.
-- Set PUBLIC_DIRECTORY_ENABLED=true only after migration succeeds and an
-- administrator reviews the records.
-- ============================================================================

-- ── Directory records table (staging only) ──────────────────────────────────

CREATE TABLE IF NOT EXISTS `ai_public_directory` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

    `title` VARCHAR(255) NOT NULL,
    `category` ENUM('education','scholarships','jobs_skills','offices','public_services','emergency') NOT NULL DEFAULT 'public_services',
    `source_title` VARCHAR(255) NOT NULL COMMENT 'Official government/institution source this record was copied from',
    `source_url` VARCHAR(2048) NOT NULL COMMENT 'URL of the official source (read-only discovery link)',
    `destination_url` VARCHAR(2048) DEFAULT NULL COMMENT 'Official destination link or human-help contact',

    `location` VARCHAR(128) DEFAULT NULL,
    `description` TEXT DEFAULT NULL,
    `language` CHAR(5) DEFAULT 'en' COMMENT 'en | kn | en+kn',

    `status` ENUM('source_listed','official_source','verified','needs_review','rejected','archived') NOT NULL DEFAULT 'needs_review',

    -- Non-emergency phone/email are withheld publicly until status = verified
    -- (and review_expires_at is current). Emergency helplines under official_source
    -- may expose the published official number while review_expires_at is current.
    `phone` VARCHAR(32) DEFAULT NULL,
    `email` VARCHAR(191) DEFAULT NULL,

    `review_expires_at` DATE DEFAULT NULL COMMENT 'Max 365 days in future for verified',
    `reviewed_by` INT UNSIGNED DEFAULT NULL COMMENT 'Admin user id who last reviewed',
    `reviewer_notes` TEXT DEFAULT NULL COMMENT 'What was checked',

    `is_emergency` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Emergency hotline (e.g. 112, 1098)',

    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_directory_source_title` (`source_title`,`title`),
    KEY `idx_directory_status` (`status`),
    KEY `idx_directory_category` (`category`),
    KEY `idx_directory_location` (`location`),
    KEY `idx_directory_is_emergency` (`is_emergency`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Audit log for directory admin reviews (staging only) ────────────────────

CREATE TABLE IF NOT EXISTS `ai_directory_audit_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

    `item_id` INT UNSIGNED NOT NULL,
    `action` ENUM('review','edit_contact','edit_url','archive','restore') NOT NULL DEFAULT 'review',
    `old_status` ENUM('source_listed','official_source','verified','needs_review','rejected','archived') DEFAULT NULL,
    `new_status` ENUM('source_listed','official_source','verified','needs_review','rejected','archived') DEFAULT NULL,
    `admin_id` INT UNSIGNED DEFAULT NULL,
    `reviewer_notes` TEXT DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,

    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    KEY `idx_audit_item` (`item_id`),
    KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Idempotent staging seed for official-source directory records ───────────
-- Non-emergency phone/email are NOT seeded except where verified by KSR staff.
-- The Gajendragad Tahsildar listing publishes no phone number, so none is seeded.

INSERT INTO `ai_public_directory`
    (`title`, `category`, `source_title`, `source_url`, `destination_url`,
     `location`, `description`, `language`, `status`, `phone`, `email`,
     `review_expires_at`, `reviewed_by`, `reviewer_notes`, `is_emergency`)
VALUES
    -- Emergency helplines (official_source, exposed as per spec)
    ('Emergency Response 112 (India)', 'emergency', 'Ministry of Home Affairs — ERSS 112', 'https://www.mha.gov.in/sites/default/files/AREnglish_24032026.pdf', 'tel:112',
     'India', 'India single emergency number for police, fire and ambulance. KSR GURU JI is not an emergency dispatcher.', 'en+kn', 'official_source', '112', NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Published official government source. Not a KSR dispatch service.', 1),
    ('Child Helpline 1098', 'emergency', 'Ministry of Home Affairs — Child Helpline', 'https://www.mha.gov.in/MHA1/Par2017/pdfs/par2026-pdfs/LS24032026/5252.pdf', 'tel:1098',
     'India', '24/7 Child Helpline integrated with ERSS 112.', 'en+kn', 'official_source', '1098', NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Published official government source.', 1),
    ('Women Helpline 181', 'emergency', 'Press Information Bureau — Women / Senior Citizens', 'https://www.pib.gov.in/PressReleasePage.aspx?PRID=2355644&lang=2&reg=48', 'tel:181',
     'India', 'Women in distress. Specialist contact; does not replace 112.', 'en+kn', 'official_source', '181', NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Published official government guidance.', 1),
    ('Senior Citizens Helpline 14567 (Elderline)', 'emergency', 'Press Information Bureau — Women / Senior Citizens', 'https://www.pib.gov.in/PressReleasePage.aspx?PRID=2355644&lang=2&reg=48', 'tel:14567',
     'India', 'Senior-citizen assistance. Specialist contact; does not replace 112.', 'en+kn', 'official_source', '14567', NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Published official government guidance.', 1),
    ('Cyber Financial Fraud Helpline 1930', 'emergency', 'Indian Cyber Crime Coordination Centre (I4C)', 'https://cybercrime.gov.in/', 'tel:1930',
     'India', 'National Cyber Crime Reporting Portal directs financial cyber-fraud victims to 1930.', 'en+kn', 'official_source', '1930', NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Published official government source.', 1),

    -- Government portals (official_source — links only, no non-emergency phone/email)
    ('National Scholarship Portal', 'scholarships', 'National Scholarship Portal', 'https://scholarships.gov.in/', 'https://scholarships.gov.in/',
     'India', 'Current cycle, eligibility and student application portal.', 'en', 'official_source', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Official starting source.', 0),
    ('Karnataka School Examination & Assessment Board (KSEAB)', 'education', 'Karnataka School Examination and Assessment Board', 'https://kseab.karnataka.gov.in/', 'https://kseab.karnataka.gov.in/',
     'Karnataka', 'Official board notices and exam-result navigation. No individual student-result lookup.', 'en+kn', 'official_source', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Official starting source.', 0),
    ('Seva Sindhu — Karnataka Citizen Services', 'public_services', 'Seva Sindhu, Government of Karnataka', 'https://sevasindhu.karnataka.gov.in/Sevasindhu/English', 'https://sevasindhu.karnataka.gov.in/Sevasindhu/English',
     'Karnataka', 'Official state single-window portal.', 'en+kn', 'official_source', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Official starting source.', 0),
    ('myScheme — Central/State Schemes', 'scholarships', 'myScheme, Government of India', 'https://www.myscheme.gov.in/', 'https://www.myscheme.gov.in/',
     'India', 'Scheme search, eligibility and official application directions.', 'en', 'official_source', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Official starting source.', 0),
    ('National Career Service — Jobs & Skills', 'jobs_skills', 'National Career Service', 'https://www.ncs.gov.in/', 'https://www.ncs.gov.in/',
     'India', 'Employment, career and skills information.', 'en', 'official_source', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 365 DAY), NULL, 'Official starting source.', 0),

    -- Gadag district government-listed sources (source_listed — contacts withheld until verified)
    ('Gadag Government Offices & Directory', 'offices', 'Gadag District — Directory', 'https://gadag.nic.in/en/directory/', 'https://gadag.nic.in/en/directory/',
     'Gadag', 'Contact directory; review individual entries and freshness before publishing contact details.', 'en+kn', 'source_listed', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 180 DAY), NULL, 'Source-listed only; contacts withheld until KSR verification.', 0),
    ('Gadag Government Schools', 'education', 'Gadag District — Public Utility: Schools', 'https://gadag.nic.in/en/public-utility-category/schools/', 'https://gadag.nic.in/en/public-utility-category/schools/',
     'Gadag', 'Government-listed school discovery.', 'en+kn', 'source_listed', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 180 DAY), NULL, 'Source-listed only; contacts withheld until KSR verification.', 0),
    ('Gadag Government Colleges', 'education', 'Gadag District — Public Utility: Colleges', 'https://gadag.nic.in/en/public-utility-category/colleges/', 'https://gadag.nic.in/en/public-utility-category/colleges/',
     'Gadag', 'Government-listed college discovery.', 'en+kn', 'source_listed', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 180 DAY), NULL, 'Source-listed only; contacts withheld until KSR verification.', 0),

    -- Gajendragad Tahsildar listing (no phone published by the official source — none seeded)
    ('Tahsildar Office — Gajendragad', 'offices', 'Gadag District — Tehsil / Taluk Listing', 'https://gadag.nic.in/en/tehsil/', NULL,
     'Gajendragad, Gadag', 'Taluk listing only. The official source does not publish a phone number or full street address; none is seeded.', 'en+kn', 'source_listed', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 180 DAY), NULL, 'Source-listed only; no phone number seeded (official source publishes none).', 0)

ON DUPLICATE KEY UPDATE
    `category`        = VALUES(`category`),
    `source_url`      = VALUES(`source_url`),
    `destination_url` = VALUES(`destination_url`),
    `location`        = VALUES(`location`),
    `description`     = VALUES(`description`),
    `language`        = VALUES(`language`),
    `status`          = VALUES(`status`),
    `phone`           = VALUES(`phone`),
    `email`           = VALUES(`email`),
    `review_expires_at` = VALUES(`review_expires_at`),
    `reviewer_notes`  = VALUES(`reviewer_notes`),
    `is_emergency`    = VALUES(`is_emergency`),
    `updated_at`      = CURRENT_TIMESTAMP;

-- ── Feature flag (disabled by default — staging only) ───────────────────────

CREATE TABLE IF NOT EXISTS `ai_feature_flags` (
    `flag_name` VARCHAR(128) NOT NULL,
    `enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `description` VARCHAR(255) DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`flag_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ai_feature_flags` (`flag_name`, `enabled`, `description`)
VALUES ('public_directory', 0, 'Stage 7 Student, Public Office and Emergency Directory — disabled until staging review and explicit approval')
ON DUPLICATE KEY UPDATE
    `description` = VALUES(`description`),
    `updated_at`  = CURRENT_TIMESTAMP;

-- ============================================================================
-- END OF STAGE 7 MIGRATION
-- ============================================================================
