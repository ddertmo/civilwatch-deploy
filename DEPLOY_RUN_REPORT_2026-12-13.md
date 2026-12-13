# CivilWatch â€” Alwaysdata deployment run report (2026-12-13)

Site: https://civil.alwaysdata.net
Server project: `/home/civil/www/civilwatch`
Database: `civil_watch` on `mysql-civil.alwaysdata.net`

## Final status: LIVE

All smoke tests return HTTP 200:

| URL | Result |
|---|---|
| `https://civil.alwaysdata.net/` | 200, HTML, 20,813 B (admin login title) |
| `https://civil.alwaysdata.net/admin/login` | 200, HTML |
| `https://civil.alwaysdata.net/api/ping` | 200, JSON: `{"success":true,"message":"CivilWatch API is running."}` |
| `https://civil.alwaysdata.net/robots.txt` | 200 |

`storage/logs/` is empty on the server â€” no Laravel errors logged after deployment.

## Why the upload was slow, and how it was made fast

Uploading file-by-file over SSH (pscp) was extremely slow: 8,535 files in `vendor/` alone, each file paying a round-trip to the server in France. At the observed rate this would have taken hours.

Fast method used instead:

1. Uploaded only the application files (219 files: `app`, `bootstrap`, `config`, `database`, `docs`, `public`, `resources`, `routes`, `storage`) plus the 11 root files (`artisan`, `composer.json`, `composer.lock`, etc.). Remote per-directory counts matched the local package exactly before continuing.
2. Deleted the partial `vendor/` (902 of 8,535 files had arrived).
3. Ran `composer install --no-dev --optimize-autoloader` **on the server**. The server downloaded all 77 packages itself in under a minute (6,224 vendor files, production dependencies only).

Result: deployment finished in minutes instead of hours. No zip archive was used.

## What was uploaded

From the clean deploy package at `civilwatch_ceo\deploy\laravel\`:

- `app/` (36 files), `bootstrap/` (3), `config/` (12), `database/` (33), `docs/` (3)
- `public/` (102 files, incl. the Flutter web build under `public/app/`)
- `resources/` (15), `routes/` (3), `storage/` (12)
- Root files: `artisan`, `composer.json`, `composer.lock`, `.editorconfig`, `.env.example`, `.gitattributes`, `.gitignore`, `DEVLOG.md`, `package.json`, `README.md`, `vite.config.js`
- `.env` was **not** overwritten from local. The existing server `.env` (with its original `APP_KEY` and `DB_PASSWORD`) was preserved at `/home/civil/www/civilwatch/.env`, with a backup copy at `/home/civil/.env.civilwatch`.

Not uploaded: `vendor/` (installed on server, see above), `tests/`, `phpunit.xml`, and `civilwatch_FINAL.sql` (never imported, by design).

## Database sync (what was run)

1. Backup first: `/home/civil/backups/civil_watch-backup-20261213-1032.sql`
2. `00_preflight.sql` inspection showed the remote database was **empty** (0 tables).
3. `10_sync.sql` created the schema. Verified after the run:
   - 20 tables total (incl. `migrations` and `password_reset_tokens`, which was added because the password broker is enabled)
   - `migrations` table: 27 rows (all migrations baselined, so `migrate --force` correctly reports nothing to do)
   - `concern_types`: 7 seeded rows (incl. the `Others` row)
   - All other tables started empty; no existing data was dropped, truncated, or overwritten at any point.
4. Category enums: `citizen_reports.category` and `concern_types.category` are both `enum('Infrastructure','Environment','Others')`. The planned narrowing to drop `'Others'` was **intentionally skipped** â€” `Others` remains a valid value.

`civilwatch_FINAL.sql` was never imported.

## Server `.env` changes

Preserved: original `APP_KEY`, `DB_PASSWORD`, DB host/name/user.
Set/patched:

- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL=https://civil.alwaysdata.net`
- `SESSION_SECURE_COOKIE=true`
- `SESSION_DOMAIN=civil.alwaysdata.net`
- `CACHE_STORE=database`
- `LOG_LEVEL=warning`
- `CORS_ALLOWED_ORIGINS=https://civil.alwaysdata.net`

## Artisan commands run on server (all succeeded)

```
php artisan storage:link      -> public/storage symlink created
php artisan migrate --force   -> "Nothing to migrate."
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan view:cache
```

`route:cache` was deliberately **not** run: 48 routes share 3 duplicate names (`admin.`, `mobile.`, `mobile.auth.`), which makes route caching ambiguous until the names are normalized in code.

## Cleanup done on server

Removed: `/home/civil/upload_test`, `/home/civil/upload_test2`, `00_preflight.sql`, `10_sync.sql`, `preflight_output*.txt`, `sync_output*.txt`, `enum_fix.sql`, and the old `civilwatch-alwaysdata.zip`.

Kept (intentionally): `/home/civil/backups/` (database backup) and `/home/civil/.env.civilwatch` (`.env` backup, outside the web root).

Verified absent from the project: `tests/`, `phpunit.xml`, `civilwatch_FINAL.sql`.

Locally, 1,734 extracted duplicate `(1)` files were quarantined (moved, not deleted) to `civilwatch_ceo\_quarantine_extracted_dupes_2026-12-13\`.

## Staff accounts created (2026-12-13, after initial deployment)

The `users` table was empty, so the following accounts were created with bcrypt-hashed passwords (`Hash::make`, same pattern as `DatabaseSeeder`), all `is_active = 1`:

| Email | Role | Office |
|---|---|---|
| `admin@civilwatch.ph` | `super_admin` | â€” |
| `ceo@civilwatch.ph` | `ceo` | `CEO` |
| `cenro@civilwatch.ph` | `cenro` | `CENRO` |

Passwords were set as requested by the owner (not printed in this report). Live `POST /api/login` verified for `admin@civilwatch.ph` (200, role `super_admin`). CEO/CENRO and mobile citizen logins could not be confirmed from this PC (repeated 30s timeouts while the server itself responds to admin login) â€” verify them from a browser or another network. The creation script was deleted from the server after running; no plaintext password file remains on the server. The creation script was deleted from the server after running; no plaintext password file remains on the server.

A mobile citizen was also created (phone `917000000001`, login form `91700000001`, 6-digit PIN `000000`, full_name `Test Citizen`, barangay `San Jose`, active). Direct PIN login `POST /api/mobile/auth/login` with `{"phone":"91700000001","pin":"000000"}` does not need OTP; first-time registration (send-otp â†’ register) does require UniSMS (`UNISMS_SECRET_KEY` unset, so SMS is not configured and registration of new phones fails with 503).

Government offices were also seeded (idempotent `GovernmentOfficeSeeder`): CEO, CENRO, CPWD, CDRRMO, CVO â€” required for the report assignment flow.

Security note: these are easy-to-guess default passwords on a public site. Change each password after first login.

## Remaining manual steps for you

1. **Open the site in a browser** and check the login pages and the Flutter web app at `/app/` (CanvasKit/WASM loading can only be fully verified in a real browser).
2. **Log in with the staff accounts above and change each password** after first login.
3. **OTP SMS:** set `UNISMS_SECRET_KEY` in the server `.env` if SMS OTP is required. It is currently empty, so OTP sending will fail until configured.
4. **Do not run `route:cache`** until the duplicate route names are fixed in code.
5. Cosmetic only: `public/favicon.ico` is 0 bytes â€” safe to ignore.

## Reports and references

- This report: `deploy\DEPLOY_RUN_REPORT_2026-12-13.md`
- Checklist: `deploy\docs\DEPLOYMENT_CHECKLIST.md`
- Changes log: `deploy\docs\CHANGES.md`
- Unresolved items: `deploy\docs\UNRESOLVED.md`
- SQL runbook: `deploy\sql\README_SQL_IMPORT.md`
- Environment variables: `deploy\docs\ENVIRONMENT_VARIABLES.md`


