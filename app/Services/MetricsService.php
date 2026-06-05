<?php

namespace App\Services;

use App\Models\Repository;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Computes all DevMetrics analytics from locally stored PR / review data.
 *
 * All metrics are calculated purely from the database — no live GitHub calls.
 */
class MetricsService
{
    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Return all metrics for a repository as a single array.
     *
     * @return array<string, mixed>
     */
    public function all(Repository $repository): array
    {
        return [
            'cycle_time'           => $this->cycleTime($repository),
            'stale_pr_count'       => $this->stalePrCount($repository),
            'review_response_time' => $this->reviewResponseTime($repository),
            'top_reviewers'        => $this->topReviewers($repository),
            'bus_factor'           => $this->busFactor($repository),
            'activity_heatmap'     => $this->activityHeatmap($repository),
            'summary'              => $this->summary($repository),
        ];
    }

    // -------------------------------------------------------------------------
    // 1. PR Cycle Time
    // -------------------------------------------------------------------------

    /**
     * Average hours from PR open to merge over the last 90 days.
     *
     * @return array{average_hours: float|null, median_hours: float|null, total_merged: int}
     */
    public function cycleTime(Repository $repository): array
    {
        $merged = $repository->pullRequests()
            ->whereNotNull('merged_at')
            ->where('github_created_at', '>=', now()->subDays(90))
            ->get(['github_created_at', 'merged_at']);

        if ($merged->isEmpty()) {
            return ['average_hours' => null, 'median_hours' => null, 'total_merged' => 0];
        }

        $hours = $merged->map(fn ($pr) =>
            $pr->github_created_at->diffInMinutes($pr->merged_at) / 60
        )->sort()->values();

        return [
            'average_hours' => round($hours->avg(), 2),
            'median_hours'  => round($this->median($hours), 2),
            'total_merged'  => $merged->count(),
        ];
    }

    // -------------------------------------------------------------------------
    // 2. Stale PRs
    // -------------------------------------------------------------------------

    /**
     * Count open PRs that have not been updated in more than 7 days.
     */
    public function stalePrCount(Repository $repository): int
    {
        return $repository->pullRequests()
            ->where('state', 'open')
            ->where('github_created_at', '<=', now()->subDays(7))
            ->count();
    }

    // -------------------------------------------------------------------------
    // 3. Review Response Time
    // -------------------------------------------------------------------------

    /**
     * Average hours from PR open to the first review over the last 90 days.
     *
     * @return array{average_hours: float|null, median_hours: float|null}
     */
    public function reviewResponseTime(Repository $repository): array
    {
        // Join PRs with their earliest review
        $rows = DB::table('pull_requests as pr')
            ->join('reviews as r', 'r.pull_request_id', '=', 'pr.id')
            ->where('pr.repository_id', $repository->id)
            ->where('pr.github_created_at', '>=', now()->subDays(90))
            ->select(
                'pr.github_created_at',
                DB::raw('MIN(r.submitted_at) as first_review_at')
            )
            ->groupBy('pr.id', 'pr.github_created_at')
            ->get();

        if ($rows->isEmpty()) {
            return ['average_hours' => null, 'median_hours' => null];
        }

        $hours = $rows->map(function ($row) {
            $open   = Carbon::parse($row->github_created_at);
            $review = Carbon::parse($row->first_review_at);
            return $open->diffInMinutes($review) / 60;
        })->sort()->values();

        return [
            'average_hours' => round($hours->avg(), 2),
            'median_hours'  => round($this->median($hours), 2),
        ];
    }

    // -------------------------------------------------------------------------
    // 4. Top Reviewers
    // -------------------------------------------------------------------------

    /**
     * Top 5 reviewers by total review count.
     *
     * @return array<int, array{reviewer: string, count: int}>
     */
    public function topReviewers(Repository $repository): array
    {
        return DB::table('reviews as r')
            ->join('pull_requests as pr', 'pr.id', '=', 'r.pull_request_id')
            ->where('pr.repository_id', $repository->id)
            ->select('r.reviewer', DB::raw('COUNT(*) as count'))
            ->groupBy('r.reviewer')
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['reviewer' => $row->reviewer, 'count' => (int) $row->count])
            ->toArray();
    }

    // -------------------------------------------------------------------------
    // 5. Bus Factor
    // -------------------------------------------------------------------------

    /**
     * Retrieve pre-calculated bus factor stored on the repository, or
     * derive a rough estimate from PR author commit counts.
     *
     * @return array{bus_factor: int, contributors: array<int, array{login: string, commits: int, percentage: float}>}
     */
    public function busFactor(Repository $repository): array
    {
        // Proxy: use PR author counts as a stand-in for commits
        $authors = $repository->pullRequests()
            ->select('author', DB::raw('COUNT(*) as pr_count'))
            ->groupBy('author')
            ->orderByDesc('pr_count')
            ->get();

        $total = $authors->sum('pr_count');

        if ($total === 0) {
            return ['bus_factor' => 0, 'contributors' => []];
        }

        $cumulative   = 0;
        $busFactor    = 0;
        $contributors = [];

        foreach ($authors as $author) {
            $cumulative += $author->pr_count;
            $busFactor++;
            $contributors[] = [
                'login'      => $author->author,
                'commits'    => (int) $author->pr_count,
                'percentage' => round(($author->pr_count / $total) * 100, 2),
            ];

            if ($cumulative / $total >= 0.51) {
                break;
            }
        }

        return [
            'bus_factor'   => $busFactor,
            'contributors' => $contributors,
        ];
    }

    // -------------------------------------------------------------------------
    // 6. Activity Heatmap
    // -------------------------------------------------------------------------

    /**
     * PR counts bucketed by day-of-week (0 = Sunday) and hour-of-day (0–23).
     *
     * Returns a flat array of {day, hour, count} objects covering the last 90 days.
     *
     * @return array<int, array{day: int, hour: int, count: int}>
     */
    public function activityHeatmap(Repository $repository): array
    {
        $rows = $repository->pullRequests()
            ->where('github_created_at', '>=', now()->subDays(90))
            ->select('github_created_at')
            ->get();

        // Build a 7×24 grid initialised to zero
        $grid = [];
        for ($d = 0; $d < 7; $d++) {
            for ($h = 0; $h < 24; $h++) {
                $grid["{$d}-{$h}"] = ['day' => $d, 'hour' => $h, 'count' => 0];
            }
        }

        foreach ($rows as $pr) {
            $dt   = $pr->github_created_at;
            $key  = $dt->dayOfWeek . '-' . $dt->hour;
            $grid[$key]['count']++;
        }

        return array_values($grid);
    }

    // -------------------------------------------------------------------------
    // Summary snapshot
    // -------------------------------------------------------------------------

    /**
     * High-level repository summary counts.
     *
     * @return array<string, int>
     */
    public function summary(Repository $repository): array
    {
        return [
            'total_prs'    => $repository->pullRequests()->count(),
            'open_prs'     => $repository->pullRequests()->where('state', 'open')->count(),
            'merged_prs'   => $repository->pullRequests()->whereNotNull('merged_at')->count(),
            'total_reviews' => DB::table('reviews')
                ->join('pull_requests', 'pull_requests.id', '=', 'reviews.pull_request_id')
                ->where('pull_requests.repository_id', $repository->id)
                ->count(),
        ];
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    private function median(Collection $sorted): float
    {
        $count = $sorted->count();

        if ($count === 0) {
            return 0.0;
        }

        $mid = (int) floor($count / 2);

        return $count % 2 === 0
            ? ($sorted[$mid - 1] + $sorted[$mid]) / 2
            : (float) $sorted[$mid];
    }
}
