# Environment variables (production)

Source: `deploy/.env.production.example`. Do not copy secrets into git or chat.

| Key | Required | Value / default | Why | Preserve? |
|---|---|---|---|---|
| APP_NAME | yes | `CivilWatch` | App name | no |
| APP_ENV | yes | `production` | Disables dev behavior | no |
| APP_KEY | yes | **copy from existing server `.env`** | Encrypts sessions/cookies; changing it invalidates sessions | **YES â€” never regenerate** |
| APP_DEBUG | yes | `false` | Hides stack traces/secrets | no |
| APP_URL | yes | `https://civil.alwaysdata.net` | URL generation, storage URL, CORS assumptions | no |
| APP_TIMEZONE / REPORT_TIMEZONE | yes | `Asia/Manila` | Report timestamps | no |
| LOG_CHANNEL | yes | `stack` | Logging | no |
| LOG_LEVEL | yes | `warning` (or `info`) | Noise/control | no |
| DB_CONNECTION | yes | `mysql` | Must be mysql on Alwaysdata | no |
| DB_HOST | yes | `mysql-civil.alwaysdata.net` | Alwaysdata MySQL host | no |
| DB_PORT | yes | `3306` | MySQL port | no |
| DB_DATABASE | yes | `civil_watch` | Existing DB | no |
| DB_USERNAME | yes | `civil` | Existing DB user | no |
| DB_PASSWORD | yes | **copy from existing server `.env`** | DB auth | **YES â€” never replace blindly** |
| SESSION_DRIVER | yes | `database` | Needs `sessions` table (SQL creates it) | keep compatible |
| SESSION_DOMAIN | yes | `civil.alwaysdata.net` | Cookie scope | no |
| SESSION_SECURE_COOKIE | yes | `true` | HTTPS-only cookie | no |
| SESSION_SAME_SITE | yes | `lax` | CSRF/cookie behavior | no |
| CACHE_STORE | yes | `database` | Needs `cache` table | keep compatible |
| QUEUE_CONNECTION | yes | `database` | Needs `jobs` table | keep compatible |
| FILESYSTEM_DISK | yes | `local` | Public uploads use `public` disk via storage link | no |
| MAIL_MAILER | optional | `log` | No mail flow required now | no |
| UNISMS_* | optional | empty | OTP SMS; empty means SMS cannot send | keep real values if set |
| CORS_ALLOWED_ORIGINS | yes | `https://civil.alwaysdata.net` | Limits browser API access | no |
| SANCTUM_EXPIRATION | yes | `10080` (7 days) | Token expiry | no |
| SEED_ADMIN_PASSWORD | no | unset | Only for first admin seed on empty DB; do not set in prod | no |

## Never change on a live system
- `APP_KEY` (unless you intentionally invalidate all sessions and understand impact)
- `DB_*` credentials (unless verified)
- Any existing user password hashes (not an env var; DB data)

