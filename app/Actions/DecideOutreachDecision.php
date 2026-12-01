<?php

namespace App\Actions;

use App\Enums\AdDecisionStatus;
use App\Models\OutreachDecision;
use App\Models\User;

/**
 * A person answering a decision that waited for them. The guardrails still run
 * when it is applied.
 */
class DecideOutreachDecision
{
    public function __construct(private ApplyOutreachDecision $apply) {}

    public function approve(OutreachDecision $decision, ?User $user = null): void
    {
        if ($decision->status !== AdDecisionStatus::Proposed) {
            return;
        }

        $decision->update(['status' => AdDecisionStatus::Approved, 'decided_by' => $user?->id, 'decided_at' => now()]);

        $this->apply->handle($decision);
    }

    public function reject(OutreachDecision $decision, ?User $user = null, ?string $reason = null): void
    {
        if ($decision->status !== AdDecisionStatus::Proposed) {
            return;
        }

        $decision->update([
            'status' => AdDecisionStatus::Rejected,
            'decided_by' => $user?->id,
            'decided_at' => now(),
            // Read back by the strategist at its next review.
            'outcome' => trim((string) $reason) === '' ? 'Rejected by the user.' : "Rejected by the user: {$reason}",
        ]);
    }
}
