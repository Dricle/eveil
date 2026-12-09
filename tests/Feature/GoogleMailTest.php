<?php

use App\Enums\EmailAccountStatus;
use App\Enums\PlatformAppKind;
use App\Models\EmailAccount;
use App\Models\Organization;
use App\Models\PlatformApp;
use App\Models\Project;
use App\Models\User;
use App\Services\Outreach\GoogleMail;
use App\Services\Outreach\ImapClient;
use App\Services\Outreach\ImapFailure;
use App\Services\Outreach\MailboxLogin;
use App\Services\Outreach\SendFailure;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;

/**
 * @return array{0: User, 1: Project}
 */
function gmailOwner(): array
{
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user, ['role' => 'owner']);

    return [$user, Project::factory()->for($organization)->create()];
}

function googleApp(): PlatformApp
{
    return PlatformApp::query()->create([
        'organization_id' => null,
        'platform' => PlatformAppKind::GoogleMail,
        'client_id' => 'google-client',
        'client_secret' => 'google-secret',
    ]);
}

function googleGrants(string $scope = 'openid email profile https://mail.google.com/'): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'at-1',
            'refresh_token' => 'rt-1',
            'expires_in' => 3599,
            'scope' => $scope,
        ]),
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
            'email' => 'Founder@Gmail.com',
            'name' => 'The Founder',
        ]),
    ]);
}

/**
 * Starts the connection from inside the project, as the button does, and
 * returns the state Google would hand back.
 */
function startGoogleConnect(User $user, Project $project, array $query = []): string
{
    test()->actingAs($user)
        ->get(route('settings.mailboxes.google.connect', ['project' => $project, ...$query]))
        ->assertRedirectContains('accounts.google.com');

    return session('google_mail_oauth')['state'];
}

it('saves the instance Google app for whoever runs the install, and never sends the secret back', function () {
    $this->actingAs(superAdmin())
        ->put(route('app-settings.google.update'), ['client_id' => 'google-client', 'client_secret' => 'google-secret'])
        ->assertRedirect(route('app-settings.google.edit'));

    expect(app(GoogleMail::class)->app())
        ->client_id->toBe('google-client')
        ->client_secret->toBe('google-secret');

    $this->get(route('app-settings.google.edit'))
        ->assertInertia(fn ($page) => $page
            ->where('clientId', 'google-client')
            ->where('redirectUri', route('oauth.google.callback'))
            ->missing('clientSecret'));
});

it('sends nobody to Google when the instance has no Google app', function () {
    [$user, $project] = gmailOwner();

    $this->actingAs($user)
        ->get(route('settings.mailboxes.google.connect', ['project' => $project]))
        ->assertRedirect(route('settings.mailboxes.index', ['project' => $project]));
});

it('connects a Gmail mailbox with Google and grants it to the project it was connected from', function () {
    googleApp();
    googleGrants();
    [$user, $project] = gmailOwner();

    $state = startGoogleConnect($user, $project);

    $this->get(route('oauth.google.callback', ['code' => 'a-code', 'state' => $state]))
        ->assertRedirect(route('settings.mailboxes.index', ['project' => $project]));

    $mailbox = EmailAccount::query()->sole();

    expect($mailbox)
        ->organization_id->toBe($project->organization_id)
        ->from_email->toBe('founder@gmail.com')
        ->from_name->toBe('The Founder')
        ->smtp_host->toBe('smtp.gmail.com')
        ->imap_host->toBe('imap.gmail.com')
        ->smtp_password->toBeNull()
        ->oauth_provider->toBe('google')
        ->oauth_refresh_token->toBe('rt-1')
        ->oauth_access_token->toBe('at-1')
        ->and($mailbox->ramp_up_started_at)->not->toBeNull()
        ->and($mailbox->projects()->pluck('projects.id')->all())->toBe([$project->id]);
});

it('brings somebody who connected from the onboarding back to it', function () {
    googleApp();
    googleGrants();
    [$user, $project] = gmailOwner();

    $state = startGoogleConnect($user, $project, ['onboarding' => 1]);

    $this->get(route('oauth.google.callback', ['code' => 'a-code', 'state' => $state]))
        ->assertRedirect(route('onboarding', ['project' => $project]));
});

it('switches an address the organization already has over to Google instead of adding a second mailbox', function (EmailAccountStatus $before, EmailAccountStatus $after) {
    googleApp();
    googleGrants();
    [$user, $project] = gmailOwner();
    $existing = EmailAccount::factory()->create([
        'organization_id' => $project->organization_id,
        'from_email' => 'founder@gmail.com',
        'from_name' => 'Kept As Typed',
        'status' => $before,
    ]);

    $state = startGoogleConnect($user, $project);
    $this->get(route('oauth.google.callback', ['code' => 'a-code', 'state' => $state]));

    $existing->refresh();

    // A refused login is what reconnecting fixes; the bounce breaker's pause
    // is about the addresses, and a new token says nothing about those.
    expect(EmailAccount::query()->count())->toBe(1)
        ->and($existing->oauth_provider)->toBe('google')
        ->and($existing->smtp_password)->toBeNull()
        ->and($existing->from_name)->toBe('Kept As Typed')
        ->and($existing->status)->toBe($after);
})->with([
    'stopped by a refused login' => [EmailAccountStatus::Error, EmailAccountStatus::Active],
    'paused by bounces' => [EmailAccountStatus::Paused, EmailAccountStatus::Paused],
]);

it('creates nothing on a callback it cannot verify, or one without mail access', function (string $scope, bool $tamper) {
    googleApp();
    googleGrants($scope);
    [$user, $project] = gmailOwner();

    $state = startGoogleConnect($user, $project);

    $this->get(route('oauth.google.callback', ['code' => 'a-code', 'state' => $tamper ? 'tampered' : $state]))
        ->assertRedirect(route('settings.mailboxes.index', ['project' => $project]));

    expect(EmailAccount::query()->count())->toBe(0);
})->with([
    'tampered state' => ['openid email profile https://mail.google.com/', true],
    'mail box left unticked' => ['openid email profile', false],
]);

it('reuses a fresh token, and renews one about to run out', function () {
    googleApp();
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'renewed', 'expires_in' => 3599])]);

    $fresh = EmailAccount::factory()->create(['oauth_provider' => 'google', 'oauth_refresh_token' => 'rt', 'oauth_access_token' => 'still-good', 'oauth_expires_at' => now()->addHour()]);
    $stale = EmailAccount::factory()->create(['oauth_provider' => 'google', 'oauth_refresh_token' => 'rt', 'oauth_access_token' => 'old', 'oauth_expires_at' => now()->addMinute()]);

    expect(app(GoogleMail::class)->accessToken($fresh))->toBe('still-good')
        ->and(app(GoogleMail::class)->accessToken($stale))->toBe('renewed')
        ->and($stale->fresh()->oauth_access_token)->toBe('renewed');

    Http::assertSentCount(1);
});

it('sorts a revoked Google access as a broken mailbox, and a Google outage as worth retrying', function (int $status, array $body, string $kind) {
    googleApp();
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response($body, $status)]);

    $mailbox = EmailAccount::factory()->create(['oauth_provider' => 'google', 'oauth_refresh_token' => 'rt', 'oauth_expires_at' => now()->subMinute()]);

    try {
        app(GoogleMail::class)->accessToken($mailbox);
    } catch (RuntimeException $e) {
        expect(SendFailure::fromTransportError($e->getMessage())->kind)->toBe($kind);

        return;
    }

    $this->fail('No failure was raised.');
})->with([
    'revoked' => [400, ['error' => 'invalid_grant'], 'auth'],
    'outage' => [503, [], 'transient'],
]);

it('logs a Google mailbox in with its token over XOAUTH2, and any other with its password', function () {
    $google = EmailAccount::factory()->make(['oauth_provider' => 'google', 'imap_username' => 'founder@gmail.com', 'oauth_access_token' => 'tok', 'oauth_expires_at' => now()->addHour()]);
    $plain = EmailAccount::factory()->make(['imap_username' => 'me@example.com', 'imap_password' => 'pw']);

    $login = app(MailboxLogin::class);
    $transport = $login->smtpTransport($google);

    expect($transport->getPassword())->toBe('tok')
        ->and((fn () => $this->authenticators)->call($transport))->each->toBeInstanceOf(XOAuth2Authenticator::class)
        ->and($login->imapCommand($google))->toBe('AUTHENTICATE XOAUTH2 '.base64_encode("user=founder@gmail.com\1auth=Bearer tok\1\1"))
        ->and($login->imapCommand($plain))->toBe('LOGIN "me@example.com" "pw"');
});

it('answers a refused XOAUTH2 challenge instead of waiting on it', function () {
    [$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

    // Gmail's shape: a challenge carrying the error, then the tagged refusal
    // only once the client has answered it.
    fwrite($server, "+ eyJzdGF0dXMiOiI0MDAifQ==\r\na1 NO [AUTHENTICATIONFAILED] Invalid credentials (Failure)\r\n");

    $imap = new class($client) extends ImapClient
    {
        public function __construct(private $socket) {}

        protected function connect(EmailAccount $account)
        {
            return $this->socket;
        }
    };

    $mailbox = EmailAccount::factory()->make(['oauth_provider' => 'google', 'oauth_access_token' => 'tok', 'oauth_expires_at' => now()->addHour()]);

    expect(fn () => $imap->fetchSince($mailbox, 0))->toThrow(ImapFailure::class, 'AUTHENTICATIONFAILED');
});
