<?php

namespace App\Http\Controllers;

use App\Models\Repository;
use App\Services\GitHubService;
use App\Services\MetricsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Serves pre-calculated analytics metrics for a given repository.
 *
 * All data is computed from the locally synced pull_requests / reviews tables.
 * Trigger a sync first via POST /api/sync/trigger to populate fresh data.
 */
class MetricsController extends Controller
{
    public function __construct(
        private readonly MetricsService $metrics,
        private readonly GitHubService  $github,
    ) {}

    // -------------------------------------------------------------------------

    /**
     * GET /api/metrics/{repoId}
     *
     * Returns all analytics metrics for the given repository.
     * The repository must belong to the authenticated user.
     */
    public function show(Request $request, int $repoId): JsonResponse
    {
        /** @var Repository $repo */
        $repo = $request->user()
            ->repositories()
            ->findOrFail($repoId);

        $metrics = $this->metrics->all($repo);

        // Append live rate-limit info so the frontend can warn the user
        $rateLimit = $this->github->getRateLimit($request->user()->github_token);

        return response()->json([
            'repository' => [
                'id'             => $repo->id,
                'full_name'      => $repo->full_name,
                'last_synced_at' => $repo->last_synced_at?->toIso8601String(),
            ],
            'metrics'    => $metrics,
            'rate_limit' => $rateLimit,
        ]);
    }
}
