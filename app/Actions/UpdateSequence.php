<?php

namespace App\Actions;

use App\Actions\Concerns\WritesCampaignSteps;
use App\Enums\CampaignStatus;
use App\Enums\CampaignStepType;
use App\Models\Campaign;
use App\Models\CampaignStep;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Rewrites a campaign's steps: the same "you write it, I persist it" shape as
 * `StoreSequence`, but for a sequence that already exists.
 *
 * A draft is replaced wholesale. A running or paused campaign is edited in
 * place by position instead: wiping its steps would null
 * `messages.step_variant_id` (the column goes null on delete, nothing blocks
 * it at the database), severing the trail back to what produced a real send.
 * Leads track their progress by `current_step_position`, so keeping the
 * rows at each position keeps everyone where they are. Completed and
 * archived campaigns stay closed.
 */
class UpdateSequence
{
    use WritesCampaignSteps;

    /**
     * @param  array<int, array<string, mixed>>  $steps
     */
    public function handle(Campaign $campaign, array $steps, ?string $name = null): Campaign
    {
        if (in_array($campaign->status, [CampaignStatus::Completed, CampaignStatus::Archived], true)) {
            throw new RuntimeException(
                "\"{$campaign->name}\" is {$campaign->status->value} and can no longer be edited."
            );
        }

        if ($steps === []) {
            throw new RuntimeException('A sequence needs at least one step.');
        }

        return DB::transaction(function () use ($campaign, $steps, $name): Campaign {
            if (filled($name)) {
                $campaign->update(['name' => $name]);
            }

            if ($campaign->status === CampaignStatus::Draft) {
                $campaign->steps()->delete();
                $this->writeSteps($campaign, $steps);
            } else {
                $this->rewriteInPlace($campaign, $steps);
            }

            return $campaign->fresh();
        });
    }

    /**
     * Updates each position's step and first variant where the type matches;
     * a changed type is replaced, surplus old steps are dropped, extra new
     * ones appended. Steps no lead has reached yet are the only ones that can
     * safely change shape, but position-keyed progress never breaks either way.
     *
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function rewriteInPlace(Campaign $campaign, array $steps): void
    {
        $existing = $campaign->steps()->with('variants')->orderBy('position')->get()->keyBy('position');
        $steps = array_values($steps);

        $campaign->steps()->where('position', '>', count($steps))->delete();

        foreach ($steps as $index => $step) {
            $position = $index + 1;
            $old = $existing->get($position);
            $type = CampaignStepType::tryFrom((string) ($step['type'] ?? '')) ?? CampaignStepType::Email;

            if ($old === null || $old->type !== $type) {
                $old?->delete();
                $this->writeSteps($campaign, [$step], $position);

                continue;
            }

            $this->updateStep($old, $type, $step);
        }
    }

    /**
     * Rewrites one existing step of the same type, keeping its row and its
     * first variant so sent messages still point at them.
     *
     * @param  array<string, mixed>  $step
     */
    private function updateStep(CampaignStep $old, CampaignStepType $type, array $step): void
    {
        $old->update([
            'delay_hours' => $type === CampaignStepType::Wait ? max(1, (int) ($step['delay_hours'] ?? 0)) : null,
            'config' => ['intent' => (string) ($step['intent'] ?? '')],
        ]);

        $variant = $old->variants->first();

        if ($type === CampaignStepType::Email && $variant !== null) {
            $variant->update([
                'subject' => (string) ($step['subject'] ?? ''),
                'body' => (string) ($step['body'] ?? ''),
            ]);
        }
    }
}
