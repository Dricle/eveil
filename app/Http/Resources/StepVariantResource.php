<?php

namespace App\Http\Resources;

use App\Models\StepVariant;
use App\Services\Outreach\OutreachPerformance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One version of a step's mail, alongside how it has actually performed.
 *
 * @mixin StepVariant
 */
class StepVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'body' => $this->body,
            'weight' => $this->weight,
            'hypothesis' => $this->hypothesis,
            'retired' => $this->retired_at !== null,
            // A first email is judged on the whole thread it opened, the way
            // the optimizer judges it, so the page and its decisions agree.
            'stats' => $this->step->isOpener() ? $this->openerStats() : $this->stats(),
        ];
    }

    /**
     * @return array{sent: int, positive: int, unsubscribed: int}
     */
    private function openerStats(): array
    {
        $tally = app(OutreachPerformance::class)->byOpener($this->step->campaign->project_id)->get($this->id)
            ?? OutreachPerformance::none();

        return ['sent' => $tally['contacted'], 'positive' => $tally['interested'], 'unsubscribed' => $tally['unsubscribed']];
    }
}
