# DevMetrics API Reference

Base URL: `http://localhost:8000/api`

All authenticated endpoints require:
```
Authorization: Bearer <sanctum_token>
Accept: application/json
```

---

## Auth

### `GET /auth/github/redirect`
Redirects the browser to GitHub's OAuth authorization page.

### `GET /auth/github/callback?code=&state=`
Handles the GitHub callback. Exchanges code for token, upserts user, returns redirect to:
```
{APP_FRONTEND_URL}/auth/callback?token=<sanctum_token>
```

### `GET /auth/me` 🔒
Returns authenticated user profile.
```json
{ "id": 1, "name": "Alice", "email": "alice@example.com", "avatar_url": "https://..." }
```

### `POST /auth/logout` 🔒
Revokes the current Sanctum token.

---

## Repositories

### `GET /repositories` 🔒
Syncs repo list from GitHub then returns all connected repos.
```json
[
  {
    "id": 1,
    "github_id": 123456,
    "name": "devmetrics",
    "full_name": "alice/devmetrics",
    "is_private": false,
    "language": "TypeScript",
    "last_synced_at": "2024-06-01T12:00:00Z"
  }
]
```

### `GET /repositories/{id}` 🔒
Returns a single repository.

### `DELETE /repositories/{id}` 🔒
Removes a repository and all its data from DevMetrics.

---

## Metrics

### `GET /metrics/{repoId}` 🔒
Returns all analytics for a repository. Data comes from local DB — no GitHub API call.

```json
{
  "repository": {
    "id": 1,
    "full_name": "alice/devmetrics",
    "last_synced_at": "2024-06-01T12:00:00Z"
  },
  "metrics": {
    "cycle_time": {
      "average_hours": 14.5,
      "median_hours": 8.2,
      "total_merged": 42
    },
    "stale_pr_count": 3,
    "review_response_time": {
      "average_hours": 4.1,
      "median_hours": 2.8
    },
    "top_reviewers": [
      { "reviewer": "bob", "count": 18 },
      { "reviewer": "carol", "count": 12 }
    ],
    "bus_factor": {
      "bus_factor": 2,
      "contributors": [
        { "login": "alice", "commits": 120, "percentage": 55.05 },
        { "login": "bob",   "commits": 60,  "percentage": 27.52 }
      ]
    },
    "activity_heatmap": [
      { "day": 1, "hour": 10, "count": 5 },
      { "day": 1, "hour": 14, "count": 3 }
    ],
    "summary": {
      "total_prs": 100,
      "open_prs": 8,
      "merged_prs": 88,
      "total_reviews": 220
    }
  },
  "rate_limit": {
    "remaining": 4980,
    "limit": 5000,
    "reset": 1719000000
  }
}
```

**Metric definitions:**

| Metric | Definition |
|--------|-----------|
| `cycle_time.average_hours` | Mean hours from PR open → merge (last 90 days) |
| `stale_pr_count` | Open PRs not updated in > 7 days |
| `review_response_time.average_hours` | Mean hours from PR open → first review (last 90 days) |
| `top_reviewers` | Top 5 reviewers by review count |
| `bus_factor.bus_factor` | Minimum devs whose PRs represent ≥51% of activity |
| `activity_heatmap` | 7×24 grid of PR open counts (day 0=Sun, hour 0–23) |

---

## Sync

### `POST /sync/trigger` 🔒
Dispatches a background sync job.

**Request body:**
```json
{ "repository_id": 1 }
```

**Response (202):**
```json
{
  "sync_job_id": 7,
  "status": "pending",
  "message": "Sync queued. Poll /api/sync/status/{syncId} for progress."
}
```

### `GET /sync/status/{syncId}` 🔒
Poll for sync progress.

```json
{
  "id": 7,
  "status": "running",
  "progress": 45,
  "error_message": null,
  "started_at": "2024-06-01T12:00:00Z",
  "completed_at": null
}
```

Status values: `pending` → `running` → `completed` | `failed`

### `GET /sync/history` 🔒
Returns the 10 most recent sync jobs for the authenticated user.

---

## Error Responses

| Code | Meaning |
|------|---------|
| 401 | Missing or invalid Sanctum token |
| 403 | Resource belongs to a different user |
| 404 | Resource not found |
| 422 | Validation error |
| 429 | GitHub rate limit hit during sync |
| 500 | Server error (check `storage/logs/laravel.log`) |
