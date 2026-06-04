# DevMetrics Backend — Architecture

## Overview

```
GitHub API
    │
    ▼
GitHubService          ← thin HTTP wrapper (paginated, retrying)
    │
    ├── RepositoryController  ← syncs repo list on every GET /repositories
    │
    ├── SyncGitHubDataJob     ← queued job: fetches PRs + reviews in bulk
    │         │
    │         └── updates SyncJob (progress 0→100)
    │
    └── MetricsService        ← pure-DB calculations (no live API calls)
              │
              └── MetricsController  ← GET /metrics/{repoId}
```

## Data Flow

1. **Auth** — User clicks "Sign in with GitHub" → Laravel redirects to GitHub OAuth → callback stores encrypted `github_token` + issues Sanctum token.
2. **Repo list** — `GET /api/repositories` fetches repos from GitHub live (lightweight metadata) and upserts them locally.
3. **Sync** — `POST /api/sync/trigger` dispatches `SyncGitHubDataJob` onto the `database` queue. The job fetches all PRs + their reviews, upserts them, and updates `sync_jobs.progress`.
4. **Metrics** — `GET /api/metrics/{repoId}` reads from local tables only — zero GitHub API calls. The frontend can poll metrics freely without hitting rate limits.

## Key Design Decisions

| Decision | Reason |
|----------|--------|
| `github_token` stored encrypted | Laravel `encrypted` cast uses `APP_KEY` (AES-256-CBC). Never exposed in responses. |
| Metrics from local DB only | Avoids GitHub rate limits; data is always fast. |
| Database queue | Zero external dependencies — works with MySQL out of the box. |
| Paginated GitHub fetches | Handles repos with >100 PRs transparently. |
| Bus factor from PR authors | Proxy metric when commit stats are slow (GitHub computes stats async). |

## Models & Relationships

```
User
 └── hasMany → Repository
      └── hasMany → PullRequest
           └── hasMany → Review
 └── hasMany → SyncJob
      └── belongsTo → Repository (nullable)
```

## Queue Worker

```bash
php artisan queue:work --tries=3 --timeout=300
```

`SyncGitHubDataJob` retries up to 3 times with 10s backoff. Failed jobs land in `failed_jobs` table and can be retried with `php artisan queue:retry all`.
