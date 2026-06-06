<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GitHubService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Handles GitHub OAuth 2.0 flow.
 *
 * Flow:
 *  1. Frontend hits /api/auth/github/redirect → browser redirected to GitHub.
 *  2. GitHub redirects back to /api/auth/github/callback with ?code=xxx.
 *  3. We exchange code for access token, upsert user, issue Sanctum token.
 *  4. Redirect frontend to /dashboard with token in query-string (or cookie).
 */
class GitHubAuthController extends Controller
{
    public function __construct(private readonly GitHubService $github) {}

    // -------------------------------------------------------------------------
    // Step 1 — Redirect to GitHub
    // -------------------------------------------------------------------------

    /**
     * Build the GitHub OAuth authorisation URL and redirect.
     */
    public function redirect(): RedirectResponse
    {
        $state = Str::random(40);
        // Store state in cache for 10 minutes
        cache(["github_oauth_state_{$state}" => true], now()->addMinutes(10));

        $query = http_build_query([
            'client_id'    => config('services.github.client_id'),
            'redirect_uri' => config('services.github.redirect'),
            'scope'        => 'read:user user:email repo',
            'state'        => $state,
        ]);

        return redirect("https://github.com/login/oauth/authorize?{$query}");
    }

    // -------------------------------------------------------------------------
    // Step 2 — Callback from GitHub
    // -------------------------------------------------------------------------

    /**
     * Exchange the OAuth code for a token, upsert the user, return a
     * Sanctum API token to the frontend.
     */
    public function callback(Request $request): RedirectResponse
    {
        $stateKey = "github_oauth_state_{$request->state}";

        // CSRF state check
        if (!$request->state || !cache()->has($stateKey)) {
            Log::warning('GitHub OAuth: state mismatch or expired', [
                'received' => $request->state,
            ]);
            return redirect(config('app.frontend_url') . '/login?error=state_mismatch');
        }

        // Clean up the state after verification
        cache()->forget($stateKey);

        if ($request->has('error')) {
            return redirect(config('app.frontend_url') . '/login?error=' . $request->error);
        }

        // Exchange code → access token
        $tokenResponse = Http::acceptJson()->post('https://github.com/login/oauth/access_token', [
            'client_id'     => config('services.github.client_id'),
            'client_secret' => config('services.github.client_secret'),
            'code'          => $request->code,
            'redirect_uri'  => config('services.github.redirect'),
        ])->throw()->json();

        $accessToken = $tokenResponse['access_token'] ?? null;

        if (!$accessToken) {
            Log::error('GitHub OAuth: no access token in response', (array) $tokenResponse);
            return redirect(config('app.frontend_url') . '/login?error=no_token');
        }

        // Fetch user profile
        $githubUser = $this->github->getAuthenticatedUser($accessToken);

        if (empty($githubUser)) {
            return redirect(config('app.frontend_url') . '/login?error=user_fetch_failed');
        }

        // Upsert user
        $user = User::updateOrCreate(
            ['github_id' => (string) $githubUser['id']],
            [
                'name'         => $githubUser['name'] ?? $githubUser['login'],
                'email'        => $githubUser['email'] ?? null,
                'github_token' => $accessToken,
                'avatar_url'   => $githubUser['avatar_url'] ?? null,
            ]
        );

        // Issue Sanctum token (delete old ones to stay tidy)
        $user->tokens()->delete();
        $sanctumToken = $user->createToken('github-auth')->plainTextToken;

        // Redirect to frontend dashboard with token
        $frontendUrl = config('app.frontend_url');
        return redirect("{$frontendUrl}/auth/callback?token=" . urlencode($sanctumToken));
    }

    // -------------------------------------------------------------------------
    // Logout
    // -------------------------------------------------------------------------

    /**
     * Revoke the current Sanctum token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    // -------------------------------------------------------------------------
    // Current user
    // -------------------------------------------------------------------------

    /**
     * Return the authenticated user's public profile.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'id'         => $request->user()->id,
            'name'       => $request->user()->name,
            'email'      => $request->user()->email,
            'avatar_url' => $request->user()->avatar_url,
        ]);
    }
}
