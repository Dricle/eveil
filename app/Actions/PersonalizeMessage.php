<?php

namespace App\Actions;

use App\Ai\Agents\MessagePersonalizer;
use App\Models\AgentRun;
use App\Models\CampaignStep;
use App\Models\CompanyTargetEvaluation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\StepVariant;
use App\Services\Outreach\OptOutPhrases;
use App\Services\Outreach\OutreachAllocator;
use RuntimeException;

/**
 * One step of a sequence, rewritten for one lead.
 *
 * Nobody researches a prospect by hand here: the opener is built from what the
 * pipeline already observed. The fit reason written when the company was
 * qualified, plus the product portrait: which is the entire reason discovery
 * and personalisation share one knowledge base.
 *
 * The result is deliberately NOT stored. Until sending exists there is nothing
 * to store it for, and a cached mail written days before it goes out is a mail
 * that no longer matches what the user has since edited.
 *
 * @phpstan-type Personalisation array{subject: string, body: string, step_variant_id: int}
 */
class PersonalizeMessage
{
    public function __construct(private OutreachAllocator $allocator) {}

    /**
     * @return Personalisation
     */
    public function handle(CampaignStep $step, Lead $lead, ?AgentRun $run = null, ?Message $previousEmail = null, ?StepVariant $previewVariant = null): array
    {
        $variant = $previewVariant ?? $this->pickVariant($step);

        if ($variant === null) {
            throw new RuntimeException('This step has no mail to personalise.');
        }

        $project = $step->campaign->project;
        $agent = new MessagePersonalizer(
            $project,
            $step,
            $lead,
            $variant->subject,
            $variant->body,
            $this->fitReason($step, $lead),
            $previousEmail === null ? null : [
                'subject' => (string) $previousEmail->subject,
                'body' => mb_substr((string) $previousEmail->body, 0, 4000),
            ],
        );

        if ($run !== null) {
            $agent->recordInto($run);
        }

        $response = $agent->personalize();

        return [
            'subject' => (string) ($response->structured['subject'] ?? $variant->subject),
            'body' => OptOutPhrases::withReplyInstructions((string) ($response->structured['body'] ?? $variant->body), $project->default_language),
            // Which template this came from, so the eventual `Message` row
            // can be traced back to it: the one thing that lets a step's
            // own track record ever be measured.
            'step_variant_id' => $variant->id,
        ];
    }

    /**
     * Retired versions are never sent. On the first mail the version is chosen
     * by what each has earned; follow-ups split by `weight` alone, since a
     * reply there cannot be told apart from what the opener earned.
     */
    private function pickVariant(CampaignStep $step): ?StepVariant
    {
        $variants = $step->load('variants')->usableVariants();

        if ($variants->count() <= 1) {
            return $variants->first();
        }

        if ($step->isOpener()) {
            return $this->allocator->pickOpener($step->campaign->project_id, $variants);
        }

        $total = $variants->sum('weight');

        if ($total <= 0) {
            return $variants->first();
        }

        $pick = random_int(1, $total);

        foreach ($variants as $variant) {
            $pick -= $variant->weight;

            if ($pick <= 0) {
                return $variant;
            }
        }

        return $variants->last();
    }

    /**
     * The evaluation written for the segment this campaign is aimed at, and
     * failing that the best any profile thought of the company: a lead surfaced
     * by two profiles still deserves the sharper of the two openers.
     */
    private function fitReason(CampaignStep $step, Lead $lead): ?string
    {
        if ($lead->company_id === null) {
            return null;
        }

        return CompanyTargetEvaluation::query()
            ->where('company_id', $lead->company_id)
            ->when(
                $step->campaign->target_profile_id !== null,
                fn ($query) => $query->orderByRaw(
                    'case when target_profile_id = ? then 0 else 1 end',
                    [$step->campaign->target_profile_id],
                ),
            )
            ->orderByDesc('fit_score')
            ->value('fit_reason');
    }
}
