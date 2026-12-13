-- CivilWatch read-only preflight for Alwaysdata MySQL/MariaDB
-- Database: civil_watch
-- Purpose: inspect the live database BEFORE any sync/import.
-- SAFE: SELECT / SHOW / information_schema only. NO writes. NO DDL. NO DML.
-- Run in phpMyAdmin: select database `civil_watch`, SQL tab, paste, Go.

SET NAMES utf8mb4;

-- 1) Server / connection identity
SELECT VERSION() AS mysql_version, @@version_comment AS version_comment, DATABASE() AS current_database,
       USER() AS session_user, CURRENT_USER() AS effective_user,
       @@sql_mode AS sql_mode, @@lower_case_table_names AS lower_case_table_names,
       @@default_storage_engine AS default_storage_engine;

-- 2) Required app tables: present/absent
SELECT t.expected_table,
       CASE WHEN ist.TABLE_NAME IS NULL THEN 'ABSENT' ELSE 'PRESENT' END AS status,
       ist.ENGINE, ist.TABLE_ROWS AS approx_rows, ist.AUTO_INCREMENT, ist.TABLE_COLLATION
FROM (
  SELECT 'migrations' AS expected_table UNION ALL SELECT 'users' UNION ALL SELECT 'password_reset_tokens'
  UNION ALL SELECT 'sessions' UNION ALL SELECT 'cache' UNION ALL SELECT 'cache_locks'
  UNION ALL SELECT 'jobs' UNION ALL SELECT 'job_batches' UNION ALL SELECT 'failed_jobs'
  UNION ALL SELECT 'personal_access_tokens' UNION ALL SELECT 'citizens' UNION ALL SELECT 'otp_codes'
  UNION ALL SELECT 'government_offices' UNION ALL SELECT 'citizen_reports' UNION ALL SELECT 'report_activities'
  UNION ALL SELECT 'citizen_notifications' UNION ALL SELECT 'announcements' UNION ALL SELECT 'settings'
  UNION ALL SELECT 'audit_logs' UNION ALL SELECT 'concern_types'
) t
LEFT JOIN information_schema.TABLES ist
  ON ist.TABLE_SCHEMA = DATABASE() AND ist.TABLE_NAME = t.expected_table AND ist.TABLE_TYPE = 'BASE TABLE'
ORDER BY t.expected_table;

-- 3) All base tables in this schema (actual state)
SELECT TABLE_NAME, ENGINE, TABLE_ROWS AS approx_rows, AUTO_INCREMENT, TABLE_COLLATION, CREATE_TIME, UPDATE_TIME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
ORDER BY TABLE_NAME;

-- 4) All columns for app tables
SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_KEY, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('migrations','users','password_reset_tokens','sessions','cache','cache_locks','jobs','job_batches','failed_jobs','personal_access_tokens','citizens','otp_codes','government_offices','citizen_reports','report_activities','citizen_notifications','announcements','settings','audit_logs','concern_types')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- 5) Indexes
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, INDEX_TYPE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('migrations','users','sessions','cache','cache_locks','jobs','job_batches','failed_jobs','personal_access_tokens','citizens','otp_codes','government_offices','citizen_reports','report_activities','citizen_notifications','announcements','settings','audit_logs','concern_types')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

-- 6) Foreign keys
SELECT kcu.TABLE_NAME, kcu.CONSTRAINT_NAME, kcu.COLUMN_NAME, kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME,
       rc.UPDATE_RULE, rc.DELETE_RULE
FROM information_schema.KEY_COLUMN_USAGE kcu
JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
  ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME AND rc.TABLE_NAME = kcu.TABLE_NAME
WHERE kcu.TABLE_SCHEMA = DATABASE()
  AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY kcu.TABLE_NAME, kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION;

-- 7) Expected-column checklist (PRESENT/ABSENT)
SELECT x.expected, CASE WHEN c.COLUMN_NAME IS NULL THEN 'ABSENT' ELSE CONCAT('PRESENT (', c.COLUMN_TYPE, ')') END AS state
FROM (
  SELECT 'users.notifications_read_at' AS expected, 'users' AS t, 'notifications_read_at' AS col
  UNION ALL SELECT 'citizens.street', 'citizens', 'street'
  UNION ALL SELECT 'citizens.purok', 'citizens', 'purok'
  UNION ALL SELECT 'citizens.province', 'citizens', 'province'
  UNION ALL SELECT 'citizens.avatar_path', 'citizens', 'avatar_path'
  UNION ALL SELECT 'citizen_reports.priority', 'citizen_reports', 'priority'
  UNION ALL SELECT 'citizen_reports.condition_tags', 'citizen_reports', 'condition_tags'
  UNION ALL SELECT 'citizen_reports.photo_urls', 'citizen_reports', 'photo_urls'
  UNION ALL SELECT 'citizen_reports.assignment_note', 'citizen_reports', 'assignment_note'
  UNION ALL SELECT 'citizen_reports.assigned_at', 'citizen_reports', 'assigned_at'
  UNION ALL SELECT 'citizen_reports.after_photo_url', 'citizen_reports', 'after_photo_url'
  UNION ALL SELECT 'citizen_reports.status', 'citizen_reports', 'status'
  UNION ALL SELECT 'citizen_reports.category', 'citizen_reports', 'category'
  UNION ALL SELECT 'otp_codes.code', 'otp_codes', 'code'
) x
LEFT JOIN information_schema.COLUMNS c
  ON c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = x.t AND c.COLUMN_NAME = x.col
ORDER BY x.expected;

-- 8) Data-shape checks (run only when the named table is PRESENT)

-- users by role
SELECT 'users_by_role' AS check_name, role, COUNT(*) AS n FROM users GROUP BY role ORDER BY role;
-- total users / citizens / reports / offices / concern types
SELECT 'totals' AS check_name,
  (SELECT COUNT(*) FROM users) AS users_total,
  (SELECT COUNT(*) FROM citizens) AS citizens_total,
  (SELECT COUNT(*) FROM citizen_reports) AS citizen_reports_total,
  (SELECT COUNT(*) FROM government_offices) AS government_offices_total,
  (SELECT COUNT(*) FROM concern_types) AS concern_types_total;
-- citizen_reports by status
SELECT 'reports_by_status' AS check_name, status, COUNT(*) AS n FROM citizen_reports GROUP BY status ORDER BY status;
-- migration-safety counters
SELECT 'migration_safety' AS check_name,
  (SELECT COUNT(*) FROM citizen_reports WHERE category = 'Others') AS category_others_rows,
  (SELECT COUNT(*) FROM citizen_reports WHERE priority = 'Urgent') AS priority_urgent_rows,
  (SELECT COUNT(*) FROM citizen_reports WHERE assigned_at IS NULL) AS assigned_at_null_rows,
  (SELECT COUNT(*) FROM citizen_reports WHERE assigned_at IS NOT NULL) AS assigned_at_set_rows;

-- 9) Orphan checks (should be 0)
SELECT 'orphan_citizen_reports_citizen' AS check_name, COUNT(*) AS n
FROM citizen_reports cr LEFT JOIN citizens c ON c.id = cr.citizen_id WHERE c.id IS NULL;
SELECT 'orphan_citizen_reports_office' AS check_name, COUNT(*) AS n
FROM citizen_reports cr LEFT JOIN government_offices o ON o.id = cr.assigned_office_id
WHERE cr.assigned_office_id IS NOT NULL AND o.id IS NULL;
SELECT 'orphan_report_activities' AS check_name, COUNT(*) AS n
FROM report_activities ra LEFT JOIN citizen_reports cr ON cr.id = ra.citizen_report_id WHERE cr.id IS NULL;
SELECT 'orphan_citizen_notifications_citizen' AS check_name, COUNT(*) AS n
FROM citizen_notifications cn LEFT JOIN citizens c ON c.id = cn.citizen_id WHERE c.id IS NULL;
SELECT 'orphan_citizen_notifications_report' AS check_name, COUNT(*) AS n
FROM citizen_notifications cn LEFT JOIN citizen_reports cr ON cr.id = cn.citizen_report_id
WHERE cn.citizen_report_id IS NOT NULL AND cr.id IS NULL;

-- 10) Migrations table rows (only if migrations table exists)
SELECT id, batch, migration FROM migrations ORDER BY batch, id;

-- 11) Grants (may fail on shared hosting; safe to skip on error)
SHOW GRANTS FOR CURRENT_USER();
