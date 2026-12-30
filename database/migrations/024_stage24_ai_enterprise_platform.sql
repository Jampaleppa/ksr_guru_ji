-- ============================================================
-- KSR GURU JI — Stage 24: AI Enterprise Platform
-- Version: 1.0.0 | MySQL 8.0+
-- ============================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;
SET collation_connection = 'utf8mb4_unicode_ci';

-- ── ROLES & PERMISSIONS ──────────────────────────────────────

CREATE TABLE IF NOT EXISTS `ai_roles` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(50)  NOT NULL UNIQUE,
  `label`       VARCHAR(100) NOT NULL,
  `level`       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `permissions` JSON         DEFAULT NULL,
  `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `ai_roles` (`name`, `label`, `level`) VALUES
('super_admin',      'Super Admin',      1),
('administrator',    'Administrator',    2),
('manager',          'Manager',          3),
('employee',         'Employee',         4),
('delivery_partner', 'Delivery Partner', 5),
('customer',         'Customer',         6),
('guest',            'Guest',            7);

-- ── USERS ────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `ai_users` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `uuid`            CHAR(36)     NOT NULL UNIQUE,
  `name`            VARCHAR(150) NOT NULL,
  `email`           VARCHAR(255) DEFAULT NULL UNIQUE,
  `phone`           VARCHAR(20)  DEFAULT NULL UNIQUE,
  `password_hash`   VARCHAR(255) NOT NULL,
  `avatar`          VARCHAR(500) DEFAULT NULL,
  `role_id`         INT UNSIGNED NOT NULL DEFAULT 6,
  `is_active`       TINYINT(1)   NOT NULL DEFAULT 1,
  `is_verified`     TINYINT(1)   NOT NULL DEFAULT 0,
  `otp_code`        VARCHAR(10)  DEFAULT NULL,
  `otp_expires`     TIMESTAMP    NULL DEFAULT NULL,
  `remember_token`  VARCHAR(255) DEFAULT NULL,
  `login_attempts`  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`    TIMESTAMP    NULL DEFAULT NULL,
  `last_login`      TIMESTAMP    NULL DEFAULT NULL,
  `preferences`     JSON         DEFAULT NULL,
  `created_at`      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`role_id`) REFERENCES `ai_roles`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── AI CHAT HISTORY ──────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `ai_chat_sessions` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `uuid`          CHAR(36)      NOT NULL UNIQUE,
  `user_id`       INT UNSIGNED  DEFAULT NULL,
  `session_token` VARCHAR(128)  NOT NULL,
  `category`      ENUM('student','official','personal','general') DEFAULT 'general',
  `title`         VARCHAR(255)  DEFAULT 'New Conversation',
  `status`        ENUM('active','archived','deleted') DEFAULT 'active',
  `message_count` INT UNSIGNED  NOT NULL DEFAULT 0,
  `metadata`      JSON          DEFAULT NULL,
  `created_at`    TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `ai_users`(`id`) ON DELETE SET NULL,
  INDEX `idx_user_status` (`user_id`, `status`),
  INDEX `idx_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_chat_messages` (
  `id`          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `session_id`  INT UNSIGNED    NOT NULL,
  `role`        ENUM('user','assistant','system') NOT NULL,
  `content`     TEXT            NOT NULL,
  `tokens_used` INT UNSIGNED    DEFAULT 0,
  `model`       VARCHAR(50)     DEFAULT NULL,
  `metadata`    JSON            DEFAULT NULL,
  `created_at`  TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`session_id`) REFERENCES `ai_chat_sessions`(`id`) ON DELETE CASCADE,
  INDEX `idx_session_created` (`session_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── AI TOOLS & AGENTS ────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `ai_tools` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(100) NOT NULL UNIQUE,
  `label`       VARCHAR(150) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `config`      JSON         DEFAULT NULL,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `ai_tools` (`name`, `label`, `description`, `config`) VALUES
('web_search',     'Web Search',         'Search the web for current information',    '{}'),
('calculator',     'Calculator',         'Perform mathematical calculations',         '{}'),
('code_executor',  'Code Executor',      'Execute code snippets safely',              '{}'),
('file_analyzer',  'File Analyzer',      'Analyze uploaded files',                    '{}'),
('translate',      'Translator',         'Translate text between languages',          '{}'),
('summarizer',     'Summarizer',         'Summarize long text content',               '{}');

CREATE TABLE IF NOT EXISTS `ai_agents` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(100) NOT NULL UNIQUE,
  `label`       VARCHAR(150) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `system_prompt` LONGTEXT    DEFAULT NULL,
  `tools`       JSON         DEFAULT NULL,
  `model`       VARCHAR(50)  DEFAULT 'gemini-2.0-flash',
  `temperature` DECIMAL(3,2) DEFAULT 0.70,
  `max_tokens`  INT UNSIGNED DEFAULT 4096,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `ai_agents` (`name`, `label`, `description`, `system_prompt`, `tools`, `model`, `temperature`, `max_tokens`) VALUES
('general_assistant',    'General Assistant',    'General purpose AI assistant',    'You are a helpful AI assistant.',    '["web_search","calculator"]', 'gemini-2.0-flash', 0.70, 4096),
('student_tutor',        'Student Tutor',        'Helps students with studies',     'You are a patient tutor for students.',  '["web_search","calculator"]', 'gemini-2.0-flash', 0.50, 4096),
('code_helper',          'Code Helper',          'Programming assistant',           'You are an expert programmer.',          '["code_executor","web_search"]', 'gemini-2.0-flash', 0.30, 8192),
('business_advisor',     'Business Advisor',     'Business strategy consultant',    'You are a business consultant.',         '["web_search","calculator"]', 'gemini-2.0-flash', 0.60, 4096),
('support_agent',        'Support Agent',        'Customer support specialist',     'You are a helpful support agent.',       '["web_search"]', 'gemini-2.0-flash', 0.40, 4096);

-- ── AI CATEGORIES (for UI panels) ────────────────────────────

CREATE TABLE IF NOT EXISTS `ai_categories` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(50)  NOT NULL UNIQUE,
  `label`       VARCHAR(100) NOT NULL,
  `icon`        VARCHAR(50)  DEFAULT NULL,
  `description` TEXT         DEFAULT NULL,
  `agent_id`    INT UNSIGNED DEFAULT NULL,
  `sort_order`  INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`agent_id`) REFERENCES `ai_agents`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `ai_categories` (`name`, `label`, `icon`, `description`, `agent_id`, `sort_order`) VALUES
('student',    'Student',    'fas fa-graduation-cap', 'Study help, homework, explanations', (SELECT id FROM ai_agents WHERE name='student_tutor'), 1),
('official',   'Official',   'fas fa-briefcase',      'Office work, documents, emails',      (SELECT id FROM ai_agents WHERE name='business_advisor'), 2),
('personal',   'Personal',   'fas fa-user',           'Daily tasks, planning, advice',       (SELECT id FROM ai_agents WHERE name='general_assistant'), 3),
('general',    'General',    'fas fa-comments',       'General conversation',                (SELECT id FROM ai_agents WHERE name='general_assistant'), 4),
('programming','Programming','fas fa-code',           'Code help, debugging, learning',      (SELECT id FROM ai_agents WHERE name='code_helper'), 5),
('business',   'Business',   'fas fa-chart-line',     'Strategy, marketing, finance',        (SELECT id FROM ai_agents WHERE name='business_advisor'), 6),
('support',    'Support',    'fas fa-headset',        'Customer help, troubleshooting',      (SELECT id FROM ai_agents WHERE name='support_agent'), 7);

-- ── AI ANALYTICS & USAGE ─────────────────────────────────────

CREATE TABLE IF NOT EXISTS `ai_usage_logs` (
  `id`            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`       INT UNSIGNED  DEFAULT NULL,
  `session_id`    INT UNSIGNED  DEFAULT NULL,
  `category`      VARCHAR(50)   DEFAULT NULL,
  `agent_name`    VARCHAR(100)  DEFAULT NULL,
  `model`         VARCHAR(50)   DEFAULT NULL,
  `tokens_in`     INT UNSIGNED  NOT NULL DEFAULT 0,
  `tokens_out`    INT UNSIGNED  NOT NULL DEFAULT 0,
  `latency_ms`    INT UNSIGNED  NOT NULL DEFAULT 0,
  `status`        ENUM('success','error','timeout') DEFAULT 'success',
  `error_message` TEXT          DEFAULT NULL,
  `created_at`    TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `ai_users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`session_id`) REFERENCES `ai_chat_sessions`(`id`) ON DELETE SET NULL,
  INDEX `idx_user_created` (`user_id`, `created_at`),
  INDEX `idx_category_created` (`category`, `created_at`),
  INDEX `idx_session_created` (`session_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_analytics_daily` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `date`            DATE          NOT NULL,
  `total_sessions`  INT UNSIGNED  NOT NULL DEFAULT 0,
  `total_messages`  INT UNSIGNED  NOT NULL DEFAULT 0,
  `total_tokens_in` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `total_tokens_out` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `unique_users`    INT UNSIGNED  NOT NULL DEFAULT 0,
  `avg_latency_ms`  INT UNSIGNED  NOT NULL DEFAULT 0,
  `error_rate`      DECIMAL(5,4)  NOT NULL DEFAULT 0.0000,
  `created_at`      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_date` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── PUBLIC DIRECTORY (for search/browse) ─────────────────────

CREATE TABLE IF NOT EXISTS `ai_public_directories` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`          VARCHAR(100) NOT NULL,
  `slug`          VARCHAR(120) NOT NULL UNIQUE,
  `description`   TEXT         DEFAULT NULL,
  `category`      VARCHAR(50)  DEFAULT NULL,
  `data`          JSON         DEFAULT NULL,
  `source`        VARCHAR(100) DEFAULT NULL,
  `last_synced`   TIMESTAMP    NULL DEFAULT NULL,
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_category_active` (`category`, `is_active`),
  INDEX `idx_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── SETTINGS ─────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `ai_settings` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `key`         VARCHAR(100) NOT NULL UNIQUE,
  `value`       TEXT         DEFAULT NULL,
  `type`        ENUM('string','number','boolean','json') DEFAULT 'string',
  `description` TEXT         DEFAULT NULL,
  `is_public`   TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `ai_settings` (`key`, `value`, `type`, `description`, `is_public`) VALUES
('gemini_api_key',       '', 'string', 'Google Gemini API Key', 0),
('default_model',        'gemini-2.0-flash', 'string', 'Default AI model', 0),
('max_tokens_per_msg',   '4096', 'number', 'Max tokens per message', 0),
('enable_web_search',    '1', 'boolean', 'Enable web search tool', 1),
('enable_code_exec',     '1', 'boolean', 'Enable code execution tool', 1),
('rate_limit_per_min',   '30', 'number', 'Rate limit per minute per user', 0),
('maintenance_mode',     '0', 'boolean', 'Maintenance mode', 0);