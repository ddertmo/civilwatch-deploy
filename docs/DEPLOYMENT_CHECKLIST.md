# Deployment checklist (Alwaysdata)

Target:
- site: `https://civil.alwaysdata.net`
- app: `/home/civil/www/civilwatch`
- document root: `/home/civil/www/civilwatch/public`
- db: `civil_watch` on `mysql-civil.alwaysdata.net` user `civil`

## 0. Stop conditions
Stop and report before proceeding if:
- any command would drop/truncate/delete data
- backup is missing
- preflight shows unexpected tables/users/row counts
- `category_others_rows > 0` and you are considering enum narrowing
- server `.env` contains values you do not understand

## 1. Backup database first (server)
```bash
mkdir -p /home/civil/backups
mysqldump --host=mysql-civil.alwaysdata.net --user=civil --password \
  --single-transaction --no-tablespaces --routines --triggers --hex-blob \
  civil_watch > /home/civil/backups/civil_watch-$(date +%Y%m%d-%H%M).sql
ls -lh /home/civil/backups/
grep -c "CREATE TABLE" /home/civil/backups/civil_watch-*.sql | tail -n 1
tail -n 2 /home/civil/backups/civil_watch-*.sql
```
Expected: file exists, non-zero size, `CREATE TABLE` count > 0, ends with `-- Dump completed`.
If it fails: fix credentials/host; do not continue.

## 2. Run read-only preflight
Use `deploy/sql/00_preflight.sql` in phpMyAdmin (database `civil_watch`) or mysql CLI.
Save the output.
Confirm: row counts for users/citizens/citizen_reports look real; note missing tables/columns.

## 3. Apply forward-only SQL sync
Run `deploy/sql/10_sync.sql`.
Expected: no destructive errors; verification SELECTs show `sessions_table_exists = 1`, `migrations_count >= 27`.
If CREATE ROUTINE denied: use fallback in `deploy/sql/README_SQL_IMPORT.md`.

## 4. Upload code (never overwrite .env)
Preferred (from a machine with SSH/rsync):
```bash
rsync -avz --delete \
  --exclude '.env' \
  --exclude '.env.*' \
  --exclude 'storage/app/public/*' \
  --exclude 'public/storage' \
  deploy/laravel/ civil@ssh-civil.alwaysdata.net:/home/civil/www/civilwatch/
```
SFTP fallback: upload `deploy/laravel/*` into `/home/civil/www/civilwatch/`, but do not delete server files you do not understand. Never upload `.env`. Never upload `public/storage`.

Expected: `artisan`, `public/index.php`, `public/.htaccess`, `app/`, `vendor/` present on server.

## 5. Alwaysdata panel config
- Sites -> `civil.alwaysdata.net` -> set application/site root / working dir to `/home/civil/www/civilwatch/public` (exact field name varies by panel).
- PHP version: 8.2+ (8.3 preferred).
- Force HTTPS.
- Restart site if panel requires.

Expected: `https://civil.alwaysdata.net/api/ping` returns JSON 200 (already does); `/` serves login page; `/admin/login` no longer 500.

## 6. Server .env (preserve secrets)
```bash
cd /home/civil/www/civilwatch
cp -n .env .env.bak.$(date +%Y%m%d-%H%M) 2>/dev/null || true
ls -la .env
```
If `.env` missing: copy `deploy/.env.production.example` as `.env` and fill `APP_KEY` and `DB_PASSWORD` from backup/known values.
If `.env` exists: keep existing `APP_KEY` and `DB_PASSWORD`; set/fix:
- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL=https://civil.alwaysdata.net`
- `DB_CONNECTION=mysql`
- `DB_HOST=mysql-civil.alwaysdata.net`
- `DB_PORT=3306`
- `DB_DATABASE=civil_watch`
- `DB_USERNAME=civil`
- `SESSION_DRIVER=database`
- `SESSION_SECURE_COOKIE=true`
- `CACHE_STORE=database`
- `CORS_ALLOWED_ORIGINS=https://civil.alwaysdata.net`

Do not print secret values.

## 7. Dependencies / Laravel commands (server SSH)
```bash
cd /home/civil/www/civilwatch
php -v
composer --version
composer install --no-dev --optimize-autoloader
php artisan storage:link
php artisan migrate --force
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan view:cache
```
Expected:
- `storage:link` creates `public/storage -> .../storage/app/public`.
- `migrate --force` reports nothing to migrate (baseline already inserted).
- No command prints DB password or APP_KEY.

Do **not** run `route:cache` (duplicate route names; see `UNRESOLVED.md`).

## 8. Permissions
```bash
cd /home/civil/www/civilwatch
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \;
ls -ld storage storage/logs storage/framework bootstrap/cache public/storage
```
Expected: writable by web/PHP user; `public/storage` is a symlink.

## 9. Smoke tests
```bash
curl -I https://civil.alwaysdata.net/
curl -I https://civil.alwaysdata.net/admin/login
curl -s https://civil.alwaysdata.net/api/ping
curl -I https://civil.alwaysdata.net/robots.txt
curl -I https://civil.alwaysdata.net/app/index.html
curl -I https://civil.alwaysdata.net/img/CVlogo.jpg
```
Expected: `/` 200, `/admin/login` 200, `/api/ping` 200 JSON, assets 200.  
Browser: open `/admin/login`, sign in with an existing admin account (do not reset password), confirm dashboard loads and report list loads.

## 10. Rollback
- Code: restore previous release directory contents (keep `.env`).
- DB: restore mysqldump backup (destructive to current DB state; stop writes first).
- Then:
  ```bash
  php artisan config:clear
  php artisan cache:clear
  php artisan view:clear
  ```
SQL sync has no down migration. Backup restore is the rollback.

