<?php

use App\Models\Organization;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\CurrentProject;
use App\Support\LinkedinCredentials;
use Illuminate\Support\Facades\Http;

function statsOauthSetup(): array
{
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user, ['role' => 'owner']);
    $project = Project::factory()->for($organization)->create();
    app(CurrentProject::class)->set($project);

    $account = SocialAccount::factory()->linkedin()->create(['organization_id' => $organization->id]);

    return [$user, $account, $project];
}

it('redirects to LinkedIn with the stats app client id and scope', function () {
    [$user, $account] = statsOauthSetup();
    app(LinkedinCredentials::class)->saveStats('stats-client-id', 'stats-secret');

    $response = $this->actingAs($user)->get(route('settings.linkedin.stats.connect', $account));

    $response->assertRedirect();
    expect($response->headers->get('Location'))
        ->toContain('linkedin.com/oauth/v2/authorization')
        ->toContain('client_id=stats-client-id')
        ->toContain('scope=r_member_postAnalytics');
});

it('refuses to start the stats connection for another organization\'s account', function () {
    [$user] = statsOauthSetup();
    $theirs = SocialAccount::factory()->linkedin()->create();

    $this->actingAs($user)->get(route('settings.linkedin.stats.connect', $theirs))->assertNotFound();
});

it('attaches the stats tokens to the account on a verified callback', function () {
    [$user, $account, $project] = statsOauthSetup();
    app(LinkedinCredentials::class)->saveStats('stats-client-id', 'stats-secret');
    Http::fake(['linkedin.com/oauth/v2/accessToken' => Http::response([
        'access_token' => 'stats-access-token',
        'refresh_token' => 'stats-refresh-token',
        'expires_in' => 3600,
        'refresh_token_expires_in' => 31536000,
    ])]);

    $this->actingAs($user)->get(route('settings.linkedin.stats.connect', $account));
    $state = session('linkedin_stats_oauth_state');

    $this->actingAs($user)
        ->get(route('oauth.linkedin.stats.callback', ['code' => 'abc', 'state' => $state]))
        ->assertRedirect(route('settings.linkedin.index', $project));

    expect($account->fresh()->stats_secret)->toBe('stats-access-token')
        ->and($account->fresh()->hasStatsAccess())->toBeTrue();
});

it('refuses a callback whose state does not match', function () {
    [$user, $account, $project] = statsOauthSetup();
    app(LinkedinCredentials::class)->saveStats('stats-client-id', 'stats-secret');

    $this->actingAs($user)->get(route('settings.linkedin.stats.connect', $account));

    $this->actingAs($user)
        ->get(route('oauth.linkedin.stats.callback', ['code' => 'abc', 'state' => 'wrong']))
        ->assertRedirect(route('settings.linkedin.index', $project));

    expect($account->fresh()->hasStatsAccess())->toBeFalse();
});

it('shows LinkedIn\'s own reason when the stats connection is refused', function () {
    [$user, $account, $project] = statsOauthSetup();
    app(LinkedinCredentials::class)->saveStats('stats-client-id', 'stats-secret');
    Http::fake(['linkedin.com/oauth/v2/accessToken' => Http::response(['error' => 'invalid_request'], 400)]);

    $this->actingAs($user)->get(route('settings.linkedin.stats.connect', $account));
    $state = session('linkedin_stats_oauth_state');

    $this->actingAs($user)
        ->get(route('oauth.linkedin.stats.callback', [
            'state' => $state,
            'error' => 'unauthorized_scope_error',
            'error_description' => 'Scope "r_member_postAnalytics" is not authorized for your application',
        ]))
        ->assertRedirect(route('settings.linkedin.index', $project))
        ->assertSessionHas('status', 'LinkedIn did not grant performance-polling access: Scope "r_member_postAnalytics" is not authorized for your application');

    expect($account->fresh()->hasStatsAccess())->toBeFalse();
});

it('adds the Company Pages the member may post as, on the same connection', function () {
    [$user, $account] = statsOauthSetup();
    app(LinkedinCredentials::class)->saveStats('stats-client-id', 'stats-secret');
    Http::fake([
        'linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'cm-token', 'expires_in' => 3600]),
        'api.linkedin.com/rest/organizationAcls*' => Http::response(['elements' => [
            ['role' => 'ADMINISTRATOR', 'organization' => 'urn:li:organization:1', 'state' => 'APPROVED'],
            ['role' => 'CONTENT_ADMINISTRATOR', 'organization' => 'urn:li:organization:2', 'state' => 'APPROVED'],
            ['role' => 'ANALYST', 'organization' => 'urn:li:organization:3', 'state' => 'APPROVED'],
        ]]),
        'api.linkedin.com/rest/organizations/1' => Http::response(['localizedName' => 'Acme', 'vanityName' => 'acme']),
        'api.linkedin.com/rest/organizations/2' => Http::response(['localizedName' => 'Globex', 'vanityName' => 'globex']),
    ]);

    $this->actingAs($user)->get(route('settings.linkedin.stats.connect', $account));

    $this->actingAs($user)
        ->get(route('oauth.linkedin.stats.callback', ['code' => 'abc', 'state' => session('linkedin_stats_oauth_state')]))
        ->assertSessionHas('status', 'Performance polling connected, and 2 Company Pages added.');

    $pages = SocialAccount::query()->where('external_id', 'like', 'urn:li:organization:%')->orderBy('external_id')->get();

    expect($pages)->toHaveCount(2)
        ->and($pages[0])
        ->organization_id->toBe($account->organization_id)
        ->display_name->toBe('Acme')
        ->handle->toBe('acme')
        ->secret->toBe('cm-token')
        ->and($pages[0]->isLinkedinPage())->toBeTrue()
        ->and($pages[0]->hasStatsAccess())->toBeTrue()
        ->and($pages[1]->display_name)->toBe('Globex');
});
