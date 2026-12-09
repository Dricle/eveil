<?php

use App\Actions\GenerateSequence;
use App\Actions\PersonalizeMessage;
use App\Actions\PreviewSequence;
use App\Actions\SendNextStep;
use App\Actions\WriteMissingCampaigns;
use App\Actions\WriteVariant;
use App\Ai\Agents\CompanyQualifier;
use App\Ai\Agents\ContactExtractor;
use App\Ai\Agents\Evie;
use App\Ai\Agents\MessagePersonalizer;
use App\Ai\Agents\SequenceWriter;
use App\Ai\Agents\SocialPostWriter;
use App\Ai\Agents\TargetProfileDeriver;
use App\Ai\Agents\VariantWriter;
use App\Ai\Agents\WebsiteAnalyst;
use App\Ai\Contracts\SpendGuardInterface;
use App\Enums\AgentRunStatus;
use App\Enums\AutonomyLevel;
use App\Enums\CampaignStatus;
use App\Enums\CampaignStepType;
use App\Enums\EmailExampleSource;
use App\Enums\EmailStatus;
use App\Enums\MessageStatus;
use App\Enums\OutreachStatus;
use App\Enums\SocialPlatform;
use App\Enums\TargetProfileType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\WriteCampaign;
use App\Jobs\WriteStepVariant;
use App\Models\AgentRun;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\CampaignStep;
use App\Models\Company;
use App\Models\CompanyTargetEvaluation;
use App\Models\EmailAccount;
use App\Models\EmailExample;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Project;
use App\Models\StepVariant;
use App\Models\TargetProfile;
use App\Models\User;
use App\Notifications\MailboxMissing;
use App\Services\Discovery\Candidate;
use App\Support\CurrentProject;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

/**
 * @return array{0: User, 1: Project}
 */
function sequencer(): array
{
    $user = User::factory()->create();
    Organization::factory()->create()->users()->attach($user, ['role' => 'owner']);

    return [$user, Project::factory()->for($user->organizations()->sole())->create([
        'knowledge_base' => ['what_it_does' => 'Commission-free ordering for restaurants.'],
    ])];
}

/**
 * @return array<string, mixed>
 */
function writtenSequence(): array
{
    return [
        'name' => 'Friteries wallonnes. Premier contact',
        'steps' => [
            [
                'type' => 'email',
                'delay_hours' => 0,
                'subject' => 'vos commandes en ligne',
                'body' => "Bonjour,\n\nVotre carte est sur Facebook…\n\nSi ce n'est pas pertinent, répondez STOP.",
                'intent' => 'Open on what their ordering looks like today.',
            ],
            ['type' => 'wait', 'delay_hours' => 72, 'subject' => '', 'body' => '', 'intent' => 'Let it breathe.'],
            [
                'type' => 'email',
                'delay_hours' => 0,
                'subject' => 'petite relance',
                'body' => 'Je reviens vers vous une dernière fois.',
                'intent' => 'One follow-up, then stop.',
            ],
        ],
    ];
}

function campaignFor(Project $project, ?TargetProfile $profile = null): Campaign
{
    $campaign = Campaign::factory()->create([
        'project_id' => $project->id,
        'target_profile_id' => $profile?->id,
        'status' => CampaignStatus::Draft,
    ]);

    $step = $campaign->steps()->create([
        'position' => 1,
        'type' => CampaignStepType::Email,
        'delay_hours' => null,
        'config' => ['intent' => 'Open on their ordering.'],
    ]);

    $step->variants()->create(['subject' => 'vos commandes', 'body' => 'Bonjour…', 'weight' => 1]);

    return $campaign->load('steps.variants');
}

it('writes a whole sequence from the product and the segment', function () {
    [, $project] = sequencer();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id, 'name' => 'Friteries wallonnes']);

    SequenceWriter::fake([writtenSequence()]);

    app(GenerateSequence::class)->handle($project, $profile);

    $campaign = Campaign::sole();

    expect($campaign->name)->toBe('Friteries wallonnes. Premier contact')
        // A draft: writing a sequence never starts sending one.
        ->and($campaign->status)->toBe(CampaignStatus::Draft)
        ->and($campaign->target_profile_id)->toBe($profile->id)
        ->and($campaign->steps()->pluck('type')->all())
        ->toBe([CampaignStepType::Email, CampaignStepType::Wait, CampaignStepType::Email])
        ->and($campaign->steps()->pluck('position')->all())->toBe([1, 2, 3]);

    $first = $campaign->steps()->first();

    expect($first->variants()->sole()->subject)->toBe('vos commandes en ligne')
        // Null language, not the market's: the body is rewritten per company in
        // the company's own language, and a value marks a hand-written one.
        ->and($first->variants()->sole()->language)->toBeNull()
        ->and($first->config['intent'])->toBe('Open on what their ordering looks like today.');
});

it('feeds the writer curated examples when the project has no proven examples', function () {
    [, $project] = sequencer();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);

    EmailExample::factory()->create(['subject' => 'a proven opener', 'body' => 'body text here']);

    SequenceWriter::fake([writtenSequence()]);

    app(GenerateSequence::class)->handle($project, $profile);

    $prompt = (string) (AgentRun::query()->where('agent', 'sequence-writer')->sole()->input['prompt'] ?? '');

    expect($prompt)->toContain('Examples of successful emails')
        ->toContain('a proven opener');
});

it('puts the project’s own proven examples first, then other projects’, then curated ones', function () {
    [, $project] = sequencer();
    $profile = TargetProfile::factory()->for($project)->create();
    $own = campaignFor($project)->steps()->firstOrFail()->variants()->sole();
    $other = campaignFor(Project::factory()->create())->steps()->firstOrFail()->variants()->sole();
    EmailExample::factory()->create(['source' => EmailExampleSource::Manual, 'subject' => 'A curated example']);
    EmailExample::factory()->for($other)->create(['source' => EmailExampleSource::Campaign, 'subject' => 'An example from another project']);
    EmailExample::factory()->for($own)->create(['source' => EmailExampleSource::Campaign, 'subject' => 'An example from this project']);
    SequenceWriter::fake([writtenSequence()]);

    app(GenerateSequence::class)->handle($project, $profile);

    $prompt = (string) AgentRun::query()->where('agent', SequenceWriter::slug())->sole()->input['prompt'];
    $positions = array_map(fn (string $subject): int|false => mb_strpos($prompt, $subject), ['An example from this project', 'An example from another project', 'A curated example']);

    expect($positions)->not->toContain(false)
        ->and($positions)->toBe(collect($positions)->sort()->values()->all());
});

it('leaves other projects’ examples out once the project has five proven ones', function () {
    [, $project] = sequencer();
    $profile = TargetProfile::factory()->for($project)->create();
    $ownStep = campaignFor($project)->steps()->firstOrFail();
    $other = campaignFor(Project::factory()->create())->steps()->firstOrFail()->variants()->sole();
    EmailExample::factory()->for($other)->create(['source' => EmailExampleSource::Campaign, 'subject' => 'An example from another project']);
    StepVariant::factory()->count(5)->for($ownStep, 'step')->create()
        ->each(fn (StepVariant $variant) => EmailExample::factory()->for($variant)->create(['source' => EmailExampleSource::Campaign]));
    SequenceWriter::fake([writtenSequence()]);

    app(GenerateSequence::class)->handle($project, $profile);

    SequenceWriter::assertPrompted(fn ($prompt): bool => ! str_contains($prompt->prompt, 'An example from another project'));
});

it('writes no examples section at all while the bank is still empty', function () {
    [, $project] = sequencer();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);

    SequenceWriter::fake([writtenSequence()]);

    app(GenerateSequence::class)->handle($project, $profile);

    $prompt = (string) (AgentRun::query()->where('agent', 'sequence-writer')->sole()->input['prompt'] ?? '');

    expect($prompt)->not->toContain('Examples of successful emails');
});

it('gives a wait step a duration even when the writer forgets one', function () {
    // A wait of zero runs the sequence straight through, which reads as
    // automation at the other end.
    [, $project] = sequencer();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);

    SequenceWriter::fake([[
        'name' => 'Sequence',
        'steps' => [['type' => 'wait', 'delay_hours' => 0, 'subject' => '', 'body' => '', 'intent' => '']],
    ]]);

    app(GenerateSequence::class)->handle($project, $profile);

    expect(Campaign::sole()->steps()->sole()->delay_hours)->toBe(1);
});

it('refuses to write a sequence for a product it has not read', function () {
    [, $project] = sequencer();
    $project->update(['knowledge_base' => null]);
    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);

    expect(fn () => app(GenerateSequence::class)->handle($project, $profile))
        ->toThrow(RuntimeException::class);
});

it('queues the writing and opens the run row before the worker picks it up', function () {
    // Between the click and a worker starting, a screen must be able to say
    // something is on its way rather than look like the button did nothing.
    Queue::fake();

    [$user, $project] = sequencer();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->post(route('campaigns.generate'), ['target_profile' => $profile->id])
        ->assertRedirect();

    Queue::assertPushed(WriteCampaign::class);

    expect(AgentRun::sole())
        ->agent->toBe('sequence-writer')
        ->status->toBe(AgentRunStatus::Pending);
});

it('personalises a step from what the qualifier observed about the company', function () {
    [, $project] = sequencer();
    $project->update(['default_language' => 'de']);
    $profile = TargetProfile::factory()->create(['project_id' => $project->id, 'type' => TargetProfileType::Customer]);

    // A company whose own site is French must not pull the mail into French:
    // the project writes in its own language regardless of the lead's.
    $company = Company::factory()->create([
        'project_id' => $project->id,
        'name' => 'Friterie du Centre',
        'language' => 'fr',
    ]);

    CompanyTargetEvaluation::factory()->create([
        'company_id' => $company->id,
        'target_profile_id' => $profile->id,
        'fit_score' => 88,
        'fit_reason' => 'Carte publiée en PDF, commandes par téléphone uniquement.',
    ]);

    $lead = Lead::factory()->create([
        'project_id' => $project->id,
        'company_id' => $company->id,
        'first_name' => 'Marcel',
        'email' => 'marcel@friterie.test',
    ]);

    MessagePersonalizer::fake([['subject' => 'votre carte en PDF', 'body' => 'Bonjour Marcel, …']]);

    $campaign = campaignFor($project, $profile);
    $step = $campaign->steps->first();
    $written = app(PersonalizeMessage::class)->handle($step, $lead);

    expect($written['subject'])->toBe('votre carte en PDF')
        // What `SendNextStep` needs to trace a sent message back to the
        // template that produced it.
        ->and($written['step_variant_id'])->toBe($step->variants()->sole()->id);

    // What the model was given: the reason this company was kept, in the words
    // the qualifier used, plus the language the mail must be written in.
    $prompt = AgentRun::query()->where('agent', 'message-personalizer')->sole()->input;

    expect(json_encode($prompt, JSON_UNESCAPED_UNICODE))
        ->toContain('Carte publiée en PDF')
        ->toContain('Friterie du Centre');

    // The project's language, not the company's: `Company::language` above is
    // French, and must not have won.
    expect($prompt['prompt'])->toContain('"language": "de"')
        // A follow-up must restate the offer, so the model has to know it is one.
        ->toContain('"step_number": 1');
});

it('personalises a follow-up from the latest sent email and leaves shared examples out', function () {
    [, $project, $mailbox] = sender();
    $project->update(['default_language' => 'fr']);
    $lead = contactable($project);
    $campaign = sequence($project);
    enrolPinned($campaign, $mailbox);
    $enrolment = $campaign->campaignLeads()->sole();
    $enrolment->update(['current_step_position' => 2]);
    Message::factory()->for($enrolment)->for($lead)->for($mailbox)->create(['status' => MessageStatus::Failed]);
    $first = Message::factory()->for($enrolment)->for($lead)->for($mailbox)->create(['body' => 'The original opener.']);
    Message::factory()->for($enrolment)->for($lead)->for($mailbox)->create(['body' => 'The last offer they actually read.']);
    Message::factory()->for($enrolment)->for($lead)->for($mailbox)->create(['body' => 'A failed send.', 'status' => MessageStatus::Failed]);
    Message::factory()->for($enrolment)->for($lead)->for($mailbox)->create(['body' => 'A bounced send.', 'status' => MessageStatus::Bounced]);
    EmailExample::factory()->create(['body' => 'An unrelated example from the shared bank.']);
    MessagePersonalizer::fake([['subject' => 'Une précision', 'body' => 'Voici un détail utile.']]);
    $mail = fakeSender();

    app(SendNextStep::class)->handle($enrolment);

    $prompt = AgentRun::query()->where('agent', MessagePersonalizer::slug())->sole()->input['prompt'];
    expect($prompt)->toContain('The last offer they actually read.')
        ->not->toContain('A failed send.', 'A bounced send.', 'The original opener.', 'An unrelated example from the shared bank.');
    expect($mail->sent)->toHaveCount(1)
        ->and($mail->sent[0]['in_reply_to'])->toBe($first->message_id)
        ->and($mail->sent[0]['body'])->toBe('Voici un détail utile.');
});

it('falls back to the project default language when the lead has none', function () {
    [, $project] = sequencer();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id, 'type' => TargetProfileType::Customer]);
    $lead = Lead::factory()->create(['project_id' => $project->id, 'email' => 'marcel@friterie.test']);

    MessagePersonalizer::fake([['subject' => 'x', 'body' => 'y']]);

    $campaign = campaignFor($project, $profile);
    app(PersonalizeMessage::class)->handle($campaign->steps->first(), $lead);

    $prompt = AgentRun::query()->where('agent', 'message-personalizer')->sole()->input;

    expect($prompt['prompt'])->toContain('the language the product knowledge base is written in');
});

it('splits sends across variants roughly by weight', function () {
    [, $project] = sequencer();
    $lead = Lead::factory()->create(['project_id' => $project->id, 'email' => 'marcel@friterie.test']);

    MessagePersonalizer::fake([['subject' => 'x', 'body' => 'y']]);

    $campaign = campaignFor($project);
    $step = $campaign->steps->first();
    $heavy = $step->variants->sole();
    $heavy->update(['weight' => 9]);
    $light = $step->variants()->create(['subject' => 'another angle', 'body' => 'z', 'weight' => 1]);

    $picks = collect(range(1, 200))
        ->map(fn () => app(PersonalizeMessage::class)->handle($step, $lead)['step_variant_id']);

    $counts = $picks->countBy()->all();

    // Random, so not exactly 90/10, but the heavy variant must dominate by a
    // wide margin - a bug that always picks the first or last variant, or one
    // that ignores weight and splits 50/50, would fail this just as loudly.
    expect($counts[$heavy->id] ?? 0)->toBeGreaterThan(140)
        ->and(array_keys($counts))->toEqualCanonicalizing([$heavy->id, $light->id]);
});

it('previews the sequence on real leads and never invents one', function () {
    [$user, $project] = sequencer();

    $company = Company::factory()->create(['project_id' => $project->id, 'name' => 'Friterie du Centre']);

    Lead::factory()->create([
        'project_id' => $project->id,
        'company_id' => $company->id,
        'email' => 'marcel@friterie.test',
        'email_status' => EmailStatus::Valid,
    ]);

    // Never sent to, so never previewed either.
    Lead::factory()->create([
        'project_id' => $project->id,
        'company_id' => $company->id,
        'email' => 'mort@friterie.test',
        'email_status' => EmailStatus::Invalid,
    ]);

    MessagePersonalizer::fake([['subject' => 'votre carte', 'body' => 'Bonjour, …']]);

    $campaign = campaignFor($project);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        // A partial reload, which is the only request that resolves an
        // optional prop. The version header has to be the one the middleware
        // computes or Inertia answers 409 and nothing runs.
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Data' => 'sample',
            'X-Inertia-Partial-Component' => 'campaigns/Show',
        ])
        ->get(route('campaigns.show', [
            'campaign' => $campaign->id,
            'preview_step' => $campaign->steps->first()->id,
        ]))
        // A partial reload answers with JSON rather than the Inertia view, so
        // this reads the payload rather than going through assertInertia.
        ->assertJsonCount(1, 'props.sample.messages')
        ->assertJsonPath('props.sample.messages.0.lead', 'marcel@friterie.test')
        ->assertJsonPath('props.sample.messages.0.subject', 'votre carte');
});

it('does not personalise anything on an ordinary visit', function () {
    // One model call per lead: a page refresh must never spend them.
    [$user, $project] = sequencer();
    $campaign = campaignFor($project);

    MessagePersonalizer::fake([['subject' => 'never', 'body' => 'never']]);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('campaigns.show', $campaign))
        ->assertOk();

    expect(AgentRun::query()->where('agent', 'message-personalizer')->count())->toBe(0);
});

it('lets the user compose and reorder the steps themselves', function () {
    [$user, $project] = sequencer();
    $campaign = campaignFor($project);

    $this->actingAs($user)->withSession(['current_project_id' => $project->id]);

    $this->post(route('campaigns.steps.store', $campaign), [
        'type' => 'wait',
        'delay_hours' => 72,
    ])->assertRedirect();

    $campaign->refresh()->load('steps');

    expect($campaign->steps->pluck('position')->all())->toBe([1, 2]);

    // Positions are unique per campaign, so a swap that renumbers row by row
    // collides with the index halfway through.
    $this->put(route('campaigns.step-order', $campaign), [
        'steps' => $campaign->steps->pluck('id')->reverse()->values()->all(),
    ])->assertRedirect();

    expect($campaign->steps()->orderBy('position')->pluck('type')->all())
        ->toBe([CampaignStepType::Wait, CampaignStepType::Email]);
});

it('leaves the mail alone when only the step itself is edited', function () {
    [$user, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->put(route('campaigns.steps.update', [$campaign, $step]), [
            'type' => 'email',
            'intent' => 'Open on their ordering.',
        ])->assertRedirect();

    expect(StepVariant::query()->where('campaign_step_id', $step->id)->sole()->subject)->toBe('vos commandes');
});

it('adds a second variant to A/B test against the first, and edits it on its own', function () {
    [$user, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();

    $this->actingAs($user)->withSession(['current_project_id' => $project->id])
        ->post(route('campaigns.steps.variants.store', [$campaign, $step]), [
            'subject' => 'une autre approche',
            'body' => 'Bonjour, autrement dit…',
            'weight' => 3,
        ])->assertRedirect();

    expect(StepVariant::query()->where('campaign_step_id', $step->id)->count())->toBe(2);

    $variant = StepVariant::query()->where('campaign_step_id', $step->id)->where('subject', 'une autre approche')->sole();

    $this->actingAs($user)->withSession(['current_project_id' => $project->id])
        ->put(route('campaigns.steps.variants.update', [$campaign, $step, $variant]), [
            'subject' => 'corrigée',
            'body' => $variant->body,
            'weight' => 3,
        ])->assertRedirect();

    expect($variant->refresh()->subject)->toBe('corrigée')
        // The first variant is untouched by editing the second.
        ->and(StepVariant::query()->where('campaign_step_id', $step->id)->where('id', '!=', $variant->id)->sole()->subject)->toBe('vos commandes');
});

it('refuses to remove the last variant on a step', function () {
    [$user, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();
    $variant = $step->variants->sole();

    $this->actingAs($user)->withSession(['current_project_id' => $project->id])
        ->delete(route('campaigns.steps.variants.destroy', [$campaign, $step, $variant]))
        ->assertSessionHasErrors('variant');

    expect(StepVariant::query()->where('campaign_step_id', $step->id)->count())->toBe(1);
});

it('writes an alternate mail from the original, for the agent to A/B test against it', function () {
    [, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();

    VariantWriter::fake([['subject' => 'a different angle', 'body' => 'Salut, on fait autrement…']]);

    $variant = app(WriteVariant::class)->handle($step);

    expect($variant->subject)->toBe('a different angle')
        ->and($variant->weight)->toBe(1)
        ->and($variant->language)->toBeNull()
        ->and($step->variants()->count())->toBe(2);

    // What the agent was actually given: the original mail it is meant to
    // diverge from, not a blank page.
    $prompt = (string) (AgentRun::query()->where('agent', 'variant-writer')->sole()->input['prompt'] ?? '');

    expect($prompt)->toContain('vos commandes')->toContain('Bonjour…');
});

it('gives the agent every existing version, not just the first, and the user\'s own steer', function () {
    [, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();
    $step->variants()->create(['subject' => 'a second angle', 'body' => 'Second body.', 'weight' => 1]);

    VariantWriter::fake([['subject' => 'a third angle', 'body' => 'Third body.']]);

    app(WriteVariant::class)->handle($step, 'test a much shorter version');

    $prompt = (string) (AgentRun::query()->where('agent', 'variant-writer')->sole()->input['prompt'] ?? '');

    expect($prompt)->toContain('vos commandes')
        ->toContain('a second angle')
        ->toContain('test a much shorter version');
});

it('refuses to write an alternate for a step with no mail yet', function () {
    [, $project] = sequencer();
    $campaign = Campaign::factory()->create(['project_id' => $project->id, 'status' => CampaignStatus::Draft]);
    $step = $campaign->steps()->create(['position' => 1, 'type' => CampaignStepType::Email, 'config' => []]);

    expect(fn () => app(WriteVariant::class)->handle($step))->toThrow(RuntimeException::class);
});

it('queues the variant writing and opens the run row before the worker picks it up', function () {
    Queue::fake();

    [$user, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->post(route('campaigns.steps.variants.generate', [$campaign, $step]), [
            'guidance' => 'try a shorter version',
        ])
        ->assertRedirect();

    Queue::assertPushed(WriteStepVariant::class, fn (WriteStepVariant $job) => $job->guidance === 'try a shorter version');

    expect(AgentRun::sole())
        ->agent->toBe('variant-writer')
        ->status->toBe(AgentRunStatus::Pending);
});

it('queues the variant writing with no guidance at all, just as well', function () {
    Queue::fake();

    [$user, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->post(route('campaigns.steps.variants.generate', [$campaign, $step]))
        ->assertRedirect();

    Queue::assertPushed(WriteStepVariant::class, fn (WriteStepVariant $job) => $job->guidance === null);
});

it('rewrites an existing variant in place instead of adding a new one', function () {
    [, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();
    $variant = $step->variants->sole();

    VariantWriter::fake([['subject' => 'shorter', 'body' => 'Shorter body.']]);

    $rewritten = app(WriteVariant::class)->handle($step, 'make it shorter', null, $variant);

    expect($rewritten->id)->toBe($variant->id)
        ->and($rewritten->subject)->toBe('shorter')
        ->and($step->variants()->count())->toBe(1);

    // The variant being rewritten is given as the draft to start from, not
    // as a sibling the agent is told to differ from.
    $prompt = (string) (AgentRun::query()->where('agent', 'variant-writer')->sole()->input['prompt'] ?? '');

    expect($prompt)->toContain('version being rewritten')
        ->toContain('vos commandes')
        ->toContain('make it shorter');
});

it('does not tell the agent to differ from the variant it is rewriting', function () {
    [, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();
    $variant = $step->variants->sole();
    $sibling = $step->variants()->create(['subject' => 'a second angle', 'body' => 'Second body.', 'weight' => 1]);

    VariantWriter::fake([['subject' => 'reworded', 'body' => 'Reworded body.']]);

    app(WriteVariant::class)->handle($step, null, null, $variant);

    $prompt = (string) (AgentRun::query()->where('agent', 'variant-writer')->sole()->input['prompt'] ?? '');

    // The sibling is still listed to stay distinct from; the variant being
    // rewritten only appears once, as the draft, not again as a competitor.
    expect($prompt)->toContain('a second angle')
        ->and(substr_count($prompt, 'Bonjour…'))->toBe(1);
});

it('queues a rewrite of one existing variant, targeting it rather than adding a new one', function () {
    Queue::fake();

    [$user, $project] = sequencer();
    $campaign = campaignFor($project);
    $step = $campaign->steps->first();
    $variant = $step->variants->sole();

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->post(route('campaigns.steps.variants.regenerate', [$campaign, $step, $variant]), [
            'guidance' => 'make it shorter',
        ])
        ->assertRedirect();

    Queue::assertPushed(WriteStepVariant::class, fn (WriteStepVariant $job) => $job->guidance === 'make it shorter'
        && $job->target?->is($variant));

    expect(AgentRun::sole())
        ->agent->toBe('variant-writer')
        ->status->toBe(AgentRunStatus::Pending);
});

it('reports on the campaign page whether an alternate mail is still being written', function () {
    [$user, $project] = sequencer();
    $campaign = campaignFor($project);

    $this->actingAs($user)->withSession(['current_project_id' => $project->id]);

    $this->get(route('campaigns.show', $campaign))
        ->assertInertia(fn ($page) => $page->where('writingVariant', false));

    AgentRun::factory()->create([
        'project_id' => $project->id,
        'agent' => 'variant-writer',
        'status' => AgentRunStatus::Pending,
    ]);

    $this->get(route('campaigns.show', $campaign))
        ->assertInertia(fn ($page) => $page->where('writingVariant', true));
});

it('refuses a wait step with no duration and a mail with no body', function () {
    [$user, $project] = sequencer();
    $campaign = campaignFor($project);

    $this->actingAs($user)->withSession(['current_project_id' => $project->id]);

    $this->post(route('campaigns.steps.store', $campaign), ['type' => 'wait'])
        ->assertSessionHasErrors('delay_hours');

    $this->post(route('campaigns.steps.store', $campaign), ['type' => 'email', 'subject' => 'hello'])
        ->assertSessionHasErrors('body');
});

it('answers 404 for a campaign belonging to another project', function () {
    [$user, $project] = sequencer();
    [, $other] = sequencer();

    $foreign = campaignFor($other);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('campaigns.show', $foreign))
        ->assertNotFound();

    expect(Campaign::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('sends the props the pages actually read', function () {
    // A resource collection arrives as a plain array and a single resource
    // unwrapped. Only a PAGINATED resource carries a `data` envelope. Reading
    // `campaigns.data` instead compiles, renders, and dies in the browser with
    // "Cannot read properties of undefined", which no server-side test sees
    // unless it asserts the shape.
    [$user, $project] = sequencer();
    TargetProfile::factory()->create(['project_id' => $project->id, 'name' => 'Friteries wallonnes']);
    $campaign = campaignFor($project);

    $this->actingAs($user)->withSession(['current_project_id' => $project->id]);

    $this->get(route('campaigns.index'))
        ->assertInertia(fn ($page) => $page
            ->has('campaigns', 1)
            ->where('campaigns.0.name', $campaign->name)
            ->where('campaigns.0.steps_count', 1)
            ->has('profiles', 1)
            ->where('profiles.0.name', 'Friteries wallonnes'));

    $this->get(route('campaigns.show', $campaign))
        ->assertInertia(fn ($page) => $page
            ->where('campaign.name', $campaign->name)
            ->has('campaign.steps', 1)
            ->has('campaign.steps.0.variants', 1)
            ->where('campaign.steps.0.variants.0.subject', 'vos commandes'));
});

it('reports wins, deals in discussion and days to close per sequence', function () {
    [$user, $project] = sequencer();
    $campaign = Campaign::factory()->create(['project_id' => $project->id]);

    $enrol = function (OutreachStatus $status, ?int $wonAfterDays = null) use ($project, $campaign): void {
        $lead = Lead::factory()->create([
            'project_id' => $project->id,
            'status' => $status,
            'won_at' => $wonAfterDays === null ? null : now()->subDays(20 - $wonAfterDays),
        ]);
        $membership = CampaignLead::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $lead->id]);
        Message::factory()->create(['lead_id' => $lead->id, 'campaign_lead_id' => $membership->id, 'sent_at' => now()->subDays(20)]);
    };

    $enrol(OutreachStatus::Won, wonAfterDays: 4);
    $enrol(OutreachStatus::Won, wonAfterDays: 10);
    $enrol(OutreachStatus::InDiscussion);
    $enrol(OutreachStatus::Contacted);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('campaigns.index'))
        ->assertInertia(fn ($page) => $page
            ->where('campaigns.0.sent_count', 4)
            ->where('campaigns.0.discussion_count', 1)
            ->where('campaigns.0.won_count', 2)
            ->where('campaigns.0.days_to_close', 7));
});

it('never previews a lead the user has taken out of outreach', function () {
    [$user, $project] = sequencer();

    // Already a client of this product: the one row a cold sequence must never
    // reach, and no fit score can know it.
    $client = Company::factory()->create([
        'project_id' => $project->id,
        'name' => 'Friterie du Centre',
        'status' => OutreachStatus::Client,
    ]);

    Lead::factory()->create([
        'project_id' => $project->id,
        'company_id' => $client->id,
        'email' => 'patron@client.test',
        'email_status' => EmailStatus::Valid,
    ]);

    // Same again one person at a time: the company is still in the running.
    $prospect = Company::factory()->create(['project_id' => $project->id, 'name' => 'Friterie Neuve']);

    Lead::factory()->create([
        'project_id' => $project->id,
        'company_id' => $prospect->id,
        'email' => 'parti@neuve.test',
        'email_status' => EmailStatus::Valid,
        'status' => OutreachStatus::Lost,
    ]);

    Lead::factory()->create([
        'project_id' => $project->id,
        'company_id' => $prospect->id,
        'email' => 'marcel@neuve.test',
        'email_status' => EmailStatus::Valid,
    ]);

    MessagePersonalizer::fake([['subject' => 'votre carte', 'body' => 'Bonjour, …']]);

    $campaign = campaignFor($project);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Data' => 'sample',
            'X-Inertia-Partial-Component' => 'campaigns/Show',
        ])
        ->get(route('campaigns.show', [
            'campaign' => $campaign->id,
            'preview_step' => $campaign->steps->first()->id,
        ]))
        ->assertJsonCount(1, 'props.sample.messages')
        ->assertJsonPath('props.sample.messages.0.lead', 'marcel@neuve.test');
});

it('previews the sequence on its own audience with a stable variant', function () {
    [, $project] = sequencer();
    $profile = TargetProfile::factory()->for($project)->create();
    $campaign = campaignFor($project, $profile);
    $step = $campaign->steps()->firstOrFail();
    $step->variants()->firstOrFail()->update(['retired_at' => now()]);
    StepVariant::factory()->for($step, 'step')->create(['subject' => 'The first active variant']);
    StepVariant::factory()->for($step, 'step')->create(['subject' => 'The other variant']);
    $matchingCompany = Company::factory()->for($project)->create();
    $otherCompany = Company::factory()->for($project)->create();
    CompanyTargetEvaluation::factory()->for($matchingCompany)->for($profile)->create(['fit_score' => 80]);
    Lead::factory()->for($project)->for($matchingCompany)->create(['email' => 'prospect@invalid.test', 'email_status' => EmailStatus::Invalid]);
    Lead::factory()->for($project)->for($matchingCompany)->create(['email' => 'prospect@matches.test', 'email_status' => EmailStatus::Valid]);
    Lead::factory()->for($project)->for($otherCompany)->create(['email' => 'prospect@unrelated.test', 'email_status' => EmailStatus::Valid]);
    $manual = Lead::factory()->for($project)->for($otherCompany)->create(['email' => 'prospect@manual.test', 'email_status' => EmailStatus::Valid]);
    CampaignLead::factory()->for($campaign)->for($manual, 'lead')->create();
    Lead::factory()->for($project)->create(['company_id' => null, 'email' => 'prospect@imported.test', 'email_status' => null]);
    $body = 'A sample body.';
    MessagePersonalizer::fake([['subject' => 'A sample', 'body' => $body]]);

    $preview = app(PreviewSequence::class)->handle($campaign->load('steps.variants'));

    expect(array_column($preview['messages'], 'lead'))->toBe(['prospect@matches.test', 'prospect@manual.test', 'prospect@imported.test']);
    expect($preview['messages'][0]['body'])->toBe($body);
    MessagePersonalizer::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, 'The first active variant'));
});

it('prioritises prospects with a successful earlier send in a follow-up preview', function () {
    [, $project, $mailbox] = sender();
    $campaign = sequence($project);
    $opener = $campaign->steps->firstWhere('position', 1)->variants()->sole();
    $followUp = $campaign->steps->firstWhere('position', 3);
    contactable($project, 'first@sample.test');
    contactable($project, 'second@sample.test');
    contactable($project, 'third@sample.test');
    $lead = contactable($project, 'thread@sample.test');
    $enrolment = CampaignLead::factory()->for($campaign)->for($lead)->create();
    Message::factory()->for($enrolment)->for($lead)->for($mailbox)->for($opener)->create(['body' => 'An actual opening email.']);
    Message::factory()->for($enrolment)->for($lead)->for($mailbox)->for($opener)->create([
        'body' => 'A draft rejected by SMTP.',
        'status' => MessageStatus::Failed,
    ]);
    MessagePersonalizer::fake(fn () => ['subject' => 'A sample', 'body' => 'A sample body.']);

    $preview = app(PreviewSequence::class)->handle($campaign, $followUp->id);

    expect(array_column($preview['messages'], 'lead'))->toBe(['thread@sample.test', 'first@sample.test', 'second@sample.test']);
    MessagePersonalizer::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, 'An actual opening email.'));
    MessagePersonalizer::assertNotPrompted(fn ($prompt): bool => str_contains($prompt->prompt, 'A draft rejected by SMTP.'));
});

it('starts every project with the house style already in the box', function () {
    [, $project] = sequencer();
    $targetProfile = TargetProfile::factory()->create();

    // Dash punctuation is one of the cheapest tells that a machine wrote a
    // sentence, and everything sent from here is supposed to read as though a
    // person typed it. It sits in the box the user can see and edit.
    expect($project->prompt_instructions)->toBe(Project::DEFAULT_INSTRUCTIONS)
        ->and((string) (new SequenceWriter($project, $targetProfile, ''))->instructions())->toContain('Never use dash punctuation')
        // Not in the agents whose output is raw material re-written by an
        // actual email writer downstream (the portrait, the segment
        // rationales, the fit reason that becomes the opener's raw
        // material for `MessagePersonalizer`) - the box governs the email
        // that actually reaches a lead, not every step that feeds it.
        ->and((string) (new WebsiteAnalyst($project, collect()))->instructions())->not->toContain('Never use dash punctuation')
        ->and((string) (new TargetProfileDeriver($project))->instructions())->not->toContain('Never use dash punctuation')
        ->and((string) (new CompanyQualifier($project, TargetProfile::factory()->create(), new Candidate('Acme', null, 'test'), null))->instructions())->not->toContain('Never use dash punctuation')
        // Not in the ones that only return fields either: nobody reads those
        // as prose, and a strict-structure agent breaks rather than blurs as
        // the prompt grows.
        ->and((string) (new ContactExtractor($project, Company::factory()->create(), collect()))->instructions())->not->toContain('Never use dash punctuation');
});

it("appends the project's own EMAIL writing instructions to the agents that write emails", function () {
    [, $project] = sequencer();
    $step = CampaignStep::factory()->create();
    $lead = Lead::factory()->create();
    $targetProfile = TargetProfile::factory()->create();

    expect((string) (new SequenceWriter($project, $targetProfile, ''))->instructions())
        ->not->toContain('Never use emoji')
        ->and((string) (new MessagePersonalizer($project, $step, $lead, 'Subject', 'Body', null))->instructions())
        ->not->toContain('Never use emoji');

    // Replacing the default rather than adding to it: the box is the user's.
    $project->update(['prompt_instructions' => 'Write in French. Never use emoji.']);

    expect((string) (new SequenceWriter($project, $targetProfile, ''))->instructions())
        ->toContain('Never use emoji')
        ->and((string) (new MessagePersonalizer($project, $step, $lead, 'Subject', 'Body', null))->instructions())
        ->toContain('Never use emoji')
        // Last and stated as overriding: it is a box the user filled in
        // themselves, and they expect it to win.
        ->and((string) (new MessagePersonalizer($project, $step, $lead, 'Subject', 'Body', null))->instructions())
        ->toEndWith('Never use emoji.')
        // The box never reaches a post, which has its own separate tone box
        // per network entirely.
        ->and((string) (new SocialPostWriter($project, SocialPlatform::Linkedin, null, collect(), null, collect(), collect(), collect(), ''))->instructions())
        ->not->toContain('Write in French. Never use emoji.');

    // Evie DOES see the box's content, since the user may ask her about it -
    // but framed as reference, never as a directive for her own chat voice.
    // Same treatment for the LinkedIn tone box.
    $project->update(['linkedin_prompt_instructions' => 'Be punchy, first person.']);

    expect((string) (new Evie($project))->instructions())
        ->toContain('Never use emoji.')
        ->toContain('Be punchy, first person.')
        ->toContain('for your own reference only')
        ->not->toContain('Where they disagree with anything above, follow these');
});

it('points at the segments nothing is written to, and writes them in one go', function () {
    [$user, $project] = sequencer();

    $covered = TargetProfile::factory()->create(['project_id' => $project->id]);
    $bare = TargetProfile::factory()->create(['project_id' => $project->id]);

    Campaign::factory()->create([
        'project_id' => $project->id,
        'target_profile_id' => $covered->id,
    ]);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('campaigns.index'))
        ->assertOk()
        // A segment with no sequence does not appear on a list of sequences,
        // so nothing else on the page can point at it.
        ->assertInertia(fn ($page) => $page
            ->has('uncovered', 1)
            ->where('uncovered.0.id', $bare->id));

    Queue::fake();

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->post(route('campaigns.generate.missing'))
        ->assertRedirect();

    Queue::assertPushed(WriteCampaign::class, 1);
    Queue::assertPushed(fn (WriteCampaign $job): bool => $job->targetProfile->is($bare));
});

it('does not queue a second pass while one is still writing', function () {
    [, $project] = sequencer();

    TargetProfile::factory()->count(2)->create(['project_id' => $project->id]);

    Queue::fake();

    $first = app(WriteMissingCampaigns::class)->handle($project);

    // The tick comes round long before a minute-long write is finished, and
    // without the guard the same segments would be queued on every pass.
    $second = app(WriteMissingCampaigns::class)->handle($project);

    expect($first)->toHaveCount(2)
        ->and($second)->toHaveCount(0);

    Queue::assertPushed(WriteCampaign::class, 2);
});

it('writes nothing without a product portrait to write from', function () {
    [, $project] = sequencer();

    $project->update(['knowledge_base' => null]);
    TargetProfile::factory()->create(['project_id' => $project->id]);

    Queue::fake();

    // Queuing would burn one job per profile to raise the same error every
    // time, and the screen would show a failure that is really a missing step
    // two screens back.
    expect(app(WriteMissingCampaigns::class)->handle($project))->toHaveCount(0);

    Queue::assertNothingPushed();
});

it('writes the missing sequences by itself unless the project is supervised', function () {
    [, $project] = sequencer();

    TargetProfile::factory()->create(['project_id' => $project->id]);
    $project->update(['email_autonomy_level' => AutonomyLevel::Supervised]);

    Queue::fake();

    $this->artisan('eveil:write-missing')->assertSuccessful();

    Queue::assertNothingPushed();

    $project->update(['email_autonomy_level' => AutonomyLevel::SemiAuto]);

    $this->artisan('eveil:write-missing')->assertSuccessful();

    Queue::assertPushed(WriteCampaign::class, 1);
});

it('splits one campaign across two pages, and each carries only its own', function () {
    [$user, $project] = sequencer();

    $campaign = campaignFor($project);

    // The mails and the run are read at different moments. One screen carrying
    // both meant scrolling past the run to reach the editor.
    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('campaigns.show', $campaign))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('campaigns/Show')
            ->has('campaign.steps')
            ->missing('pipeline')
            ->missing('sending')
            ->missing('leads'));

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('campaigns.delivery', $campaign))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('campaigns/Delivery')
            ->has('sending')
            ->has('leads')
            // The steps are the other page's job, and personalising a preview
            // is a model call per lead: neither belongs on a screen about who
            // has been written to.
            ->missing('sample'));
});

it('reminds the team a day later when the first emails have nowhere to go out from', function (bool $hasMailbox, int $reminders) {
    [$user, $project] = sequencer();

    if ($hasMailbox) {
        $project->emailAccounts()->attach(EmailAccount::factory()->create(['organization_id' => $project->organization_id]));
    }

    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);
    $run = AgentRun::create(['project_id' => $project->id, 'agent' => SequenceWriter::slug(), 'status' => AgentRunStatus::Pending]);

    Notification::fake();
    SequenceWriter::fake([writtenSequence()]);

    (new WriteCampaign($project, $profile, $run))->handle(app(GenerateSequence::class), app(CurrentProject::class));

    Notification::assertSentTimes(MailboxMissing::class, $reminders);

    if ($reminders > 0) {
        Notification::assertSentTo($user, MailboxMissing::class, fn (MailboxMissing $notification) => $notification->delay !== null);
    }
})->with([
    'no mailbox' => [false, 1],
    'a mailbox' => [true, 0],
]);

it('drops the mailbox reminder once a mailbox has been connected', function () {
    [$user, $project] = sequencer();
    $reminder = new MailboxMissing($project->id);

    expect($reminder->shouldSend($user, 'mail'))->toBeTrue();

    $project->emailAccounts()->attach(EmailAccount::factory()->create(['organization_id' => $project->organization_id]));

    expect($reminder->shouldSend($user, 'mail'))->toBeFalse();
});

it('writes nothing on the tick for an organization that cannot pay for it', function () {
    [, $project] = sequencer();

    TargetProfile::factory()->create(['project_id' => $project->id]);

    $this->mock(SpendGuardInterface::class, fn ($mock) => $mock->shouldReceive('refusal')->andReturn('No credits left.'));

    Queue::fake();

    $this->artisan('eveil:write-missing')->assertSuccessful();

    // Queuing anyway left one failed run per segment, every hour.
    Queue::assertNothingPushed();
    expect(AgentRun::query()->count())->toBe(0);
});
