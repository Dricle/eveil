<?php

namespace App\Http\Controllers;

use App\Enums\SocialAccountStatus;
use App\Enums\SocialPlatform;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Services\Linkedin\LinkedinClient;
use App\Support\CurrentProject;
use App\Support\LinkedinCredentials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A SECOND OAuth connection, to a SECOND LinkedIn Developer App: the
 * Community Management API's restricted `r_member_postAnalytics`
 * (post-performance polling) cannot live on the same app as Share on
 * LinkedIn - LinkedIn does not allow it, confirmed by trying. So this
 * attaches a second token to an already-connected LinkedIn `SocialAccount` rather
 * than widening `LinkedinOAuthController`'s scope.
 *
 * No fresh identity fetch on callback: it is the same member reconnecting
 * under a second app registration, and the account it belongs to already
 * travelled through in `state`.
 *
 * The same connection also brings in the Company Pages the member
 * administers, each as its own LinkedIn `SocialAccount`: organization scopes
 * live on this app only, so a page posts through this app's token while a
 * member keeps posting through the first app's.
 */
class LinkedinStatsOAuthController extends Controller
{
    /**
     * Member post stats, plus posting as (and reading the stats of) the
     * Company Pages the member administers: organization scopes only exist
     * on the Community Management app.
     */
    private const SCOPES = 'r_member_postAnalytics w_organization_social r_organization_social rw_organization_admin';

    public function redirect(Request $request, int $socialAccount, CurrentProject $currentProject, LinkedinCredentials $credentials): RedirectResponse
    {
        $account = SocialAccount::query()
            ->ownedBy($request->user())
            ->where('platform', SocialPlatform::Linkedin)
            ->findOrFail($socialAccount);

        $state = Str::random(40);
        $request->session()->put('linkedin_stats_oauth_state', $state);
        $request->session()->put('linkedin_stats_oauth_account_id', $account->id);
        $request->session()->put('linkedin_stats_oauth_project_id', $currentProject->getOrFail()->id);

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $credentials->statsClientId(),
            'redirect_uri' => route('oauth.linkedin.stats.callback'),
            'scope' => self::SCOPES,
            'state' => $state,
        ]);

        return redirect("https://www.linkedin.com/oauth/v2/authorization?{$query}");
    }

    public function callback(Request $request, LinkedinCredentials $credentials, LinkedinClient $linkedin): RedirectResponse
    {
        $state = $request->session()->pull('linkedin_stats_oauth_state');
        $accountId = $request->session()->pull('linkedin_stats_oauth_account_id');
        $projectId = $request->session()->pull('linkedin_stats_oauth_project_id');

        $project = $projectId !== null ? Project::query()->find((int) $projectId) : null;

        if ($project === null) {
            return to_route('app.home')->with('status', 'LinkedIn connection failed: the request could not be verified.');
        }

        if ($state === null || ! hash_equals($state, (string) $request->query('state')) || $accountId === null) {
            return to_route('settings.linkedin.index', ['project' => $project])->with('status', 'LinkedIn connection failed: the request could not be verified.');
        }

        $account = SocialAccount::query()->where('platform', SocialPlatform::Linkedin)->find((int) $accountId);

        if ($account === null) {
            return to_route('settings.linkedin.index', ['project' => $project])->with('status', 'That LinkedIn account no longer exists.');
        }

        $token = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => (string) $request->query('code'),
            'redirect_uri' => route('oauth.linkedin.stats.callback'),
            'client_id' => $credentials->statsClientId(),
            'client_secret' => $credentials->statsClientSecret(),
        ]);

        if (! $token->successful()) {
            $reason = $request->query('error_description') ?? $token->json('error_description') ?? $token->json('error') ?? "HTTP {$token->status()}";

            return to_route('settings.linkedin.index', ['project' => $project])->with('status', "LinkedIn did not grant performance-polling access: {$reason}");
        }

        $accessToken = (string) $token->json('access_token');
        $expiresAt = now()->addSeconds((int) $token->json('expires_in'));
        $refreshExpiresAt = $token->json('refresh_token_expires_in') !== null
            ? now()->addSeconds((int) $token->json('refresh_token_expires_in'))
            : null;

        $account->update([
            'stats_secret' => $accessToken,
            'stats_refresh_secret' => $token->json('refresh_token'),
            'stats_secret_expires_at' => $expiresAt,
            'stats_refresh_secret_expires_at' => $refreshExpiresAt,
        ]);

        // A page shares the member's Community Management token: it posts
        // with it and reads its own numbers with it, so both slots hold it.
        $pages = $linkedin->administeredPages($accessToken);

        foreach ($pages as $page) {
            $account->organization->socialAccounts()->updateOrCreate(
                ['platform' => SocialPlatform::Linkedin, 'external_id' => $page['urn']],
                [
                    'display_name' => $page['name'],
                    'handle' => $page['vanity_name'],
                    'secret' => $accessToken,
                    'refresh_secret' => $token->json('refresh_token'),
                    'secret_expires_at' => $expiresAt,
                    'refresh_secret_expires_at' => $refreshExpiresAt,
                    'stats_secret' => $accessToken,
                    'stats_refresh_secret' => $token->json('refresh_token'),
                    'stats_secret_expires_at' => $expiresAt,
                    'stats_refresh_secret_expires_at' => $refreshExpiresAt,
                    'status' => SocialAccountStatus::Active,
                    'last_error' => null,
                ],
            );
        }

        $status = match (count($pages)) {
            0 => 'Performance polling connected.',
            1 => 'Performance polling connected, and 1 Company Page added.',
            default => 'Performance polling connected, and '.count($pages).' Company Pages added.',
        };

        return to_route('settings.linkedin.index', ['project' => $project])->with('status', $status);
    }
}
