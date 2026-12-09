<?php

namespace App\Http\Controllers;

use App\Enums\SocialAccountStatus;
use App\Enums\SocialPlatform;
use App\Models\Project;
use App\Support\CurrentProject;
use App\Support\LinkedinCredentials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Connects the organization's LinkedIn member profile via OAuth
 * (`w_member_social`). No Socialite: a two-endpoint authorize/token flow does
 * not earn a new dependency, and `symfony/http-client` (already required by
 * `laravel/ai`) covers it through Laravel's `Http` facade.
 *
 * Grants to specific projects are a separate step on the LinkedIn account
 * screen (`SocialAccountController::update()`), same as a mailbox: the
 * account connects first, which projects may use it is chosen afterwards.
 */
class LinkedinOAuthController extends Controller
{
    public function redirect(Request $request, CurrentProject $currentProject, LinkedinCredentials $credentials): RedirectResponse
    {
        $state = Str::random(40);
        $request->session()->put('linkedin_oauth_state', $state);
        $request->session()->put('linkedin_oauth_project_id', $currentProject->getOrFail()->id);
        // Connected from the onboarding, the run continues there rather than
        // on the settings screen it never visited.
        $request->session()->put('linkedin_oauth_from_onboarding', $request->boolean('onboarding'));

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $credentials->clientId(),
            'redirect_uri' => route('oauth.linkedin.callback'),
            'scope' => 'openid profile w_member_social',
            'state' => $state,
        ]);

        return redirect("https://www.linkedin.com/oauth/v2/authorization?{$query}");
    }

    public function callback(Request $request, LinkedinCredentials $credentials): RedirectResponse
    {
        $state = $request->session()->pull('linkedin_oauth_state');
        $projectId = $request->session()->pull('linkedin_oauth_project_id');
        $fromOnboarding = (bool) $request->session()->pull('linkedin_oauth_from_onboarding', false);

        $project = $projectId !== null ? Project::query()->find((int) $projectId) : null;

        if ($project === null) {
            return to_route('app.home')->with('status', 'LinkedIn connection failed: the request could not be verified.');
        }

        if ($state === null || ! hash_equals($state, (string) $request->query('state'))) {
            return to_route('settings.linkedin.index', ['project' => $project])->with('status', 'LinkedIn connection failed: the request could not be verified.');
        }

        $token = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => (string) $request->query('code'),
            'redirect_uri' => route('oauth.linkedin.callback'),
            'client_id' => $credentials->clientId(),
            'client_secret' => $credentials->clientSecret(),
        ]);

        if (! $token->successful()) {
            return to_route('settings.linkedin.index', ['project' => $project])->with('status', 'LinkedIn did not grant access. Try connecting again.');
        }

        $identity = Http::withToken((string) $token->json('access_token'))
            ->get('https://api.linkedin.com/v2/userinfo');

        if (! $identity->successful()) {
            return to_route('settings.linkedin.index', ['project' => $project])->with('status', 'Connected, but LinkedIn did not return the profile.');
        }

        $organization = $project->organization;

        $account = $organization->socialAccounts()->updateOrCreate(
            ['platform' => SocialPlatform::Linkedin, 'external_id' => 'urn:li:person:'.$identity->json('sub')],
            [
                'display_name' => (string) $identity->json('name'),
                'secret' => (string) $token->json('access_token'),
                'refresh_secret' => $token->json('refresh_token'),
                'secret_expires_at' => now()->addSeconds((int) $token->json('expires_in')),
                'refresh_secret_expires_at' => $token->json('refresh_token_expires_in') !== null
                    ? now()->addSeconds((int) $token->json('refresh_token_expires_in'))
                    : null,
                'status' => SocialAccountStatus::Active,
                'last_error' => null,
            ],
        );

        // The project it was connected from can post through it straight
        // away, as with Bluesky: connecting and then granting would be two
        // steps for one.
        $account->projects()->syncWithoutDetaching([$project->id]);

        return to_route($fromOnboarding ? 'onboarding' : 'settings.linkedin.index', ['project' => $project])->with('status', 'LinkedIn account connected.');
    }
}
