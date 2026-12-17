<?php

namespace App\Http\Controllers;

use App\Actions\PreviewSequence;
use App\Ai\Agents\EmailVoiceWriter;
use App\Ai\Agents\SequenceWriter;
use App\Ai\Agents\TargetProfileDeriver;
use App\Ai\Contracts\SpendGuardInterface;
use App\Enums\Channel;
use App\Enums\SocialPlatform;
use App\Http\Resources\AgentRunStatusResource;
use App\Http\Resources\ProjectAnalysisResource;
use App\Http\Resources\ProjectResource;
use App\Http\Resources\TargetProfileResource;
use App\Models\AgentRun;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\DiscoveryRun;
use App\Models\Lead;
use App\Models\Project;
use App\Models\TargetProfile;
use App\Services\Outreach\GoogleMail;
use App\Services\Outreach\MicrosoftMail;
use App\Support\CurrentProject;
use App\Support\LinkedinCredentials;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The first ten minutes, which decide whether anybody comes back.
 *
 * Somebody who has just typed the address of their product should watch it being
 * read, agree with what was understood, and see the search start: not land on a
 * dashboard of zeroes and be left to find four screens in the right order.
 *
 * Each stage is confirmed rather than assumed. The portrait and the segments are
 * what every mail is written from, so a wrong one is worth catching here, before
 * it has been used to write to anybody. What confirmation does is start the next
 * stage: agreeing is the only button, and the queue does the rest.
 */
class OnboardingController extends Controller
{
    public function __construct(private CurrentProject $currentProject) {}

    public function show(SpendGuardInterface $spend, PreviewSequence $preview, LinkedinCredentials $linkedin): Response
    {
        $project = $this->currentProject->getOrFail()->load('latestAnalysis');
        $organization = $this->currentProject->organization();
        $profiles = TargetProfile::query()->orderBy('id')->get();
        $derivation = AgentRun::query()->latestFor(TargetProfileDeriver::slug())->first();
        $campaign = Campaign::query()->with('steps.variants')->oldest('id')->first();

        return Inertia::render('Onboarding', [
            'analysis' => $project->latestAnalysis === null
                ? null
                : ProjectAnalysisResource::make($project->latestAnalysis),
            'knowledgeBase' => $project->knowledge_base,
            'promptInstructions' => $project->prompt_instructions,
            'defaultEmailVoice' => Project::DEFAULT_INSTRUCTIONS,
            'emailVoiceSuggestion' => fn () => $project->emailVoiceSuggestion(),
            'canDraftEmailVoice' => $project->hasProductDescription(),
            'emailVoiceDraftCredits' => fn () => $spend->quote($project, EmailVoiceWriter::slug()),
            // Asked here rather than left for the settings screen: the answers
            // feed the segments derived on the next click, and this is the one
            // moment the user is already watching.
            'openQuestions' => $project->openQuestions(),
            'profiles' => TargetProfileResource::collection($profiles),
            // The same in-flight rule the Targets section uses: a run older than
            // fifteen minutes is not believed, so a worker that never came back
            // cannot spin this screen for ever.
            'deriving' => $derivation?->isInFlight() ?? false,
            // What the waiting screen says about the job itself: still queued
            // (and since when, so a queue nobody works is visible), running,
            // or failed with the reason.
            'derivation' => $derivation === null ? null : AgentRunStatusResource::make($derivation),
            'searches' => DiscoveryRun::query()->count(),
            // What the first search has turned up so far, and the first email
            // written for it: the end of the onboarding shows that mail on a
            // real company before it asks for the mailbox it would leave from.
            'found' => [
                'companies' => Company::query()->count(),
                'contacts' => Lead::query()->contactable()->withSendableEmail()->count(),
            ],
            'campaign' => $campaign?->only(['id', 'name']),
            'writingCampaign' => AgentRun::query()->latestFor(SequenceWriter::slug())->first()?->isInFlight() ?? false,
            // A model call per lead, so only when the screen asks for it by
            // name, never on a visit or one of the polls.
            'sample' => Inertia::optional(fn () => $campaign === null ? null : $preview->handle($campaign)),
            // Offered beside the channels when LinkedIn is on: without an
            // account the weekly posts are written and never leave the queue.
            'canConnectGoogle' => app(GoogleMail::class)->app() !== null,
            'microsoftApprovalUrl' => app(MicrosoftMail::class)->adminConsentUrl(),
            'linkedin' => [
                'available' => $linkedin->isConfigured(),
                'connected' => $project->socialAccounts()->where('platform', SocialPlatform::Linkedin)->exists(),
            ],
            'channels' => Channel::forProject($project),
            // The mailbox step connects one here instead of sending somebody
            // to the settings screen, and that form asks which of the
            // organization's projects may send through the address.
            // `setRelation` rather than `with('organization')`: every row is
            // already this same, already-loaded organization.
            'projects' => ProjectResource::collection(
                $organization->projects()->orderBy('name')->get()->each->setRelation('organization', $organization)
            ),
        ]);
    }
}
