<?php

namespace App\Http\Controllers;

use App\Models\Repository;
use App\Services\GitHubService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manages the authenticated user's connected GitHub repositories.
 */
class RepositoryController extends Controller
{
    public function __construct(private readonly GitHubService $github) {}

    // -------------------------------------------------------------------------

    /**
     * GET /api/repositories
     *
     * Returns the repositories the user has already imported into DevMetrics.
     * Triggers a lightweight live fetch from GitHub to keep the list fresh.
     */
    public function index(Request $request): JsonResponse
    {
        $user  = $request->user();
        $token = $user->github_token;

        // Sync repo list from GitHub on every request (lightweight metadata only)
        $githubRepos = $this->github->getUserRepos($token);

        foreach ($githubRepos as $repo) {
            Repository::updateOrCreate(
                ['user_id' => $user->id, 'github_id' => $repo['id']],
                [
                    'name'           => $repo['name'],
                    'full_name'      => $repo['full_name'],
                    'is_private'     => $repo['private'] ?? false,
                    'default_branch' => $repo['default_branch'] ?? 'main',
                    'language'       => $repo['language'] ?? null,
                ]
            );
        }

        $repositories = $user->repositories()
            ->orderByDesc('last_synced_at')
            ->orderBy('full_name')
            ->get([
                'id', 'github_id', 'name', 'full_name',
                'is_private', 'language', 'last_synced_at',
            ]);

        return response()->json($repositories);
    }

    // -------------------------------------------------------------------------

    /**
     * GET /api/repositories/{id}
     *
     * Returns a single repository (must belong to the authenticated user).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $repo = $request->user()
            ->repositories()
            ->findOrFail($id);

        return response()->json($repo);
    }

    // -------------------------------------------------------------------------

    /**
     * DELETE /api/repositories/{id}
     *
     * Removes a repository and all associated data from DevMetrics.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $repo = $request->user()->repositories()->findOrFail($id);
        $repo->delete();

        return response()->json(['message' => 'Repository removed.']);
    }
}
