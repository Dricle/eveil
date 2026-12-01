<?php

namespace App\Actions;

use App\Enums\AdDecisionStatus;
use App\Enums\CampaignStatus;
use App\Enums\OutreachDecisionType;
use App\Enums\TargetProfileSource;
use App\Models\Campaign;
use App\Models\OutreachDecision;
use App\Models\TargetProfile;
use App\Services\Outreach\OutreachGuardrails;
use Illuminate\Support\Facades\DB;

/**
 * Carries one decision out. Everything it touches is in our own database, so
 * it runs inline rather than on a queue.
 */
class ApplyOutreachDecision
{
    public function __construct(private OutreachGuardrails $guardrails) {}

    public function handle(OutreachDecision $decision): void
    {
        if (! in_array($decision->status, [AdDecisionStatus::Proposed, AdDecisionStatus::Approved], true)) {
            return;
        }

        $refusal = $this->guardrails->refusal($decision);

        if ($refusal !== null) {
            $decision->update(['status' => AdDecisionStatus::Blocked, 'outcome' => $refusal]);

            return;
        }

        DB::transaction(function () use ($decision): void {
            $payload = $decision->payload;

            match ($decision->type) {
                OutreachDecisionType::PauseSegment => $this->pauseSegment($decision),
                OutreachDecisionType::RetireVariant => $decision->variant->update(['retired_at' => now()]),
                OutreachDecisionType::AddChallenger => OutreachGuardrails::opener($decision->campaign)->variants()->create([
                    'subject' => $payload['subject'],
                    'body' => $payload['body'],
                    'hypothesis' => $payload['hypothesis'] ?? null,
                    'weight' => 1,
                ]),
                OutreachDecisionType::UpdateCriteria => $decision->targetProfile->update([
                    'criteria' => [...$decision->targetProfile->criteria, ...$payload['criteria']],
                ]),
                // Its emails are written by the hourly pass over audiences
                // that have none.
                OutreachDecisionType::CreateProfile => TargetProfile::create([
                    'project_id' => $decision->project_id,
                    'name' => $payload['name'],
                    'type' => $payload['type'],
                    'criteria' => $payload['criteria'],
                    'source' => TargetProfileSource::Agent,
                    'is_active' => true,
                ]),
            };

            $decision->update(['status' => AdDecisionStatus::Applied, 'applied_at' => now()]);
        });
    }

    private function pauseSegment(OutreachDecision $decision): void
    {
        $decision->targetProfile->update(['is_active' => false]);

        Campaign::query()
            ->where('project_id', $decision->project_id)
            ->where('target_profile_id', $decision->target_profile_id)
            ->where('status', CampaignStatus::Active)
            ->update(['status' => CampaignStatus::Paused]);
    }
}
