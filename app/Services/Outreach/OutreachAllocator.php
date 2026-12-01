<?php

namespace App\Services\Outreach;

use App\Models\StepVariant;
use App\Support\Beta;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Lottery;

/**
 * Which campaign gets the next new person, and which version of its first mail
 * they receive. Thompson sampling over positive replies: each option draws a
 * plausible rate from its own record and the highest draw wins, so a proven
 * one takes most of the volume, an unknown one still gets tried, and nothing
 * is stored that could go stale.
 *
 * Only ever reorders who is written to first. It never raises how much a
 * mailbox sends.
 */
class OutreachAllocator
{
    public function __construct(private OutreachPerformance $performance, private Settings $settings) {}

    /**
     * @param  Collection<int, int>  $campaignIds  campaigns of ONE project: rates from different products do not compare
     */
    public function pickCampaign(int $projectId, Collection $campaignIds): int
    {
        $share = (float) $this->settings->array('outreach.optimizer')['exploration_share'];

        if ($campaignIds->count() === 1 || Lottery::odds($share)->choose()) {
            return $campaignIds->random();
        }

        $tallies = $this->performance->byCampaign($projectId);

        return $campaignIds
            ->sortByDesc(fn (int $id): float => $this->draw($tallies->get($id)))
            ->first();
    }

    /**
     * The user's weight still counts: it multiplies the draw.
     *
     * @param  Collection<int, StepVariant>  $variants
     */
    public function pickOpener(int $projectId, Collection $variants): StepVariant
    {
        $tallies = $this->performance->byOpener($projectId);

        return $variants
            ->sortByDesc(fn (StepVariant $variant): float => $variant->weight * $this->draw($tallies->get($variant->id)))
            ->first();
    }

    /**
     * @param  array{matured: int, positive: int}|null  $tally
     */
    private function draw(?array $tally): float
    {
        $knobs = $this->settings->array('outreach.optimizer');
        $positive = $tally['positive'] ?? 0;

        return Beta::sample(
            $knobs['prior_positive'] + $positive,
            $knobs['prior_silent'] + ($tally['matured'] ?? 0) - $positive,
        );
    }
}
