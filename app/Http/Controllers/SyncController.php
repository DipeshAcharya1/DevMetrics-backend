<?php

namespace App\Http\Controllers;

use App\Jobs\SyncGitHubDataJob;
use App\Models\Repository;
use App\Models\SyncJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manages background GitHub data sync operations.
 */
class SyncController extends Controller
{
    // -------------------------------------------------------------------------

    /**
     * POST /api/sync/trigger
     *
     * Dispatches a background job to sync PRs & reviews for the given repo.
     *
     * Body: { "repository_id": 1 }
     */
    public function trigger(Request $request): JsonResponse
    {
        $request->validate([
            'repository_id' => 'required|integer',
        ]);

        /** @var Repository $repo */
        $repo = $request->user()
            ->repositories()
            ->findOrFail($request->repository_id);

        // Create a tracking record
        $syncJob = SyncJob::create([
            'user_id'       => $request->user()->id,
            'repository_id' => $repo->id,
            'status'        => 'pending',
            'progress'      => 0,
        ]);

        // Push job onto the database queue
        SyncGitHubDataJob::dispatch($repo, $syncJob, $request->user()->github_token);

        return response()->json([
            'sync_job_id' => $syncJob->id,
            'status'      => $syncJob->status,
            'message'     => 'Sync queued. Poll /api/sync/status/{syncId} for progress.',
        ], 202);
    }

    // -------------------------------------------------------------------------

    /**
     * GET /api/sync/status/{syncId}
     *
     * Returns the current status and progress of a sync job.
     */
    public function status(Request $request, int $syncId): JsonResponse
    {
        $syncJob = SyncJob::where('id', $syncId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return response()->json([
            'id'            => $syncJob->id,
            'status'        => $syncJob->status,
            'progress'      => $syncJob->progress,
            'error_message' => $syncJob->error_message,
            'started_at'    => $syncJob->started_at?->toIso8601String(),
            'completed_at'  => $syncJob->completed_at?->toIso8601String(),
        ]);
    }

    // -------------------------------------------------------------------------

    /**
     * GET /api/sync/history
     *
     * Returns the 10 most recent sync jobs for the authenticated user.
     */
    public function history(Request $request): JsonResponse
    {
        $jobs = $request->user()
            ->syncJobs()
            ->with('repository:id,full_name')
            ->latest()
            ->limit(10)
            ->get();

        return response()->json($jobs);
    }
}
