<?php

namespace App\Services\Outreach;

use App\Actions\ApplyOutreachDecision;
use App\Enums\AdDecisionStatus;
use App\Enums\OutreachDecisionType;
use App\Models\Campaign;
use App\Models\OutreachDecision;
use App\Models\Project;
use App\Models\StepVariant;
use App\Models\TargetProfile;

/**
 * The one way an outreach decision comes into existence. Every method returns
 * a sentence for the agent: a tool's answer is the only feedback it gets
 * inside its run.
 *
 * Ids are looked up inside the project by hand: the agent passes them, and one
 * from another project must read as unknown.
 */
class OutreachProposals
{
    public function __construct(private OutreachGuardrails $guardrails, private ApplyOutreachDecision $apply) {}

    public function pauseSegment(Project $project, ?int $agentRunId, int $profileId, string $reasoning): string
    {
        $profile = TargetProfile::query()->where('project_id', $project->id)->find($profileId);

        return $profile === null
            ? "No audience {$profileId} on this project."
            : $this->propose($project, $agentRunId, OutreachDecisionType::PauseSegment, $reasoning, ['target_profile_id' => $profile->id]);
    }

    public function retireVariant(Project $project, ?int $agentRunId, int $variantId, string $reasoning): string
    {
        $variant = StepVariant::query()
            ->whereHas('step.campaign', fn ($campaign) => $campaign->where('project_id', $project->id))
            ->find($variantId);

        return $variant === null
            ? "No email version {$variantId} on this project."
            : $this->propose($project, $agentRunId, OutreachDecisionType::RetireVariant, $reasoning, [
                'step_variant_id' => $variant->id,
                'campaign_id' => $variant->step->campaign_id,
            ]);
    }

    public function addChallenger(Project $project, ?int $agentRunId, int $campaignId, string $subject, string $body, string $hypothesis, string $reasoning): string
    {
        $campaign = Campaign::query()->where('project_id', $project->id)->find($campaignId);

        return $campaign === null
            ? "No campaign {$campaignId} on this project."
            : $this->propose($project, $agentRunId, OutreachDecisionType::AddChallenger, $reasoning, ['campaign_id' => $campaign->id], [
                'subject' => $subject,
                'body' => $body,
                'hypothesis' => $hypothesis,
            ]);
    }

    /**
     * @param  array<string, mixed>  $criteria  only the fields to change
     */
    public function updateCriteria(Project $project, ?int $agentRunId, int $profileId, array $criteria, string $reasoning): string
    {
        $profile = TargetProfile::query()->where('project_id', $project->id)->find($profileId);

        return $profile === null
            ? "No audience {$profileId} on this project."
            : $this->propose($project, $agentRunId, OutreachDecisionType::UpdateCriteria, $reasoning, ['target_profile_id' => $profile->id], ['criteria' => $criteria]);
    }

    /**
     * @param  array<string, mixed>  $criteria
     */
    public function createProfile(Project $project, ?int $agentRunId, string $name, string $type, array $criteria, string $reasoning): string
    {
        return $this->propose($project, $agentRunId, OutreachDecisionType::CreateProfile, $reasoning, [], [
            'name' => $name,
            'type' => $type,
            'criteria' => $criteria,
        ]);
    }

    /**
     * @param  array<string, int>  $about
     * @param  array<string, mixed>  $payload
     */
    private function propose(Project $project, ?int $agentRunId, OutreachDecisionType $type, string $reasoning, array $about, array $payload = []): string
    {
        $waiting = $about === [] ? null : OutreachDecision::query()
            ->where('project_id', $project->id)
            ->where('type', $type)
            ->where('status', AdDecisionStatus::Proposed)
            ->where($about)
            ->first();

        if ($waiting !== null) {
            return "Decision {$waiting->id} already asks for this and waits for the user.";
        }

        $decision = OutreachDecision::create([
            'project_id' => $project->id,
            'agent_run_id' => $agentRunId,
            'type' => $type,
            'payload' => $payload,
            'reasoning' => $reasoning,
            'status' => AdDecisionStatus::Proposed,
            ...$about,
        ]);

        $refusal = $this->guardrails->refusal($decision);

        if ($refusal !== null) {
            $decision->update(['status' => AdDecisionStatus::Blocked, 'outcome' => $refusal]);

            return "Blocked (decision {$decision->id}): {$refusal}";
        }

        if ($type->needsApproval($project->email_autonomy_level)) {
            return "Proposed as decision {$decision->id}. It waits for the user's approval.";
        }

        $this->apply->handle($decision);

        return "Decision {$decision->id} applied.";
    }
}
