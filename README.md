# CivilWatch â€” deployment package (prepared)

This folder is a **clean, deploy-ready copy** built from `C:\Users\Administrator\Downloads\civilwatch_ceo\laravel` on 2026-12-13. The original project was not modified.

## Contents
- `laravel/` â€” Laravel 12 app (public web root is `laravel/public`). No `.env`, no sqlite DB, no tests, no duplicate `(1)` files, no `public/storage` dir, no old Flutter backup.
- `sql/00_preflight.sql` â€” read-only DB inspection (run first).
- `sql/10_sync.sql` â€” forward-only, idempotent schema sync + migrations baseline (run second).
- `sql/README_SQL_IMPORT.md` â€” SQL import/runbook.
- `.env.production.example` â€” production env template (no secrets).
- `docs/DEPLOYMENT_CHECKLIST.md` â€” exact deploy steps.
- `docs/ENVIRONMENT_VARIABLES.md` â€” env key reference.
- `docs/CHANGES.md` â€” what changed vs source.
- `docs/UNRESOLVED.md` â€” items needing decision/verification.
- `docs/SESSION_HANDOFF.md` �? session backup: server state, accounts (no secrets), domain/DNS status, next steps.
- `DEPLOY_RUN_REPORT_2026-12-13.md` �? what was actually executed on 2026-12-13.
- `MANIFEST.txt` â€” file/byte manifest of `laravel/`.

## Order
1. Read `docs/DEPLOYMENT_CHECKLIST.md`.
2. Backup live DB.
3. Run `sql/00_preflight.sql`, review.
4. Run `sql/10_sync.sql`.
5. Upload `laravel/` (never overwrite server `.env`; never upload `public/storage`).
6. Set Alwaysdata site document root to `/home/civil/www/civilwatch/public`.
7. Merge env, install composer deps, `storage:link`, clear/cache config, fix perms.
8. Smoke test.

## Flutter app (this repo is the combined real repo)

- `flutter/` — the CIVILWATCH citizen Flutter app (copied from
  `APP-WITH-WEB/prc/civ-main`). It is **source only in this repo**: do not
  upload `flutter/` to the Alwaysdata server.
- API base URL: `https://civil.alwaysdata.net/api`
  (`flutter/lib/core/config/api_config.dart`).
- APK builds: `.github/workflows/build-apk.yml` (Flutter 3.44.6 pinned,
  JDK 17, working-directory `flutter/`) publishes the rolling
  `apk-latest` release with `CivilWatch.apk`, its `.sha256`, and
  `version.json` (real versionCode, size, ABI) on every push to `main`
  that touches `flutter/`.
- `laravel/` remains the backend deploy package above — **do not redeploy
  an older local Laravel over the hosted server**; the hosted backend is
  newer than snapshots in git history.

## Hard warnings
- **Backup first.** No automatic rollback exists for SQL.
- **Never import** `laravel/civilwatch_FINAL.sql` (outdated; would destroy data).
- **Never overwrite** the server `.env` (contains live APP_KEY/DB_PASSWORD).
- **Never run** `migrate:fresh`, `migrate:refresh`, `db:wipe`, or destructive seeders.
- `public/storage` is intentionally absent; create it on the server with `php artisan storage:link`.
