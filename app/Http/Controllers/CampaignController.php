<?php

namespace App\Http\Controllers;

use App\Actions\DescribeCampaignSending;
use App\Actions\DispatchDueSends;
use App\Actions\PreviewSequence;
use App\Actions\WriteMissingCampaigns;
use App\Ai\Agents\OutreachStrategist;
use App\Ai\Agents\SequenceWriter;
use App\Ai\Agents\VariantWriter;
use App\Cloud\Models\CreditPrice;
use App\Enums\AdDecisionStatus;
use App\Enums\AgentRunStatus;
use App\Enums\MessageDirection;
use App\Enums\ReplyClassification;
use App\Http\Requests\CampaignRequest;
use App\Http\Resources\CampaignLeadResource;
use App\Http\Resources\CampaignResource;
use App\Http\Resources\OutreachDecisionResource;
use App\Http\Resources\TargetProfileResource;
use App\Http\Resources\TargetProfileSummaryResource;
use App\Models\AgentRun;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\Lead;
use App\Models\Message;
use App\Models\OutreachDecision;
use App\Models\TargetProfile;
use App\Support\CurrentProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The sequences this project sends, and the editor for one of them.
 *
 * Ids are looked up here rather than type-hinted into the action: route model
 * binding resolves in the `web` group, before the middleware that sets the
 * current project, so a bound model would be fetched while the scope is still
 * inert and any id in the table would resolve.
 */
class CampaignController extends Controller
{
    public function __construct(
        private CurrentProject $currentProject,
    ) {}

    public function index(WriteMissingCampaigns $missing): Response
    {
        $writing = AgentRun::query()->latestFor(SequenceWriter::slug())->first();

        return Inertia::render('campaigns/Index', [
            'campaigns' => CampaignResource::collection(
                Campaign::query()
                    ->with('targetProfile')
                    ->withDeliveryCounts()
                    ->latest('id')
                    ->get()
            ),
            // Writing three mails on the expensive model takes a minute or two,
            // so the list has to be able to say that something is on its way
            // rather than look like the button did nothing.
            'writing' => $writing?->isInFlight() ?? false,
            'writingError' => $writing?->status === AgentRunStatus::Failed ? $writing->error : null,
            'profiles' => TargetProfileResource::collection(
                TargetProfile::query()->where('is_active', true)->orderBy('id')->get()
            ),
            // What is missing never appears on a list of what exists: a segment
            // with no sequence is one the searches keep filling with companies
            // nobody will ever be written to.
            'uncovered' => TargetProfileSummaryResource::collection($missing->missing()),
            // What Eveil changed on its own, and what waits for a yes: the
            // waiting ones first.
            'decisions' => OutreachDecisionResource::collection(
                OutreachDecision::query()
                    ->with(['targetProfile', 'campaign'])
                    ->orderByRaw('case when status = ? then 0 else 1 end', [AdDecisionStatus::Proposed->value])
                    ->latest('id')
                    ->limit(10)
                    ->get()
            ),
            // The same facts the dashboard shows, narrowed to what belongs on a
            // list of sequences: sends counted from `messages` rather than
            // campaign state, because a mail that left is a fact and a status
            // is a summary.
            'stats' => [
                'sent_this_week' => Message::query()->whereHas('lead')
                    ->where('direction', MessageDirection::Outbound)
                    ->whereNotNull('sent_at')
                    ->where('sent_at', '>=', now()->startOfWeek())
                    ->count(),
                'replies' => Message::query()->whereHas('lead')
                    ->where('direction', MessageDirection::Inbound)
                    ->count(),
                'positive' => Message::query()->whereHas('lead')
                    ->where('direction', MessageDirection::Inbound)
                    ->where('classification', ReplyClassification::Interested)
                    ->count(),
                'awaiting' => CampaignLead::query()->whereHas('campaign')
                    ->where('pause_reason', 'awaiting_human')
                    ->count(),
            ],
            // Where the people who answer come from: an import, or which
            // discovery source found their company. Counted per person
            // written to, so the rates compare; an out-of-office is no reply.
            'bySource' => Lead::query()
                ->whereHas('messages', fn ($messages) => $messages->where('direction', MessageDirection::Outbound)->whereNotNull('sent_at'))
                ->selectRaw("coalesce(source, 'unknown') as source, count(*) as contacted")
                ->selectRaw('count(*) filter (where exists (select 1 from messages where messages.lead_id = leads.id and direction = ? and coalesce(classification, \'\') != ?)) as replied', [MessageDirection::Inbound->value, ReplyClassification::AutoReply->value])
                ->selectRaw('count(*) filter (where exists (select 1 from messages where messages.lead_id = leads.id and direction = ? and classification = ?)) as interested', [MessageDirection::Inbound->value, ReplyClassification::Interested->value])
                ->groupByRaw("coalesce(source, 'unknown')")
                ->orderByDesc('contacted')
                ->get()
                ->map(fn (Lead $row): array => [
                    'source' => $row->source,
                    'contacted' => (int) $row->getAttribute('contacted'),
                    'replied' => (int) $row->getAttribute('replied'),
                    'interested' => (int) $row->getAttribute('interested'),
                ]),
            // `eveil:enrol-due` skips a supervised project on purpose: the
            // manual "add people now" button only earns a place on the page
            // for that one autonomy level, everyone else already gets it for
            // free on the tick.
            'autonomyLevel' => $this->currentProject->getOrFail()->email_autonomy_level,
            'reviewFrequency' => $this->currentProject->getOrFail()->outreach_review_frequency->value,
            'reviewCredits' => config('eveil.edition') === 'cloud' ? CreditPrice::current(OutreachStrategist::slug()) : null,
        ]);
    }

    /**
     * An empty draft, for somebody who would rather write the whole thing
     * themselves. The generated route is the main path; this is the escape
     * hatch, and it exists so the editor is never unreachable without a model.
     */
    public function store(CampaignRequest $request): RedirectResponse
    {
        $campaign = Campaign::create([
            'project_id' => $this->currentProject->getOrFail()->id,
            ...$request->validated(),
        ]);

        return to_route('campaigns.show', $campaign);
    }

    /**
     * The mails themselves. What is happening to the people in the sequence is
     * a page of its own: they are read at different moments, and one screen
     * carrying both meant scrolling past the run to reach the editor.
     *
     * The preview is an optional prop: personalising a mail is a model call per
     * lead, so it runs only when the page asks for it by name, never on an
     * ordinary visit or a refresh.
     */
    public function show(Request $request, PreviewSequence $preview, int $campaign): Response
    {
        $campaign = Campaign::query()
            ->with(['targetProfile', 'steps.variants'])
            ->findOrFail($campaign);

        // Which run last asked the agent for a second wording, if any is
        // still coming: the same "is it still writing" a screen asks about
        // sequence generation, one level down.
        $writingVariant = AgentRun::query()->latestFor(VariantWriter::slug())->first();

        return Inertia::render('campaigns/Show', [
            'campaign' => CampaignResource::make($campaign),
            'sample' => Inertia::optional(fn () => $this->currentProject->run(
                $campaign->project,
                fn () => $preview->handle($campaign, $request->integer('preview_step')),
            )),
            'writingVariant' => $writingVariant?->isInFlight() ?? false,
            'writingVariantError' => $writingVariant?->status === AgentRunStatus::Failed ? $writingVariant->error : null,
        ]);
    }

    /**
     * Who is in the sequence, where they have got to, and when the next mail
     * actually leaves.
     */
    public function delivery(DispatchDueSends $dispatcher, DescribeCampaignSending $sending, int $campaign): Response
    {
        $campaign = Campaign::query()->with('targetProfile')->findOrFail($campaign);

        return Inertia::render('campaigns/Delivery', [
            'campaign' => CampaignResource::make($campaign),
            // Where the people in THIS sequence have got to. The dashboard shows
            // the project's whole funnel; this is the one campaign's, which is
            // what somebody looking at a sequence wants to know.
            'pipeline' => $campaign->campaignLeads()
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            // When the next mail is owed, and what is standing in its way. An
            // active campaign that has sent nothing for an hour is the normal
            // case, not a bug, and the screen has to be able to say so.
            'sending' => $sending->handle($campaign, $dispatcher),
            // The ones with something owed first, then the rest by how recently
            // anything moved. Capped at 50: enough to read a run at a glance,
            // and the whole list belongs on Contacts, which is built for it.
            'leads' => CampaignLeadResource::collection($campaign->campaignLeads()
                ->with(['lead.company'])
                ->withCount('sentMessages')
                ->orderedForDeliveryScreen()
                ->limit(50)
                ->get()),
            'leadsTotal' => $campaign->campaignLeads()->count(),
        ]);
    }

    public function update(CampaignRequest $request, int $campaign): RedirectResponse
    {
        Campaign::query()->findOrFail($campaign)->update($request->validated());

        return back();
    }

    public function destroy(int $campaign): RedirectResponse
    {
        Campaign::query()->findOrFail($campaign)->delete();

        return to_route('campaigns.index');
    }
}
