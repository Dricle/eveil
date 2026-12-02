<?php

namespace App\Actions;

use App\Enums\CampaignStepType;
use App\Models\Campaign;
use App\Models\CampaignStep;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What one step of a sequence actually looks like once it has been written for
 * a real lead, using earlier sends from the same campaign where available.
 *
 * A sample rather than the whole list: three mails is enough to see whether the
 * openers are specific, and personalising the list would cost one model call
 * per lead for a page nobody reads to the end.
 */
class PreviewSequence
{
    /**
     * How many leads a preview covers. Three shows whether the opener varies;
     * ten only shows it more slowly and at three times the cost.
     */
    private const SAMPLE = 3;

    public function __construct(private PersonalizeMessage $personalize) {}

    /**
     * @return array{step_id: int|null, messages: array<int, array{lead: string, company: string|null, subject: string, body: string}>}
     */
    public function handle(Campaign $campaign, ?int $stepId = null): array
    {
        $step = $this->step($campaign, $stepId);

        if ($step === null) {
            return ['step_id' => null, 'messages' => []];
        }

        $variant = $step->usableVariants()->sortBy('id')->first();

        if ($variant === null) {
            return ['step_id' => $step->id, 'messages' => []];
        }

        $previousEmails = $step->isOpener() ? null : fn (Builder $query) => $this->previousEmails($query, $step);
        $leads = $this->leads($campaign);

        if ($previousEmails !== null) {
            $leads->withExists(['messages as has_previous_email' => $previousEmails])->orderByDesc('has_previous_email');
        }

        $messages = $leads->oldest('id')->limit(self::SAMPLE)->get()
            ->map(function (Lead $lead) use ($step, $variant, $previousEmails): array {
                $previousEmail = $previousEmails === null ? null : $lead->messages()->tap($previousEmails)->latest('id')->first();
                $written = $this->personalize->handle($step, $lead, previousEmail: $previousEmail, previewVariant: $variant);

                return [
                    'lead' => (string) $lead->email,
                    'company' => $lead->company?->name,
                    'subject' => $written['subject'],
                    'body' => $written['body'],
                ];
            })
            ->all();

        return ['step_id' => $step->id, 'messages' => $messages];
    }

    /** @param Builder<Message> $query */
    private function previousEmails(Builder $query, CampaignStep $step): void
    {
        $query->successfulOutbound()
            ->whereRelation('campaignLead', 'campaign_id', $step->campaign_id)
            ->where(fn (Builder $message) => $message->whereNull('step_variant_id')
                ->orWhereHas('stepVariant.step', fn ($sentStep) => $sentStep->where('position', '<', $step->position)));
    }

    /**
     * The step asked for, or the first mail in the sequence: a preview of a
     * wait step is an empty screen.
     */
    private function step(Campaign $campaign, ?int $stepId): ?CampaignStep
    {
        return $campaign->steps
            ->where('type', CampaignStepType::Email)
            ->when($stepId !== null && $stepId > 0, fn (Collection $steps) => $steps->where('id', $stepId))
            ->first();
    }

    /**
     * Real leads, never invented ones: a preview written against a made-up
     * company proves nothing about the mails that will actually go out.
     *
     * `contactable()` is what keeps an existing client out of the sample, and
     * out of the sending, since this is the query that says who a step is
     * written for. Invalid addresses are left out because they are never sent
     * to; a null status means imported and unverified, which is not the same
     * as bad.
     *
     * @return Builder<Lead>
     */
    private function leads(Campaign $campaign): Builder
    {
        return Lead::query()
            ->with('company')
            ->where('project_id', $campaign->project_id)
            ->contactable()
            ->withSendableEmail()
            ->when($campaign->target_profile_id !== null, fn ($query) => $query->where(fn ($lead) => $lead
                ->matchingTargetProfile($campaign->target_profile_id)
                ->orWhereRelation('campaignLeads', 'campaign_id', $campaign->id)));
    }
}
