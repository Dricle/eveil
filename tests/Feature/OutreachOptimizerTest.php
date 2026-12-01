<?php

use App\Actions\ApplyOutreachDecision;
use App\Actions\DispatchDueSends;
use App\Actions\ReviewOutreach;
use App\Ai\Agents\OutreachStrategist;
use App\Ai\Tools\DecideOutreachDecision;
use App\Ai\Tools\SetReviewSchedule;
use App\Enums\AdDecisionStatus;
use App\Enums\AutonomyLevel;
use App\Enums\CampaignStatus;
use App\Enums\MessageDirection;
use App\Enums\OutreachDecisionType;
use App\Enums\ReplyClassification;
use App\Enums\ReviewFrequency;
use App\Http\Resources\StepVariantResource;
use App\Jobs\ReviewOutreach as ReviewOutreachJob;
use App\Jobs\SendCampaignStep;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\Lead;
use App\Models\Message;
use App\Models\OutreachDecision;
use App\Models\Project;
use App\Models\StepVariant;
use App\Models\TargetProfile;
use App\Notifications\OutreachDecisionsAwaiting;
use App\Services\Outreach\OutreachAllocator;
use App\Services\Outreach\OutreachPerformance;
use App\Services\Outreach\OutreachProposals;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

/**
 * People written to by a campaign, long enough ago to count, the first
 * `$interested` of whom answered with interest.
 */
function history(Campaign $campaign, int $people, int $interested = 0, ?StepVariant $variant = null, int $daysAgo = 10): void
{
    foreach (range(1, $people) as $i) {
        $campaignLead = CampaignLead::factory()->create([
            'campaign_id' => $campaign->id,
            'lead_id' => Lead::factory()->create(['project_id' => $campaign->project_id]),
            'status' => 'completed',
        ]);

        Message::factory()->create([
            'lead_id' => $campaignLead->lead_id,
            'campaign_lead_id' => $campaignLead->id,
            'step_variant_id' => $variant?->id,
            'sent_at' => now()->subDays($daysAgo),
        ]);

        if ($i <= $interested) {
            Message::factory()->create([
                'lead_id' => $campaignLead->lead_id,
                'campaign_lead_id' => $campaignLead->id,
                'direction' => MessageDirection::Inbound,
                'classification' => ReplyClassification::Interested,
                'status' => null,
                'sent_at' => null,
            ]);
        }
    }
}

function segment(Project $project): array
{
    $profile = TargetProfile::factory()->create(['project_id' => $project->id, 'is_active' => true]);
    $campaign = sequence($project);
    $campaign->update(['target_profile_id' => $profile->id, 'status' => CampaignStatus::Active]);

    return [$profile, $campaign];
}

beforeEach(function () {
    [, $this->project, $this->mailbox] = sender();
    app(Settings::class)->set('outreach.optimizer', [
        ...app(Settings::class)->array('outreach.optimizer'),
        'min_segment_sample' => 20,
        'min_variant_sample' => 10,
        'exploration_share' => 0,
    ]);
});

it('counts people, and only lets silence count once a mail has had time', function () {
    [, $campaign] = segment($this->project);
    history($campaign, 4, interested: 1);
    history($campaign, 3, daysAgo: 1);

    expect(app(OutreachPerformance::class)->byCampaign($this->project->id)[$campaign->id])
        ->toMatchArray(['contacted' => 7, 'matured' => 4, 'positive' => 1]);
});

it('gives new people to the campaign that earns replies', function () {
    [, $dud] = segment($this->project);
    [, $winner] = segment($this->project);
    history($dud, 200);
    history($winner, 100, interested: 15);

    $picks = collect(range(1, 40))->map(fn () => app(OutreachAllocator::class)
        ->pickCampaign($this->project->id, collect([$dud->id, $winner->id])));

    expect($picks->filter(fn (int $id) => $id === $winner->id)->count())->toBeGreaterThan(35);
});

it('sends a due follow-up before any new person', function () {
    Queue::fake();
    $this->travelTo(now()->setTime(11, 0));
    [, $campaign] = segment($this->project);

    CampaignLead::factory()->create([
        'campaign_id' => $campaign->id,
        'lead_id' => contactable($this->project, 'new@example.test'),
        'next_action_at' => now()->subDays(3),
    ]);
    $followUp = CampaignLead::factory()->create([
        'campaign_id' => $campaign->id,
        'lead_id' => contactable($this->project, 'again@example.test'),
        'current_step_position' => 2,
        'next_action_at' => now()->subMinute(),
    ]);

    app(DispatchDueSends::class)->handle();

    Queue::assertPushed(SendCampaignStep::class, fn (SendCampaignStep $job) => $job->campaignLead->is($followUp));
});

it('pauses an audience at once, with its campaigns', function () {
    [$profile, $campaign] = segment($this->project);
    segment($this->project);
    history($campaign, 20);

    app(OutreachProposals::class)->pauseSegment($this->project, null, $profile->id, '0 of 20');

    expect($profile->refresh()->is_active)->toBeFalse()
        ->and($campaign->refresh()->status)->toBe(CampaignStatus::Paused)
        ->and(OutreachDecision::sole()->status)->toBe(AdDecisionStatus::Applied);
});

it('refuses to pause an audience on too little data, or the last one', function (int $people, bool $another) {
    [$profile, $campaign] = segment($this->project);
    if ($another) {
        segment($this->project);
    }
    history($campaign, $people);

    app(OutreachProposals::class)->pauseSegment($this->project, null, $profile->id, 'dud');

    expect($profile->refresh()->is_active)->toBeTrue()
        ->and(OutreachDecision::sole()->status)->toBe(AdDecisionStatus::Blocked);
})->with([
    'too few' => [5, true],
    'only audience' => [20, false],
]);

it('holds a new first email for approval unless the project is autonomous', function (AutonomyLevel $level, AdDecisionStatus $status, int $versions) {
    $this->project->update(['email_autonomy_level' => $level]);
    [, $campaign] = segment($this->project);

    app(OutreachProposals::class)->addChallenger($this->project, null, $campaign->id, 'une question', 'Bonjour, une question.', 'A question opens better.', 'test');

    expect(OutreachDecision::sole()->status)->toBe($status)
        ->and($campaign->steps()->first()->variants()->count())->toBe($versions);
})->with([
    [AutonomyLevel::SemiAuto, AdDecisionStatus::Proposed, 1],
    [AutonomyLevel::Autonomous, AdDecisionStatus::Applied, 2],
]);

it('never sends a retired version again', function () {
    [, $campaign] = segment($this->project);
    $step = $campaign->steps()->first();
    $loser = $step->variants()->sole();
    $step->variants()->create(['subject' => 'autre', 'body' => 'Autre angle.']);
    history($campaign, 10, variant: $loser);

    app(OutreachProposals::class)->retireVariant($this->project, null, $loser->id, '0 of 10');

    expect($loser->refresh()->retired_at)->not->toBeNull();
});

it('blocks an approval the numbers no longer allow', function () {
    [, $campaign] = segment($this->project);
    $decision = OutreachDecision::factory()->create([
        'project_id' => $this->project->id,
        'campaign_id' => $campaign->id,
        'type' => OutreachDecisionType::AddChallenger,
        'payload' => ['subject' => 'a', 'body' => 'b'],
    ]);
    $campaign->steps()->first()->variants()->create(['subject' => 'x', 'body' => 'y']);

    app(ApplyOutreachDecision::class)->handle($decision);

    expect($decision->refresh()->status)->toBe(AdDecisionStatus::Blocked);
});

it('approves and rejects from the campaigns screen, never across projects', function () {
    [$user, $project] = sender();
    forProject($project);
    $mine = OutreachDecision::factory()->create(['project_id' => $project->id]);
    $theirs = OutreachDecision::factory()->create();

    $this->actingAs($user)
        ->put(route('campaigns.decisions.update', ['outreachDecision' => $theirs->id]), ['decision' => 'approve'])
        ->assertNotFound();

    $this->put(route('campaigns.decisions.update', ['outreachDecision' => $mine->id]), ['decision' => 'reject', 'reason' => 'no'])
        ->assertRedirect();

    expect($mine->refresh()->status)->toBe(AdDecisionStatus::Rejected)
        ->and($theirs->refresh()->status)->toBe(AdDecisionStatus::Proposed);
});

it('searches a silent audience once a week at most', function () {
    [$profile, $campaign] = segment($this->project);
    history($campaign, 20);

    expect(app(OutreachPerformance::class)->silentSegments($this->project->id))->toBe([$profile->id]);
});

it('reviews only once there is something to learn from, and reports it to the agent', function () {
    Notification::fake();
    OutreachStrategist::fake(['Nothing to change.']);
    $this->project->update(['knowledge_base' => ['what_it_does' => 'Takes orders online.']]);
    [, $campaign] = segment($this->project);

    app(ReviewOutreach::class)->handle($this->project);
    OutreachStrategist::assertNeverPrompted();

    history($campaign, 10, interested: 2, variant: $campaign->steps()->first()->variants()->sole());
    OutreachDecision::factory()->create(['project_id' => $this->project->id, 'campaign_id' => $campaign->id]);

    app(ReviewOutreach::class)->handle($this->project->refresh());

    OutreachStrategist::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, '"positive_rate": 20'));
    Notification::assertNotSentTo($this->project->notifiableUsers(), OutreachDecisionsAwaiting::class);
});

it('answers a waiting decision through the tool Evie and MCP share', function () {
    $mine = OutreachDecision::factory()->create(['project_id' => $this->project->id]);
    $theirs = OutreachDecision::factory()->create();
    $tool = new DecideOutreachDecision($this->project);

    $tool->handle(new Request(['decision_id' => $theirs->id, 'decision' => 'approve']));
    $tool->handle(new Request(['decision_id' => $mine->id, 'decision' => 'approve']));

    expect($mine->refresh()->status)->toBe(AdDecisionStatus::Applied)
        ->and(OutreachDecision::query()->withoutGlobalScopes()->find($theirs->id)->status)->toBe(AdDecisionStatus::Proposed);
});

it('lists and answers decisions over the API, inside the token project', function () {
    $mine = OutreachDecision::factory()->create(['project_id' => $this->project->id]);
    $theirs = OutreachDecision::factory()->create();
    $token = Str::after($this->project->organization->createToken('test')->plainTextToken, '|');

    $this->withToken($token)->getJson(route('api.outreach-decisions.index', $this->project))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$mine->id]);
    $this->patchJson(route('api.outreach-decisions.update', [$this->project, $theirs->id]), ['decision' => 'approve'])
        ->assertNotFound();
    $this->patchJson(route('api.outreach-decisions.update', [$this->project, $mine->id]), ['decision' => 'reject'])
        ->assertOk()
        ->assertJsonPath('status', 'rejected');
});

it('reviews on the schedule the project picked', function () {
    Queue::fake();
    $this->project->update(['knowledge_base' => ['what_it_does' => 'Takes orders online.']]);
    [, $campaign] = segment($this->project);
    history($campaign, 10);

    $this->artisan('eveil:outreach-review');
    $this->artisan('eveil:outreach-review');
    Queue::assertPushed(ReviewOutreachJob::class, 1);

    // The job is unique and the fake never releases it, so what is due next is
    // read from the scope rather than from a second push.
    $due = fn () => Project::query()->dueForReview('outreach')->whereKey($this->project->id)->exists();

    $this->travel(6)->days();
    expect($due())->toBeFalse();
    $this->travel(1)->days();
    expect($due())->toBeTrue();

    $this->project->refresh()->update(['outreach_review_frequency' => ReviewFrequency::Off]);
    expect($due())->toBeFalse();
});

it('changes the schedule from the page and the tool, never daily for outreach', function () {
    [$user, $project] = sender();
    forProject($project);

    $this->actingAs($user)->put(route('review-schedule.update'), ['outreach_review_frequency' => 'daily'])->assertSessionHasErrors();
    $this->put(route('review-schedule.update'), ['ads_review_frequency' => 'daily'])->assertSessionHasNoErrors();
    (new SetReviewSchedule($project->refresh()))->handle(new Request(['review' => 'outreach', 'frequency' => 'monthly']));

    expect($project->refresh()->ads_review_frequency)->toBe(ReviewFrequency::Daily)
        ->and($project->outreach_review_frequency)->toBe(ReviewFrequency::Monthly);
});

it('credits the first email with a reply to its follow-up, on the page too', function () {
    [, $campaign] = segment($this->project);
    $opener = $campaign->steps()->first()->variants()->sole();
    history($campaign, 1, interested: 1, variant: $opener);
    // The reply answers a later mail of the thread, not the opener itself.
    Message::query()->where('direction', MessageDirection::Inbound)->update(['in_reply_to' => '<follow-up@example.test>']);

    expect(StepVariantResource::make($opener)->resolve()['stats'])
        ->toBe(['sent' => 1, 'positive' => 1, 'unsubscribed' => 0]);
});
