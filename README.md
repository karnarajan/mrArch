# Mr. Arch

Construction site-to-office SaaS for small and mid-size builders: India first, then the US.

| Folder | What |
| --- | --- |
| `backend/` | Laravel API (PHP 8.3+, MySQL/MariaDB). Every row carries `organisation_id`. |
| `app/` | Flutter app: web now; Android, iOS, Windows and macOS from the same code. |
| `deploy-kit/` | Packs both into `deploy/` for GoDaddy cPanel hosting. |
| `.github/workflows/deploy-godaddy.yml` | Tests, builds and uploads to royalcalif.com/mrarch on every push to `main`. |

## Run locally

```bash
cd backend && composer install && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate && php artisan serve   # API on :8000
cd app && flutter run -d chrome --dart-define=API_BASE=http://127.0.0.1:8000/
```

Tests: `cd backend && php artisan test`.

## Deploy

Push to `main`. The workflow lists the secrets it needs at the top of the file. Migrations run through
`POST /api/system/migrate` with a key derived from the secrets, since shared hosting has no SSH.
