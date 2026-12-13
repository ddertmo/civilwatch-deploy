-- CivilWatch forward-only schema sync for Alwaysdata MySQL/MariaDB
-- Target: civil_watch on mysql-civil.alwaysdata.net (MySQL 8.0 / MariaDB 10.4+ compatible)
-- Source of truth: laravel/database/migrations/*.php (27 files, 2026-12-09 final state)
--
-- SAFE BY DESIGN:
--   - NO DROP TABLE, NO DROP COLUMN, NO TRUNCATE, NO DELETE.
--   - NO UPDATE of existing user/report data (except optional commented backfill at the end).
--   - Only: CREATE TABLE IF NOT EXISTS, ADD COLUMN if missing, ADD INDEX if missing,
--     widen enum/varchar types, CREATE `migrations` baseline rows if missing.
--   - Every mutation is guarded by information_schema checks.
--
-- REQUIRED BEFORE RUNNING:
--   1. Run 00_preflight.sql and review the output.
--   2. Take a backup (mysqldump) and confirm it downloaded.
--   3. Confirm there are no active writes during import.
--
-- PRIVILEGES NEEDED: CREATE, ALTER, INDEX, INSERT, SELECT on civil_watch;
--   CREATE ROUTINE / DROP ROUTINE for the helper procedures below.
--   If CREATE ROUTINE is denied, skip to the "MANUAL FALLBACK" notes in README_SQL_IMPORT.md.
--
-- This script bypasses Laravel's migrator by creating a `migrations` baseline.
-- After it runs, `php artisan migrate --force` should report "Nothing to migrate"
-- for the 27 listed migrations.

SET NAMES utf8mb4;
SET @OLD_SQL_MODE = @@SQL_MODE;
SET SQL_MODE = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';
SET @OLD_FOREIGN_KEY_CHECKS = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Helper routines (data-safe; routines only, no app data touched)
-- ---------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS cw_add_column;
DROP PROCEDURE IF EXISTS cw_add_index;
DROP PROCEDURE IF EXISTS cw_widen_column;

DELIMITER $$

CREATE PROCEDURE cw_add_column(
  IN p_table VARCHAR(64),
  IN p_column VARCHAR(64),
  IN p_definition TEXT
)
BEGIN
  DECLARE v_table_exists INT DEFAULT 0;
  DECLARE v_col_exists INT DEFAULT 0;
  SELECT COUNT(*) INTO v_table_exists
    FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND TABLE_TYPE = 'BASE TABLE';
  IF v_table_exists = 0 THEN
    SELECT CONCAT('SKIP add column: table missing: ', p_table) AS cw_notice;
  ELSE
    SELECT COUNT(*) INTO v_col_exists
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_column;
    IF v_col_exists = 0 THEN
      SET @cw_sql = CONCAT('ALTER TABLE `', REPLACE(p_table,'`','``'), '` ADD COLUMN ', p_definition);
      PREPARE cw_stmt FROM @cw_sql;
      EXECUTE cw_stmt;
      DEALLOCATE PREPARE cw_stmt;
      SELECT CONCAT('ADDED column ', p_table, '.', p_column) AS cw_notice;
    ELSE
      SELECT CONCAT('OK column exists ', p_table, '.', p_column) AS cw_notice;
    END IF;
  END IF;
END$$

CREATE PROCEDURE cw_add_index(
  IN p_table VARCHAR(64),
  IN p_index VARCHAR(64),
  IN p_index_sql TEXT
)
BEGIN
  DECLARE v_table_exists INT DEFAULT 0;
  DECLARE v_idx_exists INT DEFAULT 0;
  SELECT COUNT(*) INTO v_table_exists
    FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND TABLE_TYPE = 'BASE TABLE';
  IF v_table_exists = 0 THEN
    SELECT CONCAT('SKIP add index: table missing: ', p_table) AS cw_notice;
  ELSE
    SELECT COUNT(*) INTO v_idx_exists
      FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND INDEX_NAME = p_index;
    IF v_idx_exists = 0 THEN
      SET @cw_sql = CONCAT('ALTER TABLE `', REPLACE(p_table,'`','``'), '` ADD ', p_index_sql);
      PREPARE cw_stmt FROM @cw_sql;
      EXECUTE cw_stmt;
      DEALLOCATE PREPARE cw_stmt;
      SELECT CONCAT('ADDED index ', p_table, '.', p_index) AS cw_notice;
    ELSE
      SELECT CONCAT('OK index exists ', p_table, '.', p_index) AS cw_notice;
    END IF;
  END IF;
END$$

CREATE PROCEDURE cw_widen_column(
  IN p_table VARCHAR(64),
  IN p_column VARCHAR(64),
  IN p_new_definition TEXT,
  IN p_reason VARCHAR(255)
)
BEGIN
  DECLARE v_table_exists INT DEFAULT 0;
  DECLARE v_col_exists INT DEFAULT 0;
  SELECT COUNT(*) INTO v_table_exists
    FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND TABLE_TYPE = 'BASE TABLE';
  IF v_table_exists = 0 THEN
    SELECT CONCAT('SKIP widen: table missing: ', p_table) AS cw_notice;
  ELSE
    SELECT COUNT(*) INTO v_col_exists
      FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_column;
    IF v_col_exists = 0 THEN
      SELECT CONCAT('SKIP widen: column missing: ', p_table, '.', p_column) AS cw_notice;
    ELSE
      SET @cw_sql = CONCAT('ALTER TABLE `', REPLACE(p_table,'`','``'), '` MODIFY COLUMN ', p_new_definition);
      PREPARE cw_stmt FROM @cw_sql;
      EXECUTE cw_stmt;
      DEALLOCATE PREPARE cw_stmt;
      SELECT CONCAT('WIDENED ', p_table, '.', p_column, ' â€” ', p_reason) AS cw_notice;
    END IF;
  END IF;
END$$

DELIMITER ;

-- ---------------------------------------------------------------------------
-- Core tables (CREATE TABLE IF NOT EXISTS â€” never overwrites existing tables)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `email` varchar(191) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('super_admin','ceo','cenro') NOT NULL DEFAULT 'ceo',
  `office` varchar(100) DEFAULT NULL,
  `avatar_url` varchar(500) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `notifications_read_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
  `email` varchar(191) NOT NULL,
  `token` varchar(128) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` text NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `citizens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(191) DEFAULT NULL,
  `street` varchar(150) DEFAULT NULL,
  `purok` varchar(100) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `barangay` varchar(100) NOT NULL,
  `city` varchar(100) NOT NULL DEFAULT 'Digos City',
  `province` varchar(100) NOT NULL DEFAULT 'Davao del Sur',
  `avatar_path` varchar(255) DEFAULT NULL,
  `pin_hash` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `citizens_email_unique` (`email`),
  UNIQUE KEY `citizens_phone_unique` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `otp_codes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `phone` varchar(20) NOT NULL,
  `code` varchar(64) NOT NULL,
  `is_used` tinyint(1) NOT NULL DEFAULT 0,
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `otp_codes_phone_index` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `government_offices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `abbreviation` varchar(20) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(191) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `handles` enum('Infrastructure','Environment','Both') NOT NULL DEFAULT 'Both',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `citizen_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference_number` varchar(20) NOT NULL,
  `citizen_id` bigint unsigned NOT NULL,
  `category` enum('Infrastructure','Environment','Others') NOT NULL,
  `concern` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `street` varchar(255) DEFAULT NULL,
  `purok` varchar(100) DEFAULT NULL,
  `barangay` varchar(100) NOT NULL,
  `city` varchar(100) NOT NULL DEFAULT 'Digos City',
  `province` varchar(100) NOT NULL DEFAULT 'Davao del Sur',
  `landmark` varchar(255) DEFAULT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `severity` enum('Minor','Moderate','Severe') NOT NULL DEFAULT 'Moderate',
  `priority` enum('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium',
  `condition_tags` json DEFAULT NULL,
  `photo_url` varchar(500) DEFAULT NULL,
  `after_photo_url` varchar(500) DEFAULT NULL,
  `photo_urls` text DEFAULT NULL,
  `status` enum('Submitted','Pending Validation','Approved','Assigned to Office','In Progress','Resolved','Rejected') NOT NULL DEFAULT 'Submitted',
  `assigned_office_id` bigint unsigned DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT NULL,
  `assignment_note` varchar(500) DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `is_public` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `citizen_reports_reference_number_unique` (`reference_number`),
  KEY `citizen_reports_citizen_id_foreign` (`citizen_id`),
  KEY `citizen_reports_assigned_office_id_foreign` (`assigned_office_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `report_activities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `citizen_report_id` bigint unsigned NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `status` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `report_activities_citizen_report_id_foreign` (`citizen_report_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `citizen_notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `citizen_id` bigint unsigned NOT NULL,
  `title` varchar(100) NOT NULL,
  `message` text NOT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'status_update',
  `citizen_report_id` bigint unsigned DEFAULT NULL,
  `reference_number` varchar(20) DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `citizen_notifications_citizen_id_foreign` (`citizen_id`),
  KEY `citizen_notifications_citizen_report_id_foreign` (`citizen_report_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `announcements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `body` text NOT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `published_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `key` varchar(60) NOT NULL,
  `value` text NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `user_name` varchar(120) NOT NULL,
  `role` varchar(30) DEFAULT NULL,
  `action` varchar(30) NOT NULL,
  `details` varchar(500) NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `audit_logs_user_id_index` (`user_id`),
  KEY `audit_logs_action_index` (`action`),
  KEY `audit_logs_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `concern_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `category` enum('Infrastructure','Environment','Others') NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `concern_types_category_name_unique` (`category`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ---------------------------------------------------------------------------
-- Missing columns on pre-existing tables (safe ADD COLUMN IF NOT EXISTS via proc)
-- ---------------------------------------------------------------------------

CALL cw_add_column('users', 'notifications_read_at', '`notifications_read_at` timestamp NULL DEFAULT NULL AFTER `updated_at`');

CALL cw_add_column('citizens', 'street',   '`street` varchar(150) DEFAULT NULL AFTER `email`');
CALL cw_add_column('citizens', 'purok',    '`purok` varchar(100) DEFAULT NULL AFTER `street`');
CALL cw_add_column('citizens', 'province', '`province` varchar(100) NOT NULL DEFAULT ''Davao del Sur'' AFTER `city`');
CALL cw_add_column('citizens', 'avatar_path', '`avatar_path` varchar(255) DEFAULT NULL AFTER `province`');

CALL cw_add_column('citizen_reports', 'priority',        "`priority` enum('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium' AFTER `severity`");
CALL cw_add_column('citizen_reports', 'condition_tags',  '`condition_tags` json DEFAULT NULL AFTER `priority`');
CALL cw_add_column('citizen_reports', 'after_photo_url', '`after_photo_url` varchar(500) DEFAULT NULL AFTER `photo_url`');
CALL cw_add_column('citizen_reports', 'photo_urls',      '`photo_urls` text DEFAULT NULL AFTER `after_photo_url`');
CALL cw_add_column('citizen_reports', 'assignment_note', '`assignment_note` varchar(500) DEFAULT NULL AFTER `assigned_at`');
CALL cw_add_column('citizen_reports', 'assigned_at',     '`assigned_at` timestamp NULL DEFAULT NULL AFTER `assigned_office_id`');

CALL cw_add_column('otp_codes', 'code', '`code` varchar(64) NOT NULL AFTER `phone`');

-- ---------------------------------------------------------------------------
-- Safe type widens (only widen; never narrow; no data rewrite)
-- ---------------------------------------------------------------------------
-- otp_codes.code: widen to varchar(64) for HMAC hashes. Does NOT touch is_used values.
CALL cw_widen_column('otp_codes', 'code',
  '`code` varchar(64) NOT NULL',
  'widen for HMAC-SHA256 hash storage (migration 2026_11_17_000003)');

-- citizen_reports.status: widen enum to include Approved + Rejected. Safe widening.
CALL cw_widen_column('citizen_reports', 'status',
  "`status` enum('Submitted','Pending Validation','Approved','Assigned to Office','In Progress','Resolved','Rejected') NOT NULL DEFAULT 'Submitted'",
  'widen enum to include Approved/Rejected (migrations 2026_10_06_000001, 2026_10_08_000001)');

-- citizen_reports.priority: widen enum to include Urgent. Safe widening.
CALL cw_widen_column('citizen_reports', 'priority',
  "`priority` enum('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium'",
  'widen enum to include Urgent (migration 2026_12_09_000001)');

-- citizen_reports.category: DO NOT narrow automatically.
-- Narrowing to ('Infrastructure','Environment') is safe ONLY when no rows have category='Others'.
-- The preflight (section 8) reports category_others_rows. If it is 0, you may run manually:
--   ALTER TABLE `citizen_reports` MODIFY COLUMN `category` enum('Infrastructure','Environment') NOT NULL;
-- This script intentionally skips that narrowing to avoid data loss.
SELECT 'MANUAL CHECK: citizen_reports.category narrowing skipped (safe by default). Run only if category_others_rows=0.' AS cw_notice;

-- ---------------------------------------------------------------------------
-- Indexes (ADD only if missing)
-- ---------------------------------------------------------------------------
CALL cw_add_index('citizen_reports', 'cr_status_idx',        'INDEX `cr_status_idx` (`status`)');
CALL cw_add_index('citizen_reports', 'cr_public_status_idx', 'INDEX `cr_public_status_idx` (`is_public`,`status`)');
CALL cw_add_index('citizen_reports', 'cr_created_at_idx',    'INDEX `cr_created_at_idx` (`created_at`)');
CALL cw_add_index('citizen_reports', 'cr_category_idx',      'INDEX `cr_category_idx` (`category`)');
CALL cw_add_index('citizen_reports', 'cr_barangay_idx',      'INDEX `cr_barangay_idx` (`barangay`)');
CALL cw_add_index('citizen_reports', 'cr_coords_idx',        'INDEX `cr_coords_idx` (`lat`,`lng`)');

CALL cw_add_index('citizen_notifications', 'cn_citizen_read_idx', 'INDEX `cn_citizen_read_idx` (`citizen_id`,`is_read`)');
CALL cw_add_index('citizen_notifications', 'cn_created_at_idx',   'INDEX `cn_created_at_idx` (`created_at`)');

CALL cw_add_index('otp_codes', 'otp_codes_phone_index', 'INDEX `otp_codes_phone_index` (`phone`)');
-- otp_phone_code_idx: add only if both columns exist (they do in final schema)
CALL cw_add_index('otp_codes', 'otp_phone_code_idx', 'INDEX `otp_phone_code_idx` (`phone`,`code`)');

CALL cw_add_index('sessions', 'sessions_user_id_index', 'INDEX `sessions_user_id_index` (`user_id`)');
CALL cw_add_index('sessions', 'sessions_last_activity_index', 'INDEX `sessions_last_activity_index` (`last_activity`)');

CALL cw_add_index('audit_logs', 'audit_logs_action_index', 'INDEX `audit_logs_action_index` (`action`)');
CALL cw_add_index('audit_logs', 'audit_logs_user_id_index', 'INDEX `audit_logs_user_id_index` (`user_id`)');
CALL cw_add_index('audit_logs', 'audit_logs_created_at_index', 'INDEX `audit_logs_created_at_index` (`created_at`)');

CALL cw_add_index('concern_types', 'concern_types_category_name_unique', 'UNIQUE KEY `concern_types_category_name_unique` (`category`,`name`)');

-- ---------------------------------------------------------------------------
-- Migrations baseline
-- Creates `migrations` table if absent and records the 27 app migrations so
-- Laravel does not try to re-run them. Existing rows are preserved.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT v.migration, v.batch FROM (
  SELECT '0001_01_01_000000_create_users_table' AS migration, 1 AS batch
  UNION ALL SELECT '0001_01_01_000001_create_cache_table', 1
  UNION ALL SELECT '0001_01_01_000002_create_jobs_table', 1
  UNION ALL SELECT '2025_01_01_000010_create_personal_access_tokens_table', 1
  UNION ALL SELECT '2026_01_01_000001_create_citizens_table', 1
  UNION ALL SELECT '2026_01_01_000002_create_otp_codes_table', 1
  UNION ALL SELECT '2026_01_01_000003_create_government_offices_table', 1
  UNION ALL SELECT '2026_01_01_000004_create_citizen_reports_table', 1
  UNION ALL SELECT '2026_01_01_000005_create_report_activities_table', 1
  UNION ALL SELECT '2026_01_01_000006_create_citizen_notifications_table', 1
  UNION ALL SELECT '2026_01_01_000007_create_announcements_table', 1
  UNION ALL SELECT '2026_10_06_000001_add_rejected_status_to_citizen_reports', 1
  UNION ALL SELECT '2026_10_07_193800_create_sessions_table', 1
  UNION ALL SELECT '2026_10_08_000001_add_approved_status_to_citizen_reports', 1
  UNION ALL SELECT '2026_10_15_000001_add_priority_to_citizen_reports', 1
  UNION ALL SELECT '2026_10_15_000002_add_address_to_citizens_table', 1
  UNION ALL SELECT '2026_11_17_000001_add_notifications_read_at_to_users', 1
  UNION ALL SELECT '2026_11_17_000002_add_performance_indexes', 1
  UNION ALL SELECT '2026_11_17_000003_widen_otp_codes_code_for_hashes', 1
  UNION ALL SELECT '2026_12_01_000001_create_settings_audit_logs_and_concern_types', 1
  UNION ALL SELECT '2026_12_01_000002_add_assignment_note_to_citizen_reports', 1
  UNION ALL SELECT '2026_12_01_000003_drop_others_report_category', 1
  UNION ALL SELECT '2026_12_01_000004_add_assigned_at_to_citizen_reports', 1
  UNION ALL SELECT '2026_12_02_000001_add_avatar_path_to_citizens', 1
  UNION ALL SELECT '2026_12_03_000001_widen_report_status_on_sqlite', 1
  UNION ALL SELECT '2026_12_09_000001_add_condition_tags_urgent_to_citizen_reports', 1
  UNION ALL SELECT '2026_12_09_000001_add_photo_urls_and_coords_index_to_citizen_reports', 1
) v
WHERE NOT EXISTS (SELECT 1 FROM `migrations` m WHERE m.`migration` = v.`migration`);

-- ---------------------------------------------------------------------------
-- Reference data (insert only when missing; never overwrite existing rows)
-- ---------------------------------------------------------------------------
INSERT INTO `concern_types` (`category`, `name`, `description`, `is_active`, `sort_order`, `created_at`, `updated_at`)
SELECT * FROM (
  SELECT 'Infrastructure' AS category, 'Road Repair' AS name, NULL AS description, 1 AS is_active, 1 AS sort_order, NOW() AS created_at, NOW() AS updated_at
  UNION ALL SELECT 'Infrastructure', 'Road Graveling', NULL, 1, 2, NOW(), NOW()
  UNION ALL SELECT 'Infrastructure', 'Streetlight / Light Pole Concern', NULL, 1, 3, NOW(), NOW()
  UNION ALL SELECT 'Infrastructure', 'Blocked Canal', NULL, 1, 4, NOW(), NOW()
  UNION ALL SELECT 'Infrastructure', 'Others', NULL, 1, 5, NOW(), NOW()
  UNION ALL SELECT 'Environment', 'Illegal Dumping', NULL, 1, 1, NOW(), NOW()
  UNION ALL SELECT 'Environment', 'Garbage Collection', NULL, 1, 2, NOW(), NOW()
) seed
WHERE NOT EXISTS (
  SELECT 1 FROM `concern_types` ct WHERE ct.`category` = seed.`category` AND ct.`name` = seed.`name`
);

-- ---------------------------------------------------------------------------
-- OPTIONAL (commented out): backfill assigned_at from first assignment activity.
-- Safe: only fills NULLs, never overwrites existing values.
-- Review preflight "assigned_at_null_rows" before enabling.
-- ---------------------------------------------------------------------------
-- UPDATE `citizen_reports` cr
-- SET cr.`assigned_at` = (
--   SELECT MIN(ra.`created_at`) FROM `report_activities` ra
--   WHERE ra.`citizen_report_id` = cr.`id` AND ra.`status` = 'Assigned to Office'
-- ),
-- cr.`updated_at` = cr.`updated_at`
-- WHERE cr.`assigned_at` IS NULL
--   AND EXISTS (
--     SELECT 1 FROM `report_activities` ra2
--     WHERE ra2.`citizen_report_id` = cr.`id` AND ra2.`status` = 'Assigned to Office'
--   );

-- ---------------------------------------------------------------------------
-- Cleanup helper routines
-- ---------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS cw_add_column;
DROP PROCEDURE IF EXISTS cw_add_index;
DROP PROCEDURE IF EXISTS cw_widen_column;

SET FOREIGN_KEY_CHECKS = @OLD_FOREIGN_KEY_CHECKS;
SET SQL_MODE = @OLD_SQL_MODE;

-- ---------------------------------------------------------------------------
-- Verification
-- ---------------------------------------------------------------------------
SELECT 'migrations_count' AS check_name, COUNT(*) AS n FROM `migrations`;
SELECT id, batch, migration FROM `migrations` ORDER BY batch, id;
SELECT 'users_total' AS check_name, COUNT(*) AS n FROM `users`;
SELECT 'citizens_total' AS check_name, COUNT(*) AS n FROM `citizens`;
SELECT 'citizen_reports_total' AS check_name, COUNT(*) AS n FROM `citizen_reports`;
SELECT 'government_offices_total' AS check_name, COUNT(*) AS n FROM `government_offices`;
SELECT 'concern_types_total' AS check_name, COUNT(*) AS n FROM `concern_types`;
SELECT 'sessions_table_exists' AS check_name, COUNT(*) AS n
FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sessions';


