# CivilWatch — session handoff / backup

Purpose: restore context in a new OpenCode session. This file contains no passwords, tokens, APP_KEY, or DB credentials.

## Live site / server
- Public site (working): https://civil.alwaysdata.net
- SSH host: `ssh-civil.alwaysdata.net`, user `civil` (password stored securely elsewhere; not in this file)
- DB host: `mysql-civil.alwaysdata.net`, db `civil_watch`, db user `civil` (same password as SSH; not in this file)
- Project root on server: `/home/civil/www/civilwatch`
- `.env` on server: preserved original `APP_KEY` and `DB_PASSWORD`; patched for production:
  - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://civil.alwaysdata.net`
  - `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=civil.alwaysdata.net`
  - `CACHE_STORE=database`, `LOG_LEVEL=warning`, `CORS_ALLOWED_ORIGINS=https://civil.alwaysdata.net`
- DB backup kept on server: `/home/civil/backups/civil_watch-backup-20261213-1032.sql`
- `.env` backup kept on server: `/home/civil/.env.civilwatch`

## What was deployed (2026-12-13)
- Clean deploy package uploaded from `C:\Users\Administrator\Downloads\civilwatch_ceo\deploy\laravel` to `/home/civil/www/civilwatch` (app/bootstrap/config/database/docs/public/resources/routes/storage + root files).
- `vendor/` was NOT uploaded file-by-file (too slow over SSH). It was installed on server with `composer install --no-dev --optimize-autoloader` (77 packages, ~6,224 files). Do not replace with local vendor.
- `.env` was not overwritten from local; server `.env` kept.
- Artisan run on server: `storage:link`, `migrate --force` ("Nothing to migrate."), config/cache/route/view clear, `config:cache`, `view:cache`. `route:cache` intentionally NOT run (duplicate route names: `admin.`, `mobile.`, `mobile.auth.`).
- Smoke tests all 200: `/`, `/admin/login`, `/api/ping` (`{"success":true,"message":"CivilWatch API is running."}`), `/robots.txt`.

## Database state
- Remote DB was empty before sync. `00_preflight.sql` inspected; `10_sync.sql` created schema.
- 20 tables total (incl. `migrations`, `password_reset_tokens`).
- `migrations`: 27 rows baselined.
- `concern_types`: 7 rows seeded (includes `Others`).
- `citizen_reports.category` and `concern_types.category` enums kept as `enum('Infrastructure','Environment','Others')` — category narrowing intentionally skipped.
- No existing data dropped/truncated/overwritten. `civilwatch_FINAL.sql` was never imported.

## Accounts created (owner-requested)
Staff (Laravel users, bcrypt hashes):
- `admin@civilwatch.ph` / role `super_admin` (password known by owner; not stored here)
- `ceo@civilwatch.ph` / role `ceo`, office `CEO` (password known by owner)
- `cenro@civilwatch.ph` / role `cenro`, office `CENRO` (password known by owner)

Mobile citizen (direct PIN login; no OTP needed for this account):
- phone stored as `639170000001` (enter `91700000001` in app), PIN is 6 digits `000000` (owner confirmed), `Test Citizen`, barangay `San Jose`, active.

Government offices seeded (idempotent): CEO, CENRO, CPWD, CDRRMO, CVO.

## Login verification status
- Verified 200: `admin@civilwatch.ph` via `POST /api/login`.
- Not verified from this PC (repeated 30s timeouts during tests, likely flaky from this machine): CEO login, CENRO login, mobile citizen `POST /api/mobile/auth/login`. Re-test from browser or another network.

## Domain status (civilwatch.com) — NOT set up
- `civilwatch.com` is registered at GoDaddy, nameservers `ns1.atom.com` / `ns2.atom.com` (DNS hosted at Atom), expires 2027-12-20.
- Current DNS: apex A = `52.20.84.62` (Atom/parking), no AAAA. `www` also points to `52.20.84.62`.
- Required to point to Alwaysdata: set apex A `185.31.41.13`, add apex AAAA `2a00:b6e0:1:20:24::1`; update `www` to same A/AAAA or CNAME to apex. Change DNS at Atom (registrar/Atom panel), not Alwaysdata.
- After DNS propagates, add/configure `civilwatch.com` (+ `www`) as site/domain in Alwaysdata panel and update server `.env` `APP_URL/SESSION_DOMAIN/CORS_ALLOWED_ORIGINS` to `https://civilwatch.com`, then `php artisan config:clear && php artisan config:cache`.
- Server `.env` was temporarily changed to `civilwatch.com` then reverted to `civil.alwaysdata.net` because domain DNS is not ready. Keep `civil.alwaysdata.net` until DNS is live.

## Remaining manual steps
1. Browser-check https://civil.alwaysdata.net (login pages) and `/app/` Flutter web (CanvasKit/WASM).
2. Change staff passwords after first login (current passwords are simple defaults).
3. Set `UNISMS_SECRET_KEY` in server `.env` if mobile OTP/SMS registration needed (currently empty; `send-otp` returns 503/not configured).
4. Do not run `route:cache` until duplicate route names are normalized.
5. When ready: set DNS for `civilwatch.com` at Atom, add domain in Alwaysdata, then switch `.env` to `civilwatch.com` and rebuild config cache.
6. `public/favicon.ico` is 0 bytes (cosmetic).

## Rules for future sessions (do not break)
- Never import `civilwatch_FINAL.sql`. Never drop/truncate/delete/overwrite DB data. No `migrate:fresh` / `migrate:refresh`.
- Do not overwrite server `.env` blindly; preserve `APP_KEY` and DB password.
- Do not upload `vendor/` over slow SSH; prefer `composer install --no-dev --optimize-autoloader` on server.
- Keep `/home/civil/backups/` and `/home/civil/.env.civilwatch`.
- Use PuTTY/plink+pscp with hostkey `ssh-ed25519 255 SHA256:5i/vJYokzNsnXAeHkwzEm+3kxPQWwsRzwXFPQ7oOvNI`; password file at `C:\Users\Administrator\AppData\Local\Temp\opencode\putty\pass.txt` (do not print).

## Key local paths
- Deploy package: `C:\Users\Administrator\Downloads\civilwatch_ceo\deploy\`
- Run report: `C:\Users\Administrator\Downloads\civilwatch_ceo\deploy\DEPLOY_RUN_REPORT_2026-12-13.md`
- This handoff: `C:\Users\Administrator\Downloads\civilwatch_ceo\deploy\docs\SESSION_HANDOFF.md`
- Quarantined source dupes: `C:\Users\Administrator\Downloads\civilwatch_ceo\_quarantine_extracted_dupes_2026-12-13\`
- PuTTY tools: `C:\Users\Administrator\AppData\Local\Temp\opencode\putty\` (`plink.exe`, `pscp.exe`, `pass.txt`)
