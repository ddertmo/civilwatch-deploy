# CivilWatch SQL sync (Alwaysdata / phpMyAdmin)

Files:
- `00_preflight.sql` â€” read-only inspection. Run first.
- `10_sync.sql` â€” forward-only, idempotent schema sync + migrations baseline. Run second.

## What this fixes
- Missing `sessions` table (causes 500 on Blade/web routes when `SESSION_DRIVER=database`).
- Missing `migrations` table (Laravel currently reports "Migration table not found").
- Missing/stale columns/indexes required by current app code (priority, condition_tags, photo_urls, assignment_note, assigned_at, after_photo_url, citizens.avatar_path/street/purok/province, users.notifications_read_at, otp_codes.code length, etc.).
- Baselines all 27 migration filenames so `php artisan migrate --force` will not replay them.
- Creates the `password_reset_tokens` table (required by the Password reset broker in `config/auth.php`).
- Keeps `citizen_reports.category` and `concern_types.category` enum values including `'Others'`; enum narrowing is skipped by design.

## Safety guarantees
- No `DROP TABLE`, no `DROP COLUMN`, no `TRUNCATE`, no `DELETE`.
- No existing row values are overwritten.
- `CREATE TABLE IF NOT EXISTS` and guarded `ADD COLUMN` / `ADD INDEX` / `MODIFY` (widen only).
- `citizen_reports.category` narrowing is **skipped** automatically; run it manually only if preflight shows `category_others_rows = 0`.
- OTP codes are **not** invalidated by this SQL (type is widened only).
- Helper routines (`cw_add_column`, `cw_add_index`, `cw_widen_column`) are created then dropped at the end. They touch no app data.

## Order
1. Backup (required):
   ```bash
   mkdir -p /home/civil/backups
   mysqldump --host=mysql-civil.alwaysdata.net --user=civil --password \
     --single-transaction --no-tablespaces --routines --triggers --hex-blob \
     civil_watch > /home/civil/backups/civil_watch-$(date +%Y%m%d-%H%M).sql
   gzip -9 /home/civil/backups/civil_watch-*.sql
   ```
   Verify: dump contains `CREATE TABLE` and ends with `Dump completed`.
2. Run `00_preflight.sql` in phpMyAdmin (Database `civil_watch` -> SQL). Save/export the result.
3. Confirm backup exists and preflight shows expected row counts.
4. Run `10_sync.sql`.
5. Re-run the preflight checks (or the verification SELECTs at the end of `10_sync.sql`).

## phpMyAdmin import notes
- Select database `civil_watch` first.
- SQL tab -> paste or Import file.
- Charset: `utf8mb4`.
- `10_sync.sql` uses `DELIMITER $$` for procedures; phpMyAdmin supports this. If import fails on DELIMITER, run via mysql CLI instead:
  ```bash
  mysql --host=mysql-civil.alwaysdata.net --user=civil --password civil_watch < 10_sync.sql
  ```

## If CREATE ROUTINE is denied
Run the `CREATE TABLE IF NOT EXISTS ...` blocks and the `INSERT INTO migrations ...` / `INSERT INTO concern_types ...` blocks manually. For columns/indexes, run the equivalent `ALTER TABLE ... ADD COLUMN ...` / `ADD INDEX ...` statements one by one and ignore "Duplicate column name" (1060) / "Duplicate key name" (1061).

## After SQL
- Do **not** import `civilwatch_FINAL.sql`.
- Do **not** run `migrate:fresh`, `migrate:refresh`, `db:wipe`.
- Do **not** run `migrate:status` before you have decided on baseline (it is harmless on Laravel 12, but older flows varied; safest: run `php artisan migrate --force` only after this baseline is present).
- Expected: `php artisan migrate --force` => "Nothing to migrate."
- Then: `php artisan config:clear && php artisan cache:clear && php artisan view:clear`.

## Rollback
No automatic down migration. Restore the mysqldump backup:
```bash
gunzip -c /home/civil/backups/civil_watch-YYYYMMDD-HHMM.sql.gz | mysql --host=mysql-civil.alwaysdata.net --user=civil --password civil_watch
```
Restore only after stopping writes.

## Migration names baselined (27)
1. 0001_01_01_000000_create_users_table
2. 0001_01_01_000001_create_cache_table
3. 0001_01_01_000002_create_jobs_table
4. 2025_01_01_000010_create_personal_access_tokens_table
5. 2026_01_01_000001_create_citizens_table
6. 2026_01_01_000002_create_otp_codes_table
7. 2026_01_01_000003_create_government_offices_table
8. 2026_01_01_000004_create_citizen_reports_table
9. 2026_01_01_000005_create_report_activities_table
10. 2026_01_01_000006_create_citizen_notifications_table
11. 2026_01_01_000007_create_announcements_table
12. 2026_10_06_000001_add_rejected_status_to_citizen_reports
13. 2026_10_07_193800_create_sessions_table
14. 2026_10_08_000001_add_approved_status_to_citizen_reports
15. 2026_10_15_000001_add_priority_to_citizen_reports
16. 2026_10_15_000002_add_address_to_citizens_table
17. 2026_11_17_000001_add_notifications_read_at_to_users
18. 2026_11_17_000002_add_performance_indexes
19. 2026_11_17_000003_widen_otp_codes_code_for_hashes
20. 2026_12_01_000001_create_settings_audit_logs_and_concern_types
21. 2026_12_01_000002_add_assignment_note_to_citizen_reports
22. 2026_12_01_000003_drop_others_report_category
23. 2026_12_01_000004_add_assigned_at_to_citizen_reports
24. 2026_12_02_000001_add_avatar_path_to_citizens
25. 2026_12_03_000001_widen_report_status_on_sqlite
26. 2026_12_09_000001_add_photo_urls_and_coords_index_to_citizen_reports
27. 2026_12_09_000001_add_condition_tags_urgent_to_citizen_reports

Note: two migration files share the `2026_12_09_000001` prefix by name in the source tree (distinct suffixes). Both are listed and both must be baselined.

