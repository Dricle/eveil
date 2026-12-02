<?php

use App\Ai\Tools\AddCompanyNote;
use App\Ai\Tools\AddLeadNote;
use App\Ai\Tools\CreateSequence;
use App\Ai\Tools\CreateTargetProfile;
use App\Ai\Tools\DeleteAllCompanies;
use App\Ai\Tools\DeleteAllLeads;
use App\Ai\Tools\DeleteCompanyNote;
use App\Ai\Tools\DeleteLeadNote;
use App\Ai\Tools\DeleteTargetProfile;
use App\Ai\Tools\FindFeatureGaps;
use App\Ai\Tools\FindNewTargetProfiles;
use App\Ai\Tools\GetCampaign;
use App\Ai\Tools\GetCompany;
use App\Ai\Tools\GetContact;
use App\Ai\Tools\GetDiscoveryRunStatus;
use App\Ai\Tools\GetKnowledgeBase;
use App\Ai\Tools\GetTargetProfile;
use App\Ai\Tools\ListCampaigns;
use App\Ai\Tools\ListCompanies;
use App\Ai\Tools\ListTargetProfiles;
use App\Ai\Tools\RefreshAcquisitionIdeas;
use App\Ai\Tools\StartDiscovery;
use App\Ai\Tools\UpdateKnowledgeBase;
use App\Ai\Tools\UpdateSequence;
use App\Ai\Tools\UpdateTargetProfile;
use App\Enums\AgentRunStatus;
use App\Enums\CampaignStatus;
use App\Enums\DiscoveryRunStatus;
use App\Enums\TargetProfileSource;
use App\Enums\TargetProfileType;
use App\Jobs\DeriveTargets;
use App\Jobs\Discovery\PlanDiscovery;
use App\Jobs\FindFeatureGaps as FindFeatureGapsJob;
use App\Jobs\RefreshAcquisitionIdeas as RefreshAcquisitionIdeasJob;
use App\Models\AgentRun;
use App\Models\Campaign;
use App\Models\CampaignStep;
use App\Models\Company;
use App\Models\CompanyNote;
use App\Models\CompanyTargetEvaluation;
use App\Models\DiscoveryRun;
use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\Project;
use App\Models\TargetProfile;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;

/**
 * Every Evie tool is a thin adapter into an existing action or a scoped read
 * - never its own business logic. Verified by real effect (a real row
 * created/found), matching how this repo tests its other tools (RepliesTest),
 * not by mocking the action away.
 */
it('lists a project\'s own target profiles only', function () {
    $project = Project::factory()->create();
    $other = Project::factory()->create();

    TargetProfile::factory()->create(['project_id' => $project->id, 'name' => 'Mine']);
    TargetProfile::factory()->create(['project_id' => $other->id, 'name' => 'Not mine']);

    $result = (new ListTargetProfiles($project))->handle(new Request);

    expect($result)->toContain('Mine')->not->toContain('Not mine');
});

it('lists a project\'s own contactable companies only', function () {
    $project = Project::factory()->create();
    $other = Project::factory()->create();

    Company::factory()->create(['project_id' => $project->id, 'name' => 'Mine Co']);
    Company::factory()->create(['project_id' => $other->id, 'name' => 'Not Mine Co']);

    $result = (new ListCompanies($project))->handle(new Request);

    expect($result)->toContain('Mine Co')->not->toContain('Not Mine Co');
});

it('reports the discovery run status by target profile', function () {
    $project = Project::factory()->create();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);

    DiscoveryRun::factory()->create([
        'project_id' => $project->id,
        'target_profile_id' => $profile->id,
        'status' => DiscoveryRunStatus::Running,
        'candidates_found' => 7,
    ]);

    $result = (new GetDiscoveryRunStatus($project))->handle(new Request(['target_profile_id' => $profile->id]));

    expect($result)->toContain('"running"')->toContain('"candidates_found":7');
});

it('says so when nothing has been searched yet', function () {
    $project = Project::factory()->create();

    expect((new GetDiscoveryRunStatus($project))->handle(new Request))
        ->toBe('No discovery run has been started yet.');
});

it('delegates start_discovery to RunDiscovery::handle, never its own logic', function () {
    Queue::fake([PlanDiscovery::class]);

    $project = Project::factory()->create();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id, 'name' => 'Dental clinics']);

    $result = (new StartDiscovery($project))->handle(new Request(['target_profile_id' => $profile->id]));

    $run = DiscoveryRun::sole();

    expect($run->project_id)->toBe($project->id)
        ->and($run->target_profile_id)->toBe($profile->id)
        ->and($run->status)->toBe(DiscoveryRunStatus::Planning)
        ->and($result)->toContain((string) $run->id)
        ->and($result)->toContain('Dental clinics');

    Queue::assertPushed(PlanDiscovery::class);
});

it('lets the user steer one start_discovery run without touching the profile', function () {
    Queue::fake([PlanDiscovery::class]);

    $project = Project::factory()->create();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id, 'name' => 'Dental clinics']);

    (new StartDiscovery($project))->handle(new Request([
        'target_profile_id' => $profile->id,
        'guidance' => 'Focus on wholesalers rather than end clinics.',
    ]));

    expect(DiscoveryRun::sole()->guidance)->toBe('Focus on wholesalers rather than end clinics.')
        // The profile row itself was never written to: guidance is a
        // one-run request, not a standing edit.
        ->and($profile->fresh()->updated_at->eq($profile->updated_at))->toBeTrue();
});

it('refuses start_discovery for a target profile from another project', function () {
    $project = Project::factory()->create();
    $foreignProfile = TargetProfile::factory()->create();

    $result = (new StartDiscovery($project))->handle(new Request(['target_profile_id' => $foreignProfile->id]));

    expect($result)->toContain('No target profile with that id')
        ->and(DiscoveryRun::query()->count())->toBe(0);
});

it('delegates create_sequence to StoreSequence::handle - Evie\'s own arguments ARE the content, no writer agent involved', function () {
    $project = Project::factory()->create();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);

    $result = (new CreateSequence($project))->handle(new Request([
        'target_profile_id' => $profile->id,
        'name' => 'Widget outreach',
        'steps' => [
            ['type' => 'email', 'delay_hours' => 0, 'subject' => 'hi', 'body' => 'hello', 'intent' => 'open'],
        ],
    ]));

    expect($result)->toContain('Widget outreach')
        ->and(Campaign::sole())
        ->name->toBe('Widget outreach')
        ->target_profile_id->toBe($profile->id);
});

it('refuses create_sequence for a target profile from another project', function () {
    $project = Project::factory()->create();
    $foreignProfile = TargetProfile::factory()->create();

    $result = (new CreateSequence($project))->handle(new Request([
        'target_profile_id' => $foreignProfile->id,
        'name' => 'Widget outreach',
        'steps' => [
            ['type' => 'email', 'delay_hours' => 0, 'subject' => 'hi', 'body' => 'hello', 'intent' => 'open'],
        ],
    ]));

    expect($result)->toContain('No target profile with that id')
        ->and(Campaign::query()->count())->toBe(0);
});

it('surfaces an empty-steps error as a plain string, not an exception', function () {
    $project = Project::factory()->create();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id]);

    $result = (new CreateSequence($project))->handle(new Request([
        'target_profile_id' => $profile->id,
        'name' => 'Widget outreach',
        'steps' => [],
    ]));

    expect($result)->toContain('at least one step');
});

it('lists a project\'s own campaigns only', function () {
    $project = Project::factory()->create();
    $other = Project::factory()->create();

    Campaign::factory()->create(['project_id' => $project->id, 'name' => 'Mine']);
    Campaign::factory()->create(['project_id' => $other->id, 'name' => 'Not mine']);

    $result = (new ListCampaigns($project))->handle(new Request);

    expect($result)->toContain('Mine')->not->toContain('Not mine');
});

it('delegates update_sequence to UpdateSequence::handle, replacing the campaign\'s steps', function () {
    $project = Project::factory()->create();
    $campaign = Campaign::factory()->create(['project_id' => $project->id, 'name' => 'Old name']);
    CampaignStep::factory()->create(['campaign_id' => $campaign->id]);

    $result = (new UpdateSequence($project))->handle(new Request([
        'campaign_id' => $campaign->id,
        'name' => 'New name',
        'steps' => [
            ['type' => 'email', 'delay_hours' => 0, 'subject' => 'hi again', 'body' => 'hello again', 'intent' => 'follow up'],
        ],
    ]));

    expect($result)->toContain('New name')
        ->and($campaign->refresh())
        ->name->toBe('New name');

    expect($campaign->steps()->count())->toBe(1)
        ->and($campaign->steps()->first()->variants()->sole()->subject)->toBe('hi again');
});

it('refuses update_sequence on an archived campaign', function () {
    $project = Project::factory()->create();
    $campaign = Campaign::factory()->create(['project_id' => $project->id, 'status' => CampaignStatus::Archived]);
    CampaignStep::factory()->create(['campaign_id' => $campaign->id]);

    $result = (new UpdateSequence($project))->handle(new Request([
        'campaign_id' => $campaign->id,
        'steps' => [
            ['type' => 'email', 'delay_hours' => 0, 'subject' => 'hi', 'body' => 'hello', 'intent' => 'open'],
        ],
    ]));

    expect($result)->toContain('can no longer be edited')
        ->and($campaign->steps()->count())->toBe(1);
});

it('edits an active campaign in place, keeping step and variant ids', function () {
    $project = Project::factory()->create();
    $campaign = Campaign::factory()->create(['project_id' => $project->id, 'status' => CampaignStatus::Active]);

    (new UpdateSequence($project))->handle(new Request([
        'campaign_id' => $campaign->id,
        'steps' => [['type' => 'email', 'delay_hours' => 0, 'subject' => 'one', 'body' => 'first', 'intent' => 'open']],
    ]));
    $stepId = $campaign->steps()->sole()->id;
    $variantId = $campaign->steps()->sole()->variants()->sole()->id;

    (new UpdateSequence($project))->handle(new Request([
        'campaign_id' => $campaign->id,
        'steps' => [
            ['type' => 'email', 'delay_hours' => 0, 'subject' => 'two', 'body' => 'second', 'intent' => 'open'],
            ['type' => 'wait', 'delay_hours' => 48, 'subject' => '', 'body' => '', 'intent' => 'pause'],
        ],
    ]));

    $first = $campaign->steps()->orderBy('position')->first();
    expect($campaign->steps()->count())->toBe(2)
        ->and($first->id)->toBe($stepId)
        ->and($first->variants()->sole()->id)->toBe($variantId)
        ->and($first->variants()->sole()->subject)->toBe('two');
});

it('rewrites a paused campaign in place: shrinks, retypes and updates waits', function () {
    $project = Project::factory()->create();
    $campaign = Campaign::factory()->create(['project_id' => $project->id, 'status' => CampaignStatus::Paused]);
    $email = ['type' => 'email', 'delay_hours' => 0, 'subject' => 's', 'body' => 'b', 'intent' => 'i'];
    $wait = fn (int $hours) => ['type' => 'wait', 'delay_hours' => $hours, 'subject' => '', 'body' => '', 'intent' => 'w'];
    $run = fn (array $steps) => (new UpdateSequence($project))->handle(new Request(['campaign_id' => $campaign->id, 'steps' => $steps]));

    $run([$email, $wait(24), $email]);
    $waitId = $campaign->steps()->where('position', 2)->value('id');

    $run([$email, $wait(72)]);
    expect($campaign->steps()->count())->toBe(2)
        ->and($campaign->steps()->where('position', 2)->value('id'))->toBe($waitId)
        ->and($campaign->steps()->where('position', 2)->value('delay_hours'))->toBe(72);

    $run([$email, $email]);
    $retyped = $campaign->steps()->where('position', 2)->first();
    expect($retyped->id)->not->toBe($waitId)
        ->and($retyped->variants()->count())->toBe(1);
});

it('refuses update_sequence for a campaign from another project', function () {
    $project = Project::factory()->create();
    $foreignCampaign = Campaign::factory()->create();

    $result = (new UpdateSequence($project))->handle(new Request([
        'campaign_id' => $foreignCampaign->id,
        'steps' => [
            ['type' => 'email', 'delay_hours' => 0, 'subject' => 'hi', 'body' => 'hello', 'intent' => 'open'],
        ],
    ]));

    expect($result)->toContain('No campaign with that id');
});

it('reads a campaign\'s full content: subject, body and timing per step', function () {
    $project = Project::factory()->create();
    $campaign = Campaign::factory()->create(['project_id' => $project->id, 'name' => 'Pizzeria outreach']);

    $emailStep = CampaignStep::factory()->create([
        'campaign_id' => $campaign->id,
        'position' => 1,
        'type' => 'email',
        'delay_hours' => null,
        'config' => ['intent' => 'open with a compliment on their menu'],
    ]);
    $emailStep->variants()->create(['subject' => 'quick question about your menu', 'body' => "Hi there,\n\nI noticed...", 'weight' => 1]);

    $waitStep = CampaignStep::factory()->create([
        'campaign_id' => $campaign->id,
        'position' => 2,
        'type' => 'wait',
        'delay_hours' => 72,
        'config' => ['intent' => 'give them time to reply'],
    ]);

    $result = json_decode((new GetCampaign($project))->handle(new Request(['campaign_id' => $campaign->id])), true);

    expect($result['name'])->toBe('Pizzeria outreach')
        ->and($result['steps'])->toHaveCount(2)
        ->and($result['steps'][0])->toMatchArray([
            'position' => 1,
            'type' => 'email',
            'intent' => 'open with a compliment on their menu',
            'subject' => 'quick question about your menu',
        ])
        ->and($result['steps'][0]['body'])->toContain('I noticed')
        ->and($result['steps'][1])->toMatchArray([
            'position' => 2,
            'type' => 'wait',
            'delay_hours' => 72,
            'intent' => 'give them time to reply',
        ])
        ->and($result['steps'][1])->not->toHaveKey('subject');
});

it('refuses get_campaign for a campaign from another project', function () {
    $project = Project::factory()->create();
    $foreignCampaign = Campaign::factory()->create();

    $result = (new GetCampaign($project))->handle(new Request(['campaign_id' => $foreignCampaign->id]));

    expect($result)->toContain('No campaign with that id');
});

it('reads a company\'s full detail: contacts, evaluations, and its own timeline', function () {
    $project = Project::factory()->create();
    $company = Company::factory()->create(['project_id' => $project->id, 'name' => 'Acme']);
    $profile = TargetProfile::factory()->create(['project_id' => $project->id, 'name' => 'SaaS']);

    CompanyTargetEvaluation::factory()->create([
        'company_id' => $company->id,
        'target_profile_id' => $profile->id,
        'fit_score' => 80,
        'fit_reason' => 'Uses the tool we replace',
    ]);
    $lead = Lead::factory()->create(['project_id' => $project->id, 'company_id' => $company->id, 'first_name' => 'Sofia']);
    CompanyNote::factory()->create(['company_id' => $company->id, 'body' => 'Called them Tuesday']);

    $result = json_decode((new GetCompany($project))->handle(new Request(['company_id' => $company->id])), true);

    expect($result['name'])->toBe('Acme')
        ->and($result['evaluations'][0])->toMatchArray([
            'profile' => 'SaaS',
            'fit_score' => 80,
            'fit_reason' => 'Uses the tool we replace',
        ])
        ->and($result['contacts'][0]['id'])->toBe($lead->id)
        ->and($result['contacts'][0]['name'])->toContain('Sofia')
        ->and($result['notes'][0]['body'])->toBe('Called them Tuesday');
});

it('refuses get_company for a company from another project', function () {
    $project = Project::factory()->create();
    $foreign = Company::factory()->create();

    $result = (new GetCompany($project))->handle(new Request(['company_id' => $foreign->id]));

    expect($result)->toContain('No company with that id');
});

it('reads a contact\'s detail and their own timeline', function () {
    $project = Project::factory()->create();
    $company = Company::factory()->create(['project_id' => $project->id, 'name' => 'Acme']);
    $lead = Lead::factory()->create([
        'project_id' => $project->id,
        'company_id' => $company->id,
        'first_name' => 'Sofia',
        'last_name' => 'Renard',
    ]);
    LeadNote::factory()->create(['lead_id' => $lead->id, 'body' => 'Interested in a demo']);

    $result = json_decode((new GetContact($project))->handle(new Request(['lead_id' => $lead->id])), true);

    expect($result['name'])->toBe('Sofia Renard')
        ->and($result['company'])->toBe('Acme')
        ->and($result['notes'][0]['body'])->toBe('Interested in a demo');
});

it('refuses get_contact for a lead from another project', function () {
    $project = Project::factory()->create();
    $foreign = Lead::factory()->create();

    $result = (new GetContact($project))->handle(new Request(['lead_id' => $foreign->id]));

    expect($result)->toContain('No contact with that id');
});

it('adds and deletes a note on a contact\'s timeline', function () {
    $project = Project::factory()->create();
    $lead = Lead::factory()->create(['project_id' => $project->id]);

    $result = (new AddLeadNote($project))->handle(new Request([
        'lead_id' => $lead->id,
        'body' => 'Called today, booked a demo for the 20th.',
    ]));

    $note = LeadNote::sole();

    expect($note->lead_id)->toBe($lead->id)
        ->and($note->body)->toBe('Called today, booked a demo for the 20th.')
        ->and($result)->toContain((string) $note->id);

    $deleteResult = (new DeleteLeadNote($project))->handle(new Request([
        'lead_id' => $lead->id,
        'note_id' => $note->id,
    ]));

    expect($deleteResult)->toBe('Note deleted.')
        ->and(LeadNote::query()->count())->toBe(0);
});

it('refuses add_lead_note and delete_lead_note for a contact from another project', function () {
    $project = Project::factory()->create();
    $foreign = Lead::factory()->create();
    $note = LeadNote::factory()->create(['lead_id' => $foreign->id]);

    $addResult = (new AddLeadNote($project))->handle(new Request(['lead_id' => $foreign->id, 'body' => 'Sneaky.']));
    $deleteResult = (new DeleteLeadNote($project))->handle(new Request(['lead_id' => $foreign->id, 'note_id' => $note->id]));

    expect($addResult)->toContain('No contact with that id')
        ->and($deleteResult)->toContain('No contact with that id')
        ->and(LeadNote::query()->count())->toBe(1);
});

it('adds and deletes a note on a company\'s own timeline', function () {
    $project = Project::factory()->create();
    $company = Company::factory()->create(['project_id' => $project->id]);

    $result = (new AddCompanyNote($project))->handle(new Request([
        'company_id' => $company->id,
        'body' => 'Spoke to their ops manager.',
    ]));

    $note = CompanyNote::sole();

    expect($note->company_id)->toBe($company->id)
        ->and($result)->toContain((string) $note->id);

    $deleteResult = (new DeleteCompanyNote($project))->handle(new Request([
        'company_id' => $company->id,
        'note_id' => $note->id,
    ]));

    expect($deleteResult)->toBe('Note deleted.')
        ->and(CompanyNote::query()->count())->toBe(0);
});

it('refuses add_company_note and delete_company_note for a company from another project', function () {
    $project = Project::factory()->create();
    $foreign = Company::factory()->create();
    $note = CompanyNote::factory()->create(['company_id' => $foreign->id]);

    $addResult = (new AddCompanyNote($project))->handle(new Request(['company_id' => $foreign->id, 'body' => 'Sneaky.']));
    $deleteResult = (new DeleteCompanyNote($project))->handle(new Request(['company_id' => $foreign->id, 'note_id' => $note->id]));

    expect($addResult)->toContain('No company with that id')
        ->and($deleteResult)->toContain('No company with that id')
        ->and(CompanyNote::query()->count())->toBe(1);
});

it('reads the knowledge base and its open questions', function () {
    $project = Project::factory()->create([
        'knowledge_base' => [
            'what_it_does' => 'Routes vans.',
            'key_features' => ['Route planning'],
            'gaps' => [['key' => 'pricing', 'question' => 'How is it priced?', 'answer' => null]],
        ],
    ]);

    $result = (new GetKnowledgeBase($project))->handle(new Request);

    expect($result)->toContain('Routes vans.')
        ->toContain('Route planning')
        ->toContain('How is it priced?');
});

it('says there is no knowledge base yet rather than an empty one', function () {
    $project = Project::factory()->create(['knowledge_base' => null]);

    $result = (new GetKnowledgeBase($project))->handle(new Request);

    expect($result)->toBe('This project has no knowledge base yet.');
});

it('updates only the knowledge base fields given, and marks it hand-edited', function () {
    $project = Project::factory()->create([
        'knowledge_base' => ['what_it_does' => 'Routes vans.', 'positioning' => 'Cheaper than a fleet manager.'],
        'knowledge_base_edited_by_user' => false,
    ]);

    $result = (new UpdateKnowledgeBase($project))->handle(new Request([
        'key_features' => ['Route planning', 'Live tracking'],
    ]));

    $project->refresh();

    expect($result)->toBe('Knowledge base updated.')
        // Untouched fields survive the merge.
        ->and($project->knowledge_base['positioning'])->toBe('Cheaper than a fleet manager.')
        ->and($project->knowledge_base['key_features'])->toBe(['Route planning', 'Live tracking'])
        ->and($project->knowledge_base_edited_by_user)->toBeTrue();
});

it('refuses to update the knowledge base with nothing to change', function () {
    $project = Project::factory()->create(['knowledge_base' => ['what_it_does' => 'Routes vans.']]);

    $result = (new UpdateKnowledgeBase($project))->handle(new Request);

    expect($result)->toBe('Nothing to update: give at least one field.')
        ->and($project->fresh()->knowledge_base_edited_by_user)->toBeFalse();
});

it('starts a target profile derivation that keeps the profiles already there', function () {
    Queue::fake();

    $project = Project::factory()->create(['knowledge_base' => ['what_it_does' => 'Routes vans.']]);

    $result = (new FindNewTargetProfiles($project))->handle(new Request);

    Queue::assertPushed(DeriveTargets::class, fn (DeriveTargets $job): bool => $job->project->is($project)
        && $job->replace === false);

    $run = AgentRun::query()->withoutGlobalScopes()->sole();

    expect($run->status)->toBe(AgentRunStatus::Pending)
        ->and($result)->toContain('Existing profiles are kept');
});

it('starts a targeted re-read for acquisition ideas', function () {
    Queue::fake();

    $project = Project::factory()->create(['knowledge_base' => ['what_it_does' => 'Routes vans.']]);

    $result = (new RefreshAcquisitionIdeas($project))->handle(new Request);

    Queue::assertPushed(RefreshAcquisitionIdeasJob::class, fn (RefreshAcquisitionIdeasJob $job): bool => $job->project->is($project));

    $run = AgentRun::query()->withoutGlobalScopes()->sole();

    expect($run->status)->toBe(AgentRunStatus::Pending)
        ->and($result)->toContain('re-reading the site');
});

it('starts reading competitor sites for missing features', function () {
    Queue::fake();

    $project = Project::factory()->create(['knowledge_base' => ['competitors' => ['RouteCo']]]);

    (new FindFeatureGaps($project))->handle(new Request);

    Queue::assertPushed(FindFeatureGapsJob::class, fn (FindFeatureGapsJob $job): bool => $job->project->is($project));

    expect(AgentRun::query()->withoutGlobalScopes()->sole()->status)->toBe(AgentRunStatus::Pending);
});

it('refuses to look for feature gaps when no competitor is named', function () {
    Queue::fake();

    $result = (new FindFeatureGaps(Project::factory()->create(['knowledge_base' => []])))->handle(new Request);

    Queue::assertNothingPushed();

    expect($result)->toContain('no competitors');
});

it('reads one target profile\'s full criteria', function () {
    $project = Project::factory()->create();
    $profile = TargetProfile::factory()->create([
        'project_id' => $project->id,
        'name' => 'Dental clinics',
        'criteria' => ['sectors' => ['dental'], 'geography' => ['BE']],
    ]);

    $result = (new GetTargetProfile($project))->handle(new Request(['target_profile_id' => $profile->id]));

    expect($result)->toContain('Dental clinics')->toContain('dental')->toContain('BE');
});

it('refuses get_target_profile for a profile from another project', function () {
    $project = Project::factory()->create();
    $foreign = TargetProfile::factory()->create();

    $result = (new GetTargetProfile($project))->handle(new Request(['target_profile_id' => $foreign->id]));

    expect($result)->toContain('No target profile with that id');
});

it('creates a target profile by hand, active by default', function () {
    $project = Project::factory()->create();

    $result = (new CreateTargetProfile($project))->handle(new Request([
        'name' => 'Dental clinics',
        'type' => 'customer',
        'sectors' => ['dental'],
        'geography' => ['BE'],
    ]));

    $profile = TargetProfile::sole();

    expect($profile->project_id)->toBe($project->id)
        ->and($profile->name)->toBe('Dental clinics')
        ->and($profile->type)->toBe(TargetProfileType::Customer)
        ->and($profile->is_active)->toBeTrue()
        ->and($profile->source)->toBe(TargetProfileSource::Human)
        ->and($profile->criteria)->toBe(['sectors' => ['dental'], 'geography' => ['BE']])
        ->and($result)->toContain((string) $profile->id);
});

it('creates a target profile inactive when asked', function () {
    $project = Project::factory()->create();

    (new CreateTargetProfile($project))->handle(new Request([
        'name' => 'Dental clinics',
        'type' => 'partner',
        'is_active' => false,
    ]));

    expect(TargetProfile::sole()->is_active)->toBeFalse();
});

it('updates only the target profile fields given, replaces a list field, and marks it human-owned', function () {
    $project = Project::factory()->create();
    $profile = TargetProfile::factory()->create([
        'project_id' => $project->id,
        'name' => 'Dental clinics',
        'source' => TargetProfileSource::Agent,
        'criteria' => ['sectors' => ['dental'], 'geography' => ['BE'], 'rationale' => 'Existing rationale.'],
    ]);

    $result = (new UpdateTargetProfile($project))->handle(new Request([
        'target_profile_id' => $profile->id,
        'geography' => ['BE', 'NL'],
    ]));

    $profile->refresh();

    expect($result)->toContain('Dental clinics')
        ->and($profile->criteria['geography'])->toBe(['BE', 'NL'])
        // Untouched criteria fields survive the merge.
        ->and($profile->criteria['sectors'])->toBe(['dental'])
        ->and($profile->criteria['rationale'])->toBe('Existing rationale.')
        ->and($profile->source)->toBe(TargetProfileSource::Human);
});

it('refuses update_target_profile for a profile from another project', function () {
    $project = Project::factory()->create();
    $foreign = TargetProfile::factory()->create();

    $result = (new UpdateTargetProfile($project))->handle(new Request(['target_profile_id' => $foreign->id, 'name' => 'Sneaky']));

    expect($result)->toContain('No target profile with that id')
        ->and($foreign->fresh()->name)->not->toBe('Sneaky');
});

it('deletes a target profile', function () {
    $project = Project::factory()->create();
    $profile = TargetProfile::factory()->create(['project_id' => $project->id, 'name' => 'Dental clinics']);

    $result = (new DeleteTargetProfile($project))->handle(new Request(['target_profile_id' => $profile->id]));

    expect($result)->toBe('Target profile "Dental clinics" deleted.')
        ->and(TargetProfile::query()->count())->toBe(0);
});

it('refuses delete_target_profile for a profile from another project', function () {
    $project = Project::factory()->create();
    $foreign = TargetProfile::factory()->create();

    $result = (new DeleteTargetProfile($project))->handle(new Request(['target_profile_id' => $foreign->id]));

    expect($result)->toContain('No target profile with that id')
        ->and(TargetProfile::query()->count())->toBe(1);
});

it('deletes every company for the project, scoped away from another project, leaving leads untouched', function () {
    $project = Project::factory()->create();
    $company = Company::factory()->create(['project_id' => $project->id]);
    CompanyTargetEvaluation::factory()->create(['company_id' => $company->id]);
    $lead = Lead::factory()->create(['project_id' => $project->id, 'company_id' => $company->id]);
    $foreign = Company::factory()->create();

    $result = (new DeleteAllCompanies($project))->handle(new Request);

    expect($result)->toBe('Deleted 1 company.')
        ->and(Company::query()->where('project_id', $project->id)->count())->toBe(0)
        ->and(CompanyTargetEvaluation::query()->count())->toBe(0)
        ->and($lead->fresh()->company_id)->toBeNull()
        ->and(Company::query()->whereKey($foreign->id)->exists())->toBeTrue();
});

it('deletes every lead for the project, scoped away from another project, leaving companies untouched', function () {
    $project = Project::factory()->create();
    $company = Company::factory()->create(['project_id' => $project->id]);
    $lead = Lead::factory()->create(['project_id' => $project->id, 'company_id' => $company->id]);
    LeadNote::factory()->create(['lead_id' => $lead->id]);
    $foreign = Lead::factory()->create();

    $result = (new DeleteAllLeads($project))->handle(new Request);

    expect($result)->toBe('Deleted 1 lead.')
        ->and(Lead::query()->where('project_id', $project->id)->count())->toBe(0)
        ->and(LeadNote::query()->count())->toBe(0)
        ->and(Company::query()->whereKey($company->id)->exists())->toBeTrue()
        ->and(Lead::query()->whereKey($foreign->id)->exists())->toBeTrue();
});
