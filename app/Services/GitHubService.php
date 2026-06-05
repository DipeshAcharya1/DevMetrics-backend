<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Wraps the GitHub REST API v3.
 *
 * All methods accept a personal access token so that multiple users
 * can use the service without a shared state.
 */
class GitHubService
{
    private const BASE_URL   = 'https://api.github.com';
    private const PER_PAGE   = 100;
    private const MAX_PAGES  = 10; // safety cap — 1000 items max per resource

    // -------------------------------------------------------------------------
    // Factory
    // -------------------------------------------------------------------------

    /**
     * Build an authenticated HTTP client for the given token.
     */
    private function client(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->baseUrl(self::BASE_URL)
            ->withHeaders([
                'Accept'     => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => '2022-11-28',
            ])
            ->timeout(30)
            ->retry(3, 500, fn (\Exception $e) => $e->getCode() !== 403);
    }

    // -------------------------------------------------------------------------
    // User
    // -------------------------------------------------------------------------

    /**
     * Fetch the authenticated user's profile from GitHub.
     *
     * @return array<string, mixed>
     */
    public function getAuthenticatedUser(string $token): array
    {
        $response = $this->client($token)->get('/user');

        if ($response->failed()) {
            Log::error('GitHubService::getAuthenticatedUser failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            return [];
        }

        return $response->json();
    }

    // -------------------------------------------------------------------------
    // Repositories
    // -------------------------------------------------------------------------

    /**
     * Fetch all repositories accessible to the authenticated user
     * (own + organization repos, public + private).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getUserRepos(string $token): array
    {
        return $this->paginate($token, '/user/repos', [
            'sort'      => 'updated',
            'direction' => 'desc',
            'affiliation' => 'owner,collaborator,organization_member',
        ]);
    }

    // -------------------------------------------------------------------------
    // Pull Requests
    // -------------------------------------------------------------------------

    /**
     * Fetch all pull requests for a repository (all states).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPullRequests(string $token, string $owner, string $repo): array
    {
        return $this->paginate($token, "/repos/{$owner}/{$repo}/pulls", [
            'state'     => 'all',
            'sort'      => 'created',
            'direction' => 'desc',
        ]);
    }

    // -------------------------------------------------------------------------
    // Reviews
    // -------------------------------------------------------------------------

    /**
     * Fetch all reviews for a single pull request.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getReviews(string $token, string $owner, string $repo, int $prNumber): array
    {
        return $this->paginate($token, "/repos/{$owner}/{$repo}/pulls/{$prNumber}/reviews");
    }

    // -------------------------------------------------------------------------
    // Commits / Bus Factor
    // -------------------------------------------------------------------------

    /**
     * Fetch contributor commit stats and calculate the bus factor.
     *
     * Bus factor = minimum number of developers whose absence would leave
     * the project with < 51% of all commits represented.
     *
     * @return array{bus_factor: int, contributors: array<int, array{login: string, commits: int, percentage: float}>}
     */
    public function calculateBusFactor(string $token, string $owner, string $repo): array
    {
        $response = $this->client($token)->get("/repos/{$owner}/{$repo}/stats/contributors");

        // GitHub may return 202 while it computes stats — retry once after a short wait
        if ($response->status() === 202) {
            sleep(3);
            $response = $this->client($token)->get("/repos/{$owner}/{$repo}/stats/contributors");
        }

        if ($response->failed() || empty($response->json())) {
            return ['bus_factor' => 0, 'contributors' => []];
        }

        $stats = collect($response->json())
            ->map(fn (array $c) => [
                'login'   => $c['author']['login'] ?? 'unknown',
                'commits' => $c['total'] ?? 0,
            ])
            ->sortByDesc('commits')
            ->values();

        $totalCommits = $stats->sum('commits');

        if ($totalCommits === 0) {
            return ['bus_factor' => 0, 'contributors' => []];
        }

        // Walk through sorted contributors until cumulative share >= 51%
        $cumulative   = 0;
        $busFactor    = 0;
        $contributors = [];

        foreach ($stats as $contributor) {
            $cumulative  += $contributor['commits'];
            $busFactor++;
            $contributors[] = [
                'login'      => $contributor['login'],
                'commits'    => $contributor['commits'],
                'percentage' => round(($contributor['commits'] / $totalCommits) * 100, 2),
            ];

            if ($cumulative / $totalCommits >= 0.51) {
                break;
            }
        }

        return [
            'bus_factor'   => $busFactor,
            'contributors' => $contributors,
        ];
    }

    // -------------------------------------------------------------------------
    // Rate-limit helper
    // -------------------------------------------------------------------------

    /**
     * Return remaining and reset timestamp for the current token.
     *
     * @return array{remaining: int, limit: int, reset: int}
     */
    public function getRateLimit(string $token): array
    {
        $response = $this->client($token)->get('/rate_limit');

        if ($response->failed()) {
            return ['remaining' => 0, 'limit' => 0, 'reset' => 0];
        }

        $core = $response->json('resources.core', []);

        return [
            'remaining' => $core['remaining'] ?? 0,
            'limit'     => $core['limit']     ?? 0,
            'reset'     => $core['reset']     ?? 0,
        ];
    }

    // -------------------------------------------------------------------------
    // Internal — pagination helper
    // -------------------------------------------------------------------------

    /**
     * Transparently paginate a GitHub API endpoint and collect all results.
     *
     * @param  array<string, mixed> $query
     * @return array<int, array<string, mixed>>
     */
    private function paginate(string $token, string $path, array $query = []): array
    {
        $results = [];
        $page    = 1;

        do {
            $response = $this->client($token)->get($path, array_merge($query, [
                'per_page' => self::PER_PAGE,
                'page'     => $page,
            ]));

            if ($response->failed()) {
                Log::warning("GitHubService::paginate failed on {$path}", [
                    'page'   => $page,
                    'status' => $response->status(),
                ]);
                break;
            }

            $data = $response->json();

            if (!is_array($data) || empty($data)) {
                break;
            }

            $results = array_merge($results, $data);
            $page++;

        } while (count($data) === self::PER_PAGE && $page <= self::MAX_PAGES);

        return $results;
    }
}
