# DevMetrics Backend

Laravel 12 REST API for GitHub analytics.

## Quick Start

```bash
composer install
cp .env.example .env
# Edit .env — DB + GitHub OAuth credentials
php artisan key:generate
php artisan migrate

php artisan serve                              # Terminal 1
php artisan queue:work --tries=3 --timeout=300 # Terminal 2
```

## Documentation

| Doc | Description |
|-----|-------------|
| [`docs/setup.md`](docs/setup.md) | Step-by-step install, DB setup, OAuth app creation |
| [`docs/architecture.md`](docs/architecture.md) | Data flow, design decisions, model relationships |
| [`docs/api-reference.md`](docs/api-reference.md) | Every endpoint with request/response examples |

## Key Files

| File | Purpose |
|------|---------|
| `app/Services/GitHubService.php` | GitHub REST API wrapper (paginated, retrying) |
| `app/Services/MetricsService.php` | Analytics calculations from local DB |
| `app/Jobs/SyncGitHubDataJob.php` | Queued job — fetch PRs + reviews + update progress |
| `routes/api.php` | All API routes |
| `config/cors.php` | CORS for the Next.js frontend |

## Environment Variables

```dotenv
DB_CONNECTION=mysql
DB_DATABASE=devmetrics
QUEUE_CONNECTION=database
GITHUB_CLIENT_ID=
GITHUB_CLIENT_SECRET=
GITHUB_REDIRECT_URI=http://localhost:8000/api/auth/github/callback
APP_FRONTEND_URL=http://localhost:3000
SANCTUM_STATEFUL_DOMAINS=localhost:3000
```

See [`../README.md`](../README.md) for the full project setup guide.
