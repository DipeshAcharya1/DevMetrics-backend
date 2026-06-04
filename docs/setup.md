# Backend Setup Guide

## 1. Prerequisites

| Tool | Version | Check |
|------|---------|-------|
| PHP | 8.2+ | `php -v` |
| Composer | 2.x | `composer -V` |
| MySQL | 8.0+ | `mysql --version` |
| Node.js | 18+ (optional, for Vite) | `node -v` |

---

## 2. Install Dependencies

```bash
cd devmetrics-backend
composer install
```

---

## 3. Configure Environment

```bash
cp .env.example .env
```

Edit `.env`:

```dotenv
APP_KEY=                        # filled by step 4
APP_FRONTEND_URL=http://localhost:3000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=devmetrics
DB_USERNAME=root
DB_PASSWORD=your_password

QUEUE_CONNECTION=database

GITHUB_CLIENT_ID=your_client_id
GITHUB_CLIENT_SECRET=your_client_secret
GITHUB_REDIRECT_URI=http://localhost:8000/api/auth/github/callback

SANCTUM_STATEFUL_DOMAINS=localhost:3000
```

---

## 4. Generate Application Key

```bash
php artisan key:generate
```

This sets `APP_KEY` in `.env`. The key encrypts `github_token` values at rest.

---

## 5. Create MySQL Database

```sql
CREATE DATABASE devmetrics CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

---

## 6. Run Migrations

```bash
php artisan migrate
```

Creates tables: `users`, `repositories`, `pull_requests`, `reviews`, `sync_jobs`, `jobs`, `failed_jobs`, `cache`, `sessions`.

---

## 7. GitHub OAuth App

1. Go to **GitHub → Settings → Developer Settings → OAuth Apps → New OAuth App**
2. Set:
   - **Application name**: DevMetrics Local
   - **Homepage URL**: `http://localhost:3000`
   - **Authorization callback URL**: `http://localhost:8000/api/auth/github/callback`
3. Copy **Client ID** → `GITHUB_CLIENT_ID`
4. Generate and copy **Client Secret** → `GITHUB_CLIENT_SECRET`

---

## 8. Start the Server

```bash
# Terminal 1 — API server
php artisan serve

# Terminal 2 — Queue worker (required for background sync)
php artisan queue:work --tries=3 --timeout=300
```

---

## 9. Verify

```bash
curl http://localhost:8000/up
# → {"status":"ok"}

curl http://localhost:8000/api/auth/github/redirect
# → 302 redirect to github.com
```

---

## Troubleshooting

| Issue | Fix |
|-------|-----|
| `No application encryption key` | Run `php artisan key:generate` |
| `SQLSTATE[HY000] [2002]` | Check MySQL is running and DB credentials are correct |
| Sync jobs not running | Start `php artisan queue:work` |
| CORS errors from frontend | Check `APP_FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` match your Next.js URL |
| GitHub token fetch fails | Verify `GITHUB_CLIENT_ID` / `GITHUB_CLIENT_SECRET` and callback URL |
