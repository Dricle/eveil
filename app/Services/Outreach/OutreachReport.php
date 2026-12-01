<?php

namespace App\Services\Outreach;

use App\Enums\MessageDirection;
use App\Enums\ReplyClassification;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\OutreachDecision;
use App\Models\Project;
use App\Models\StepVariant;
use App\Models\TargetProfile;
use Illuminate\Support\Str;

/**
 * Everything the strategist judges from, with the arithmetic already done.
 */
class OutreachReport
{
    public function __construct(private OutreachPerformance $performance) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Project $project): array
    {
        $segments = $this->performance->bySegment($project->id);
        $campaigns = $this->performance->byCampaign($project->id);
        $openers = $this->performance->byOpener($project->id);

        $campaignRows = Campaign::query()->where('project_id', $project->id)->orderBy('id')->get();

        return [
            'audiences' => TargetProfile::query()
                ->where('project_id', $project->id)
                ->orderBy('id')
                ->get()
                ->map(fn (TargetProfile $profile): array => [
                    'id' => $profile->id,
                    'name' => $profile->name,
                    'type' => $profile->type->value,
                    'is_active' => $profile->is_active,
                    'criteria' => $profile->criteria,
                    ...$this->rated($segments->get($profile->id)),
                ])->all(),
            'campaigns' => $campaignRows->map(fn (Campaign $campaign): array => [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'audience_id' => $campaign->target_profile_id,
                'status' => $campaign->status->value,
                ...$this->rated($campaigns->get($campaign->id)),
                'first_email_versions' => OutreachGuardrails::opener($campaign)?->variants()->orderBy('id')->get()
                    ->map(fn (StepVariant $variant): array => [
                        'id' => $variant->id,
                        'subject' => $variant->subject,
                        'body' => $variant->body,
                        'hypothesis' => $variant->hypothesis,
                        'retired' => $variant->retired_at !== null,
                        ...$this->rated($openers->get($variant->id)),
                    ])->all() ?? [],
            ])->all(),
            'job_titles' => $this->performance->byTitle($project->id)
                ->sortByDesc('contacted')
                ->take(25)
                ->map(fn (array $tally): array => $this->rated($tally))
                ->all(),
            'recent_replies' => Message::query()
                ->where('direction', MessageDirection::Inbound)
                ->whereIn('classification', [ReplyClassification::Interested, ReplyClassification::NotInterested, ReplyClassification::NotNow, ReplyClassification::WrongPerson, ReplyClassification::NeedsHuman])
                ->whereHas('lead', fn ($lead) => $lead->where('project_id', $project->id))
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(fn (Message $reply): array => [
                    'classification' => $reply->classification?->value,
                    'text' => Str::limit((string) $reply->body, 400),
                ])->all(),
            'past_decisions' => OutreachDecision::query()
                ->with(['targetProfile', 'campaign'])
                ->where('project_id', $project->id)
                ->where('created_at', '>', now()->subDays(60))
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(fn (OutreachDecision $decision): array => [
                    'id' => $decision->id,
                    'date' => $decision->created_at?->toDateString(),
                    'type' => $decision->type->value,
                    'about' => $decision->subject(),
                    'status' => $decision->status->value,
                    'reasoning' => $decision->reasoning,
                    'outcome' => $decision->outcome,
                ])->all(),
        ];
    }

    /**
     * The counts, plus the positive rate with its 95% Wilson interval in
     * percent, so the model never judges two small numbers as if they were
     * two large ones.
     *
     * @param  array<string, int>|null  $tally
     * @return array<string, mixed>
     */
    private function rated(?array $tally): array
    {
        $tally ??= OutreachPerformance::none();
        $n = $tally['matured'];

        if ($n === 0) {
            return [...$tally, 'positive_rate' => null, 'interval' => null];
        }

        $p = $tally['positive'] / $n;
        $z = 1.96;
        $centre = $p + $z ** 2 / (2 * $n);
        $margin = $z * sqrt($p * (1 - $p) / $n + $z ** 2 / (4 * $n ** 2));
        $scale = 100 / (1 + $z ** 2 / $n);

        return [
            ...$tally,
            'positive_rate' => round($p * 100, 2),
            'interval' => [round(max(0, $centre - $margin) * $scale, 2), round(($centre + $margin) * $scale, 2)],
        ];
    }
}
