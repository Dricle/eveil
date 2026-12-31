<?php

use App\Enums\OrganizationRole;
use App\Enums\PlatformAppKind;
use App\Models\Organization;
use App\Models\PlatformApp;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    PlatformApp::factory()->create(['platform' => PlatformAppKind::GoogleMail]);
});

/**
 * The whole round trip: the button, then Google's callback.
 *
 * @param  array<string, mixed>  $identity
 * @param  array<string, string>  $query
 */
function signInWithGoogle(array $identity = [], array $query = []): TestResponse
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'at-1']),
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
            'sub' => 'google-1',
            'email' => 'Ada@Example.test',
            'email_verified' => true,
            'hd' => 'example.test',
            'name' => 'Ada',
            ...$identity,
        ]),
    ]);

    test()->get(route('oauth.google.login', $query))->assertRedirectContains('accounts.google.com');

    return test()->get(route('oauth.google.callback', ['code' => 'c', 'state' => session('google_sign_in')['state']]));
}

it('offers Google only where the instance has a Google app', function () {
    User::factory()->create();

    foreach (['login', 'register'] as $screen) {
        $this->get(route($screen))->assertInertia(fn ($page) => $page->where('canSignInWithGoogle', true));
    }

    PlatformApp::query()->delete();

    foreach (['login', 'register'] as $screen) {
        $this->get(route($screen))->assertInertia(fn ($page) => $page->where('canSignInWithGoogle', false));
    }

    $this->get(route('oauth.google.login'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
});

it('creates a verified account with its organization, and carries the pasted URL', function () {
    signInWithGoogle(query: ['url' => 'acme.test'])->assertRedirect(route('app.home'));

    $user = User::query()->sole();

    expect($user->email)->toBe('ada@example.test')
        ->and($user->google_id)->toBe('google-1')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Organization::query()->sole()->roleOf($user))->toBe(OrganizationRole::Owner)
        ->and(session('pending_project_url'))->toBe('https://acme.test/');

    $this->assertAuthenticatedAs($user);
    Notification::assertNothingSent();
});

it('links an existing verified account, then recognises it after its address changed', function () {
    $user = User::factory()->create(['email' => 'Ada@example.test']);

    signInWithGoogle()->assertRedirect(route('app.home'));
    $this->assertAuthenticatedAs($user);

    $user->update(['email' => 'new@example.test']);
    auth()->logout();

    signInWithGoogle();
    $this->assertAuthenticatedAs($user);
    expect(User::query()->count())->toBe(1);
});

it('refuses an account somebody else may control', function (array $account, array $identity) {
    if ($account !== []) {
        User::factory()->create($account);
    }

    signInWithGoogle($identity)->assertRedirect(route('login'))->assertSessionHasErrors('google');

    $this->assertGuest();
    expect(User::query()->where('google_id', 'google-1')->exists())->toBeFalse();
})->with([
    'unconfirmed account' => [['email' => 'ada@example.test', 'email_verified_at' => null], []],
    'linked to another Google account' => [['email' => 'ada@example.test', 'google_id' => 'google-2'], []],
    'address Google has not verified' => [[], ['email_verified' => false]],
    // `email_verified` can outlive a change of owner there.
    'address hosted elsewhere, existing account' => [['email' => 'ada@example.test'], ['hd' => null]],
    'address hosted elsewhere, no account' => [[], ['hd' => null]],
]);

it('trusts a Gmail address, which carries no hosted domain', function () {
    signInWithGoogle(['email' => 'ada@gmail.com', 'hd' => null])->assertRedirect(route('app.home'));

    $this->assertAuthenticatedAs(User::query()->where('email', 'ada@gmail.com')->sole());
});

it('leaves nothing behind when the sign-up fails halfway', function () {
    User::updating(fn () => throw new RuntimeException('database down'));

    signInWithGoogle()->assertRedirect(route('login'));

    expect(User::query()->count())->toBe(0)
        ->and(Organization::query()->count())->toBe(0);
});

it('creates no account when sign-ups are closed', function () {
    config()->set('fortify.features', []);

    signInWithGoogle()->assertRedirect(route('login'))->assertSessionHasErrors('google');

    expect(User::query()->count())->toBe(0);
});

it('still asks for the second factor', function () {
    User::factory()->create([
        'email' => 'ada@example.test',
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => now(),
    ]);

    signInWithGoogle()->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
});

it('signs nobody in on a callback it cannot verify', function () {
    Http::fake();

    $this->get(route('oauth.google.login'));
    $this->get(route('oauth.google.callback', ['code' => 'c', 'state' => 'forged']))
        ->assertRedirect(route('login'))->assertSessionHasErrors('google');

    $this->assertGuest();
    Http::assertNothingSent();
});
