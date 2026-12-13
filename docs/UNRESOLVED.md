# Unresolved / needs decision

1. **Live DB schema not inspected.** No SSH/DB credentials were available on this PC. `00_preflight.sql` must be run on the real Alwaysdata DB before `10_sync.sql`. The sync is idempotent, but inspection comes first.

2. **Alwaysdata site document root.** Current live site returns Laravel 500 for `/` and `/admin/login` while `/api/ping` returns 200. Document root should be `/home/civil/www/civilwatch/public`. Verify in Alwaysdata panel (Sites -> configuration). Do not guess.

3. **48 routes share 3 duplicate names** (`admin.` Ã—28, `mobile.` Ã—14, `mobile.auth.` Ã—6). Evidence: `routes/api.php` group name prefixes. Impact: `route:cache` and `route()` by those names are ambiguous. Package leaves names as-is. Do not run `route:cache` until names are normalized.

4. **`favicon.ico` is 0 bytes** (`public/favicon.ico`). No page declares `<link rel="icon">`. Cosmetic; not fixed.

5. **`resources/views/welcome.blade.php`** uses `@vite` but no `public/build` manifest exists; it also references `/dashboard` route that does not exist. The view is not routed. Latent only.

6. **`/` is served as static `public/index.html`.** On Apache this depends on default DirectoryIndex behavior; `.htaccess` does not force it (intentional, to avoid AllowOverride 500). Confirm on Alwaysdata after upload.

7. **OTP SMS not configured.** `UNISMS_SECRET_KEY` empty in local env; production value unknown. OTP send will fail unless configured.

8. **Flutter web build (`public/app/`) is large (~50 MB) and not browser-tested here.** CSP was widened for CanvasKit/gstatic/blob workers; still verify `/app/index.html` loads in a real browser.

9. **SQL bypasses Laravel migrator history except the baseline rows it inserts.** After import, run `php artisan migrate --force` and expect "Nothing to migrate." If a future migration is added, it will run normally.

10. **Local verification limits.** No MySQL server locally; SQL was executed on the Alwaysdata server instead (see `deploy/sql/README_SQL_IMPORT.md`). Flutter not buildable on this machine.

11. **Source repo duplicate files** were quarantined (moved, not deleted) to `_quarantine_extracted_dupes_2026-12-13\` in the project root; restore by moving back if needed. Do not run `php artisan migrate` in source until duplicates are gone.

## Resolved during live execution (2026-12-13)
- Remote DB was empty: `00_preflight.sql` showed 0 tables; `10_sync.sql` created all 21 app tables (incl. `password_reset_tokens`), baselined 27 migrations, seeded `concern_types` (7 rows).
- `citizen_reports.category` / `concern_types.category` enum kept with `'Others'` (narrowing intentionally skipped).
- Server `.env` patched: `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=civil.alwaysdata.net`, `CACHE_STORE=database`, `LOG_LEVEL=warning`, `CORS_ALLOWED_ORIGINS=https://civil.alwaysdata.net`.
- Deployment completed 2026-12-13 (item 2 resolved in effect): `/` and `/admin/login` return 200, `/api/ping` returns 200 JSON. `vendor/` was not uploaded file-by-file; it was installed on the server with `composer install --no-dev`. Full details: `deploy\DEPLOY_RUN_REPORT_2026-12-13.md`.
- Remote scratch files removed (`upload_test*`, preflight/sync SQL and outputs, old zip); DB backup kept at `/home/civil/backups/civil_watch-backup-20261213-1032.sql`. `route:cache` still intentionally not run (item 3).

