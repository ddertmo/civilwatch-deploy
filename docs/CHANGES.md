# Changes in deployment package

Source: `C:\Users\Administrator\Downloads\civilwatch_ceo\laravel` (read-only; not modified).
Package: `C:\Users\Administrator\Downloads\civilwatch_ceo\deploy\laravel`.

## 1. Duplicate extraction artifacts removed (copy only)
- 1,734 files with Windows collision names like `*(1).*` were excluded from the copy.
- All 1,734 were verified byte-identical to their base file (SHA-256), 0 different, 0 orphan.
- Per area: `.claude` 1, `.opencode` 15, `civ-main` 1,122, `docs` 203, `laravel` 82, `laravel\app` 36, `laravel\database\migrations` 27, `laravel\public` 146, `laravel\resources` 15, `portable` 69, root 18.
- Risk if reverted: Laravel would see 54 migration files (27 duplicates) and migration behavior becomes ambiguous/broken; deploy size/noise doubles.

## 2. Old Flutter backup removed from package
- Excluded `public/app.backup-20261207-191651/` (82 files, ~96.8 MiB). It was web-reachable in source.
- Risk if reverted: exposes old app build publicly, bloats upload.

## 3. Real `public/storage` directory removed from package
- Source had a real directory (Windows copy), not a symlink. Package omits it.
- Server must run `php artisan storage:link` after upload.
- Risk if reverted: new uploads saved to storage disk become unreachable at `/storage/...`.

## 4. Local/runtime files excluded
- Excluded: `.env`, `.env.bak`, `database/database.sqlite`, `civilwatch_FINAL.sql`, `tests/`, `phpunit.xml`, `.phpunit.result.cache`.
- Cleared generated contents: `storage/logs/*`, `storage/framework/cache/*`, `storage/framework/sessions/*`, `storage/framework/views/*`, `bootstrap/cache/*` (kept `.gitignore` files).
- Risk if reverted: leaking local secrets/DB, stale caches, broken paths.

## 5. .htaccess CSP patched (only file edited in package)
- File: `deploy/laravel/public/.htaccess`
- Added to CSP: `'wasm-unsafe-eval'` and `https://www.gstatic.com` in `script-src`; `https://www.gstatic.com` in `connect-src`; `worker-src 'self' blob:`; `child-src 'self' blob:`.
- Fixed mojibake comment marker.
- Rationale: Flutter web `/app/index.html` loads CanvasKit from gstatic and uses blob workers; prior CSP could block it.
- Did **not** add `DirectoryIndex` (Avoids 500 where `AllowOverride` disallows it). Did not change rewrite rules.
- Risk if reverted: `/app/` may fail to load CanvasKit on browsers enforcing CSP.

## 6. Deployment docs added
- `deploy/README.md`, `deploy/.env.production.example`, `deploy/docs/*`, `deploy/sql/*`, `deploy/MANIFEST.txt`.

## 7. Not changed (intentionally preserved)
- All pages, routes, controllers, models, migrations, views, logos/images, JS/CSS, Flutter app under `public/app/`.
- Super Admin / CEO / CENRO interfaces and role behavior.
- No database data changed. No migration run. No live server touched.

## 8. SQL corrections found during live run
- `10_sync.sql` now creates the `password_reset_tokens` table (Password reset broker is enabled in `config/auth.php`).
- `citizen_reports.category` and `concern_types.category` enum definitions in `10_sync.sql` now include `'Others'` (enum narrowing is intentionally skipped).
- On a DB where the tables already existed with the narrowed enum, the enum was widened data-safely via manual `ALTER TABLE ... MODIFY COLUMN` (no data touched).
- `deploy/sql/README_SQL_IMPORT.md` updated accordingly.