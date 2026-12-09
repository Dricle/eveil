<?php

use App\Ai\Agents\EmailVoiceWriter;
use App\Ai\Agents\WebsiteAnalyst;
use App\Ai\Contracts\SpendGuardInterface;
use App\Ai\OutOfCredit;
use App\Ai\UnmeteredSpend;
use App\Cloud\Ai\CreditSpendGuard;
use App\Cloud\Listeners\GrantCreditsOnCheckout;
use App\Cloud\Models\CreditPrice;
use App\Cloud\Models\CreditTransaction;
use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Notifications\CreditsDepleted;
use App\Notifications\CreditsLow;
use Illuminate\Support\Facades\Notification;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredTextResponse;
use Laravel\Cashier\Events\WebhookReceived;

// `credits_balance` is deliberately not mass-fillable (never user input), so
// tests reach for it the same way `GrantTrialCredits` does.
function organizationWithBalance(int $balance): Organization
{
    $organization = Organization::factory()->create();
    $organization->forceFill(['credits_balance' => $balance])->save();

    return $organization;
}

beforeEach(function () {
    app()->bind(SpendGuardInterface::class, CreditSpendGuard::class);
    CreditPrice::factory()->create(['agent' => 'website-analyst', 'credits' => 200, 'effective_from' => now()->subDay()]);
});

// The binding is a GLOBAL container override that outlives this file unless
// put back: every other test in the suite calls an agent through
// `SpendGuardInterface`, and finding `CreditSpendGuard` still bound there
// fails them all with "no credits left" for a project with no wallet.
afterEach(function () {
    app()->bind(SpendGuardInterface::class, UnmeteredSpend::class);
});

it('charges the balance only after a successful call, never on a thrown one', function () {
    $organization = organizationWithBalance(1000);
    $project = Project::factory()->for($organization)->create();

    WebsiteAnalyst::fake([
        new StructuredTextResponse(
            ['what_it_does' => 'Widgets.'],
            '{}',
            new TextUsage(inputTokens: 10, outputTokens: 5),
            new Meta('anthropic', 'claude-opus-5'),
        ),
    ]);

    (new WebsiteAnalyst($project, collect()))->prompt('Analyse this.');

    expect($organization->fresh()->credits_balance)->toBe(800)
        ->and(CreditTransaction::sole())
        ->type->toBe('debit')
        ->credits->toBe(-200)
        ->agent->toBe('website-analyst')
        ->agent_run_id->toBe(AgentRun::sole()->id);
});

it('never charges when the provider throws', function () {
    $organization = organizationWithBalance(1000);
    $project = Project::factory()->for($organization)->create();

    WebsiteAnalyst::fake(fn () => throw new RuntimeException('provider exploded'));

    expect(fn () => (new WebsiteAnalyst($project, collect()))->prompt('Analyse this.'))->toThrow(RuntimeException::class);

    expect($organization->fresh()->credits_balance)->toBe(1000)
        ->and(CreditTransaction::count())->toBe(0);
});

it('records but never charges or refuses a call made without charge', function () {
    $organization = organizationWithBalance(0);
    $project = Project::factory()->for($organization)->create();

    WebsiteAnalyst::fake([['what_it_does' => 'Widgets.']]);

    (new WebsiteAnalyst($project, collect()))->withoutCharge()->prompt('Analyse this.');

    expect($organization->fresh()->credits_balance)->toBe(0)
        ->and(AgentRun::sole()->status)->toBe(AgentRunStatus::Succeeded);
    $this->assertDatabaseEmpty('credit_transactions');
});

it('does not charge for an incomplete email voice preview and returns 502', function () {
    [$user, $project] = sender();
    $project->update(['knowledge_base' => ['what_it_does' => 'Tracks workshop appointments.']]);
    $project->organization->forceFill(['credits_balance' => 100])->save();
    EmailVoiceWriter::fake([['subject' => 'Your workshop', 'body' => '  ']]);

    $this->actingAs($user)
        ->postJson(route('settings.ai-instructions.emails.draft'), ['mode' => 'preview'])
        ->assertStatus(502);

    expect($project->organization->fresh()->credits_balance)->toBe(100)
        ->and(AgentRun::sole()->status)->toBe(AgentRunStatus::Failed);
    $this->assertDatabaseEmpty('credit_transactions');
});

it('quotes the current email voice price and returns 402 once it cannot cover another preview', function () {
    [$user, $project] = sender();
    $project->update(['knowledge_base' => ['what_it_does' => 'Tracks workshop appointments.']]);
    $project->organization->forceFill(['credits_balance' => 7])->save();
    $this->travel(1)->minutes();
    CreditPrice::factory()->create(['agent' => EmailVoiceWriter::slug(), 'credits' => 7, 'effective_from' => now()]);
    EmailVoiceWriter::fake([['subject' => 'Your workshop', 'body' => 'How do you track appointments?']]);

    $this->actingAs($user)
        ->get(route('settings.ai-instructions.edit'))
        ->assertInertia(fn ($page) => $page->where('emailVoiceDraftCredits', 7));
    $this->postJson(route('settings.ai-instructions.emails.draft'), ['mode' => 'preview'])
        ->assertOk();
    $this->postJson(route('settings.ai-instructions.emails.draft'), ['mode' => 'preview'])
        ->assertStatus(402);

    expect($project->organization->fresh()->credits_balance)->toBe(0)
        ->and(CreditTransaction::sole()->credits)->toBe(-7);
});

it('refuses the call outright when the balance cannot cover the price', function () {
    $organization = organizationWithBalance(150);
    $project = Project::factory()->for($organization)->create();

    WebsiteAnalyst::fake(fn () => throw new RuntimeException('the provider was called'));

    expect(fn () => (new WebsiteAnalyst($project, collect()))->prompt('Analyse this.'))->toThrow(OutOfCredit::class);
});

it('emails the owners once per depletion, not once per refused call', function () {
    Notification::fake();

    $organization = organizationWithBalance(150);
    $organization->forceFill(['stripe_id' => 'cus_empty'])->save();
    $owner = User::factory()->create();
    $organization->users()->attach($owner, ['role' => 'owner']);
    $organization->users()->attach(User::factory()->create(), ['role' => 'member']);
    $project = Project::factory()->for($organization)->create();

    WebsiteAnalyst::fake(fn () => throw new RuntimeException('the provider was called'));
    $prompt = fn () => rescue(fn () => (new WebsiteAnalyst($project->fresh(), collect()))->prompt('Analyse this.'), report: false);

    $prompt();
    $prompt();

    Notification::assertSentTimes(CreditsDepleted::class, 1);
    Notification::assertSentTo($owner, CreditsDepleted::class);

    // A top-up re-arms it: running dry again is a new depletion worth telling.
    (new GrantCreditsOnCheckout)->handle(new WebhookReceived([
        'id' => 'evt_topup',
        'type' => 'checkout.session.completed',
        'data' => ['object' => ['customer' => 'cus_empty', 'metadata' => ['credits' => '10']]],
    ]));

    $prompt();

    Notification::assertSentTimes(CreditsDepleted::class, 2);
});

it('debits atomically, never past what the organization actually holds', function () {
    $organization = organizationWithBalance(150);

    expect($organization->debit(200))->toBeFalse();

    $organization->refresh();

    expect($organization->credits_balance)->toBe(150)
        ->and($organization->debit(150))->toBeTrue();

    $organization->refresh();

    expect($organization->credits_balance)->toBe(0);
});

it('never charges the operator\'s own organization', function () {
    $organization = organizationWithBalance(1000);
    $project = Project::factory()->for($organization)->create();
    $superAdmin = User::factory()->create(['is_super_admin' => true]);
    $organization->users()->attach($superAdmin, ['role' => 'owner']);

    WebsiteAnalyst::fake([
        new StructuredTextResponse(
            ['what_it_does' => 'Widgets.'],
            '{}',
            new TextUsage(inputTokens: 10, outputTokens: 5),
            new Meta('anthropic', 'claude-opus-5'),
        ),
    ]);

    (new WebsiteAnalyst($project, collect()))->prompt('Analyse this.');

    expect($organization->fresh()->credits_balance)->toBe(1000)
        ->and(CreditTransaction::count())->toBe(0);
});

// A superadmin who joins an EXISTING customer's organization to help debug
// it must not turn that organization free by walking in: the free ride is
// for the operator's own organization, owner only, not for every org they
// can see.
it('still charges an organization the superadmin only belongs to, not owns', function () {
    $organization = organizationWithBalance(1000);
    $project = Project::factory()->for($organization)->create();
    $superAdmin = User::factory()->create(['is_super_admin' => true]);
    $organization->users()->attach($superAdmin, ['role' => 'member']);

    WebsiteAnalyst::fake([
        new StructuredTextResponse(
            ['what_it_does' => 'Widgets.'],
            '{}',
            new TextUsage(inputTokens: 10, outputTokens: 5),
            new Meta('anthropic', 'claude-opus-5'),
        ),
    ]);

    (new WebsiteAnalyst($project, collect()))->prompt('Analyse this.');

    expect($organization->fresh()->credits_balance)->toBe(800);
});

it('refuses with a clear message when nobody priced the agent', function () {
    CreditPrice::query()->delete();

    $organization = organizationWithBalance(1000);
    $project = Project::factory()->for($organization)->create();

    WebsiteAnalyst::fake(fn () => throw new RuntimeException('the provider was called'));

    expect(fn () => (new WebsiteAnalyst($project, collect()))->prompt('Analyse this.'))
        ->toThrow(OutOfCredit::class, 'No credit price is set');
});

it('warns the owners once when the balance drops under the line, not on every call below it', function () {
    Notification::fake();

    $organization = organizationWithBalance(1100);
    $owner = User::factory()->create();
    $organization->users()->attach($owner, ['role' => 'owner']);
    $project = Project::factory()->for($organization)->create();

    WebsiteAnalyst::fake(fn () => new StructuredTextResponse(
        ['what_it_does' => 'Widgets.'],
        '{}',
        new TextUsage(inputTokens: 10, outputTokens: 5),
        new Meta('anthropic', 'claude-opus-5'),
    ));

    // 1100 to 900 crosses the line, 900 to 700 is already under it.
    (new WebsiteAnalyst($project->fresh(), collect()))->prompt('Analyse this.');
    (new WebsiteAnalyst($project->fresh(), collect()))->prompt('Analyse this.');

    Notification::assertSentTimes(CreditsLow::class, 1);
    Notification::assertSentTo($owner, CreditsLow::class, fn (CreditsLow $notification) => $notification->balance === 900);
});
