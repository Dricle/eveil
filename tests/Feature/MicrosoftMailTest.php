<?php

use App\Enums\PlatformAppKind;
use App\Models\EmailAccount;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\PlatformApp;
use App\Models\Project;
use App\Models\User;
use App\Services\Outreach\ImapClient;
use App\Services\Outreach\ImapFailure;
use App\Services\Outreach\MailboxTester;
use App\Services\Outreach\MicrosoftMail;
use App\Services\Outreach\Sender;
use App\Services\Outreach\SendFailure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const MAIL_GRAPH = 'https://graph.microsoft.com/v1.0/me';

/**
 * @return array{0: User, 1: Project}
 */
function outlookOwner(): array
{
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user, ['role' => 'owner']);

    return [$user, Project::factory()->for($organization)->create()];
}

function microsoftApp(): PlatformApp
{
    return PlatformApp::query()->create([
        'organization_id' => null,
        'platform' => PlatformAppKind::MicrosoftMail,
        'client_id' => 'ms-client',
        'client_secret' => 'ms-secret',
    ]);
}

function microsoftGrants(string $scope = 'Mail.ReadWrite Mail.Send User.Read', int $inbox = 200): void
{
    Http::fake([
        'https://login.microsoftonline.com/common/oauth2/v2.0/token' => Http::response([
            'access_token' => 'at-1',
            'refresh_token' => 'rt-1',
            'expires_in' => 3599,
            'scope' => $scope,
        ]),
        MAIL_GRAPH.'/mailFolders/inbox' => Http::response([], $inbox),
        MAIL_GRAPH => Http::response(['mail' => null, 'userPrincipalName' => 'Founder@Outlook.com', 'displayName' => 'The Founder']),
    ]);
}

function startMicrosoftConnect(User $user, Project $project): string
{
    test()->actingAs($user)
        ->get(route('settings.mailboxes.microsoft.connect', ['project' => $project]))
        ->assertRedirectContains('login.microsoftonline.com/common');

    return session('microsoft_mail_oauth')['state'];
}

function outlookMailbox(array $attributes = []): EmailAccount
{
    return EmailAccount::factory()->create([
        'from_email' => 'founder@outlook.com',
        'oauth_provider' => 'microsoft',
        'oauth_refresh_token' => 'rt',
        'oauth_access_token' => 'tok',
        'oauth_expires_at' => now()->addHour(),
        ...$attributes,
    ]);
}

it('saves the instance Microsoft app, and never sends the secret back', function () {
    $this->actingAs(superAdmin())
        ->put(route('app-settings.microsoft.update'), ['client_id' => 'ms-client', 'client_secret' => 'ms-secret'])
        ->assertRedirect(route('app-settings.microsoft.edit'));

    expect(app(MicrosoftMail::class)->app())
        ->client_id->toBe('ms-client')
        ->client_secret->toBe('ms-secret');

    $this->get(route('app-settings.microsoft.edit'))
        ->assertInertia(fn ($page) => $page
            ->where('clientId', 'ms-client')
            ->where('redirectUri', route('oauth.microsoft.callback'))
            ->missing('clientSecret'));
});

it('offers Microsoft on the mailbox screen only once the instance has an app', function () {
    [$user, $project] = outlookOwner();
    $screen = route('settings.mailboxes.index', ['project' => $project]);

    $this->actingAs($user)->get(route('settings.mailboxes.microsoft.connect', ['project' => $project]))->assertRedirect($screen);
    $this->get($screen)->assertInertia(fn ($page) => $page->where('microsoftApprovalUrl', null));

    microsoftApp();

    $this->get($screen)->assertInertia(fn ($page) => $page
        ->where('microsoftApprovalUrl', fn (string $url) => str_contains($url, '/organizations/v2.0/adminconsent?client_id=ms-client')));
});

it('connects an Outlook mailbox with Microsoft and grants it to the project it was connected from', function () {
    microsoftApp();
    microsoftGrants();
    [$user, $project] = outlookOwner();

    $state = startMicrosoftConnect($user, $project);

    $this->get(route('oauth.microsoft.callback', ['code' => 'a-code', 'state' => $state]))
        ->assertRedirect(route('settings.mailboxes.index', ['project' => $project]));

    $mailbox = EmailAccount::query()->sole();

    expect($mailbox)
        ->organization_id->toBe($project->organization_id)
        ->from_email->toBe('founder@outlook.com')
        ->from_name->toBe('The Founder')
        ->smtp_password->toBeNull()
        ->oauth_provider->toBe('microsoft')
        ->oauth_refresh_token->toBe('rt-1')
        ->and($mailbox->projects()->pluck('projects.id')->all())->toBe([$project->id]);
});

it('forgets where reading stopped when a mailbox moves between IMAP and Microsoft, and keeps it otherwise', function (?string $before, ?int $after) {
    microsoftApp();
    microsoftGrants();
    [$user, $project] = outlookOwner();
    $existing = EmailAccount::factory()->create([
        'organization_id' => $project->organization_id,
        'from_email' => 'founder@outlook.com',
        'oauth_provider' => $before,
        'last_inbound_uid' => 4321,
    ]);

    $state = startMicrosoftConnect($user, $project);
    $this->get(route('oauth.microsoft.callback', ['code' => 'a-code', 'state' => $state]));

    expect(EmailAccount::query()->count())->toBe(1)
        ->and($existing->refresh()->last_inbound_uid)->toBe($after);
})->with([
    'password mailbox, an IMAP UID' => [null, null],
    'already Microsoft' => ['microsoft', 4321],
]);

it('creates nothing when the callback cannot be trusted or the mail cannot be used', function (array $grant, array $query) {
    microsoftApp();
    microsoftGrants(...$grant);
    [$user, $project] = outlookOwner();

    $state = startMicrosoftConnect($user, $project);

    $this->get(route('oauth.microsoft.callback', ['state' => $state, ...$query]))
        ->assertRedirect(route('settings.mailboxes.index', ['project' => $project]))
        ->assertSessionHas('status');

    expect(EmailAccount::query()->count())->toBe(0);
})->with([
    'tampered state' => [[], ['code' => 'a-code', 'state' => 'tampered']],
    'stopped at the admin approval' => [[], ['error' => 'access_denied']],
    'mail permission missing' => [['User.Read'], ['code' => 'a-code']],
    'account without a mailbox' => [['Mail.ReadWrite Mail.Send', 404], ['code' => 'a-code']],
]);

it('connects nothing for a guest, and tells an admin without an account that Eveil is approved', function () {
    microsoftApp();

    $this->get(route('oauth.microsoft.callback', ['code' => 'a-code', 'state' => 'x']))->assertRedirect(route('app.home'));

    $this->get(route('oauth.microsoft.callback', ['admin_consent' => 'True', 'tenant' => 't']))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', fn (string $status) => str_contains($status, 'is approved'));

    expect(EmailAccount::query()->count())->toBe(0);
});

it('renews a token about to run out and keeps the new refresh token', function () {
    microsoftApp();
    Http::fake(['https://login.microsoftonline.com/*' => Http::response(['access_token' => 'renewed', 'refresh_token' => 'rotated', 'expires_in' => 3599])]);
    $mailbox = outlookMailbox(['oauth_expires_at' => now()->addMinute()]);

    expect(app(MicrosoftMail::class)->accessToken($mailbox))->toBe('renewed')
        ->and($mailbox->fresh()->oauth_refresh_token)->toBe('rotated');
});

it('stops a mailbox whose access was revoked, and retries when the instance secret expired', function (string $error, string $kind) {
    microsoftApp();
    Http::fake(['https://login.microsoftonline.com/*' => Http::response(['error' => $error], 400)]);

    try {
        app(Sender::class)->send(outlookMailbox(['oauth_expires_at' => now()->subMinute()]), Lead::factory()->create(), 'Hello', 'Body');
    } catch (SendFailure $failure) {
        expect($failure->kind)->toBe($kind);

        return;
    }

    $this->fail('No failure was raised.');
})->with([
    'revoked' => ['invalid_grant', 'auth'],
    'expired instance secret' => ['invalid_client', 'transient'],
]);

it('sends over Graph and returns the Message-ID Microsoft gave the mail', function () {
    config(['eveil.outreach.redirect_to' => null]);
    Http::fake([
        MAIL_GRAPH.'/messages/draft%3D1/send' => Http::response(null, 202),
        MAIL_GRAPH.'/messages' => Http::response(['id' => 'draft=1', 'internetMessageId' => '<theirs@outlook.com>'], 201),
    ]);

    $id = app(Sender::class)->send(outlookMailbox(), Lead::factory()->create(['email' => 'anna@example.test']), 'Hello', 'Body text', 'first@outlook.com');

    expect($id)->toBe('theirs@outlook.com');

    Http::assertSent(function (Request $request) {
        $mime = (string) base64_decode($request->body());

        return $request->url() === MAIL_GRAPH.'/messages'
            && $request->hasHeader('Content-Type', 'text/plain')
            && $request->hasHeader('Authorization', 'Bearer tok')
            && str_contains($mime, 'To: anna@example.test')
            && str_contains($mime, 'In-Reply-To: <first@outlook.com>')
            && str_contains($mime, 'Body text');
    });
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/send'));
});

it('sorts a Graph refusal by what has to be done about it, and leaves no draft behind', function (int $status, string $code, string $kind) {
    Http::fake([
        MAIL_GRAPH.'/messages/draft/send' => Http::response(['error' => ['code' => $code, 'message' => 'Reference 550']], $status),
        MAIL_GRAPH.'/messages/draft' => Http::response(null, 204),
        MAIL_GRAPH.'/messages' => Http::response(['id' => 'draft', 'internetMessageId' => '<a@b>'], 201),
    ]);

    $raised = null;

    try {
        app(Sender::class)->send(outlookMailbox(), Lead::factory()->create(), 'Hello', 'Body');
    } catch (SendFailure $failure) {
        $raised = $failure->kind;
    }

    expect($raised)->toBe($kind);
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
})->with([
    'access withdrawn' => [403, 'ErrorAccessDenied', 'auth'],
    'not its From address' => [403, 'ErrorSendAsDenied', 'auth'],
    'bad recipient' => [400, 'ErrorInvalidRecipients', 'recipient'],
    'throttled' => [429, 'ApplicationThrottled', 'transient'],
]);

it('never reads the duration of a timeout as a dead address', function () {
    Http::fake([MAIL_GRAPH.'/*' => Http::failedConnection('cURL error 28: Operation timed out after 20550 milliseconds')]);

    $raised = null;

    try {
        app(Sender::class)->send(outlookMailbox(), Lead::factory()->create(), 'Hello', 'Body');
    } catch (SendFailure $failure) {
        $raised = $failure->kind;
    }

    expect($raised)->toBe('transient');
});

it('reads what came in since the last second read', function () {
    $this->travelTo('2026-12-17 12:00:00');
    Http::fake([
        MAIL_GRAPH.'/messages/m1/$value' => Http::response("Message-ID: <reply@example.test>\r\nIn-Reply-To: <ours@outlook.com>\r\nFrom: Anna <anna@example.test>\r\nSubject: Re: Hello\r\n\r\nTell me more"),
        MAIL_GRAPH.'/messages/gone/$value' => Http::response(null, 404),
        MAIL_GRAPH.'/mailFolders/inbox/messages*' => Http::response(['value' => [
            ['id' => 'm1', 'receivedDateTime' => '2026-12-17T11:00:00Z'],
            ['id' => 'gone', 'receivedDateTime' => '2026-12-17T11:30:00Z'],
        ]]),
    ]);

    $mails = app(ImapClient::class)->fetchSince(outlookMailbox(), strtotime('2026-12-17 10:00:00 UTC'));

    expect($mails)->toHaveCount(1)
        ->and($mails[0])
        ->uid->toBe(strtotime('2026-12-17 11:00:00 UTC'))
        ->messageId->toBe('reply@example.test')
        ->referenceIds->toBe(['ours@outlook.com'])
        ->body->toBe('Tell me more');

    Http::assertSent(fn (Request $request) => ($request->data()['$filter'] ?? null) === 'receivedDateTime ge 2026-12-17T10:00:01Z and receivedDateTime lt 2026-12-17T11:59:00Z');
});

it('leaves a second cut by a full page to the next read, so no reply is skipped', function () {
    $messages = collect(range(1, 50))->map(fn (int $n) => [
        'id' => "m{$n}",
        'receivedDateTime' => $n < 49 ? '2026-12-17T11:00:00Z' : '2026-12-17T11:00:01Z',
    ]);
    Http::fake([
        MAIL_GRAPH.'/mailFolders/inbox/messages*' => Http::response(['value' => $messages->all()]),
        MAIL_GRAPH.'/messages/*' => Http::response("Message-ID: <a@example.test>\r\n\r\nHi"),
    ]);

    $mails = app(ImapClient::class)->fetchSince(outlookMailbox(), 1);

    expect($mails)->toHaveCount(48)
        ->and(end($mails)->uid)->toBe(strtotime('2026-12-17 11:00:00 UTC'));
});

it('reads a whole second when it holds more mail than one page', function () {
    $mail = fn (int $n): array => ['id' => "m{$n}", 'receivedDateTime' => '2026-12-17T11:00:00Z'];
    Http::fake([
        MAIL_GRAPH.'/mailFolders/inbox/messages*' => fn (Request $request) => Http::response([
            'value' => array_map($mail, range(1, min(60, (int) $request->data()['$top']))),
        ]),
        MAIL_GRAPH.'/messages/*' => Http::response("Message-ID: <a@example.test>\r\n\r\nHi"),
    ]);

    expect(app(ImapClient::class)->fetchSince(outlookMailbox(), 1))->toHaveCount(60);
});

it('moves past a second only with its last mail, so a worker stopping in between loses nothing', function () {
    $second = strtotime('2026-12-17 11:00:00 UTC');
    Http::fake([
        MAIL_GRAPH.'/mailFolders/inbox/messages*' => Http::response(['value' => [
            ['id' => 'm1', 'receivedDateTime' => '2026-12-17T11:00:00Z'],
            ['id' => 'm2', 'receivedDateTime' => '2026-12-17T11:00:00Z'],
            ['id' => 'm3', 'receivedDateTime' => '2026-12-17T11:00:05Z'],
        ]]),
        MAIL_GRAPH.'/messages/*' => Http::response("Message-ID: <a@example.test>\r\n\r\nHi"),
    ]);

    $mails = app(ImapClient::class)->fetchSince(outlookMailbox(), 1);

    expect(array_column($mails, 'uid'))->toBe([$second - 1, $second, $second + 5]);
});

it('finds one named mail again', function () {
    Http::fake([
        MAIL_GRAPH.'/messages/m1/$value' => Http::response("Message-ID: <a@example.test>\r\n\r\nHi"),
        MAIL_GRAPH.'/messages?*' => Http::response(['value' => [['id' => 'm1']]]),
    ]);

    expect(app(ImapClient::class)->fetchByMessageId(outlookMailbox(), 'a@example.test')?->body)->toBe('Hi');

    Http::assertSent(fn (Request $request) => ($request->data()['$filter'] ?? null) === "internetMessageId eq '<a@example.test>'");
});

it('reports a mailbox Microsoft refuses to open, when reading and when testing it', function () {
    Http::fake([MAIL_GRAPH.'/*' => Http::response(['error' => ['code' => 'ErrorAccessDenied']], 403)]);

    expect(fn () => app(ImapClient::class)->fetchSince(outlookMailbox(), 1))->toThrow(ImapFailure::class, 'Connect it with Microsoft again')
        ->and(app(MailboxTester::class)->test(outlookMailbox()))->toContain('Connect it with Microsoft again');
});

it('passes the connection test when Graph both sends and reads', function () {
    Http::fake([
        MAIL_GRAPH.'/messages/draft/send' => Http::response(null, 202),
        MAIL_GRAPH.'/messages' => Http::response(['id' => 'draft', 'internetMessageId' => '<a@b>'], 201),
        MAIL_GRAPH.'/mailFolders/inbox/messages*' => Http::response(['value' => []]),
    ]);

    expect(app(MailboxTester::class)->test(outlookMailbox()))->toBeNull();
});
