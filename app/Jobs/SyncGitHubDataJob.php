<?php

namespace App\Jobs;

use App\Models\PullRequest;
use App\Models\Repository;
use App\Models\Review;
use App\Models\SyncJob;
use App\Services\GitHubService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Background job that fetches all PRs and their reviews from GitHub,
 * upserts them into the local database, and tracks progress via SyncJob.
 *
 * Dispatched by: SyncController::trigger()
 * Queue:         database (QUEUE_CONNECTION=database)
 */
class SyncGitHubDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Maximum attempts before the job is marked failed. */
    public int $tries = 3;

    /** Seconds to wait before retrying after a failure. */
    public int $backoff = 10;

    /** Seconds before the job is considered timed out. */
    public int $timeout = 300;

    public function __construct(
        private readonly Repository $repository,
        private readonly SyncJob    $syncJob,
        private readonly string     $token,
    ) {}

    // -------------------------------------------------------------------------

    public function handle(GitHubService $github): void
    {
        $this->updateStatus('running', 0);

        try {
            [$owner, $repo] = explode('/', $this->repository->full_name);

            // ---- Step 1: Fetch all PRs (progress 0 → 50) -------------------
            $prs = $github->getPullRequests($this->token, $owner, $repo);

            $this->updateStatus('running', 10);

            $total    = count($prs);
            $synced   = 0;

            foreach ($prs as $prData) {
                $pr = $this->upsertPullRequest($prData);

                // ---- Step 2: Fetch reviews for each PR (progress 10 → 90) --
                $reviews = $github->getReviews($this->token, $owner, $repo, $prData['number']);

                foreach ($reviews as $reviewData) {
                    $this->upsertReview($pr->id, $reviewData);
                }

                $synced++;
                $progress = (int) (10 + ($synced / max($total, 1)) * 80);
                $this->updateStatus('running', $progress);
            }

            // ---- Step 3: Finalise -------------------------------------------
            $this->repository->update(['last_synced_at' => now()]);
            $this->updateStatus('completed', 100);

            Log::info("SyncGitHubDataJob completed for repo {$this->repository->full_name}", [
                'pr_count' => $total,
            ]);
        } catch (Throwable $e) {
            $this->updateStatus('failed', $this->syncJob->progress, $e->getMessage());
            Log::error("SyncGitHubDataJob failed for repo {$this->repository->full_name}", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e; // Let Laravel queue retry machinery handle it
        }
    }

    // -------------------------------------------------------------------------
    // Called when all retries are exhausted
    // -------------------------------------------------------------------------

    public function failed(Throwable $exception): void
    {
        $this->updateStatus('failed', $this->syncJob->progress, $exception->getMessage());
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Upsert a GitHub PR array into the pull_requests table.
     */
    private function upsertPullRequest(array $data): PullRequest
    {
        return PullRequest::updateOrCreate(
            [
                'repository_id' => $this->repository->id,
                'github_id'     => $data['id'],
            ],
            [
                'number'            => $data['number'],
                'title'             => $data['title'],
                'author'            => $data['user']['login'] ?? 'unknown',
                'state'             => $data['merged_at'] ? 'merged' : $data['state'],
                'github_created_at' => $data['created_at'],
                'merged_at'         => $data['merged_at'] ?? null,
                'closed_at'         => $data['closed_at'] ?? null,
                'additions'         => $data['additions'] ?? 0,
                'deletions'         => $data['deletions'] ?? 0,
                'changed_files'     => $data['changed_files'] ?? 0,
            ]
        );
    }

    /**
     * Upsert a GitHub review array into the reviews table.
     */
    private function upsertReview(int $pullRequestId, array $data): Review
    {
        return Review::updateOrCreate(
            [
                'pull_request_id' => $pullRequestId,
                'github_id'       => $data['id'],
            ],
            [
                'reviewer'     => $data['user']['login'] ?? 'unknown',
                'submitted_at' => $data['submitted_at'] ?? now(),
                'state'        => $data['state'] ?? 'COMMENTED',
            ]
        );
    }

    /**
     * Persist sync job status and progress.
     */
    private function updateStatus(string $status, int $progress, ?string $error = null): void
    {
        $this->syncJob->update(array_filter([
            'status'       => $status,
            'progress'     => $progress,
            'error_message' => $error,
            'started_at'   => $status === 'running' && !$this->syncJob->started_at ? now() : null,
            'completed_at' => in_array($status, ['completed', 'failed']) ? now() : null,
        ], fn ($v) => $v !== null));

        $this->syncJob->refresh();
    }
}
