<?php

namespace App\Services\Outreach;

use App\Enums\AdDecisionStatus;
use App\Enums\CampaignStepType;
use App\Enums\OutreachDecisionType;
use App\Models\Campaign;
use App\Models\CampaignStep;
use App\Models\EmailAccount;
use App\Models\OutreachDecision;
use App\Models\StepVariant;
use App\Models\TargetProfile;
use App\Support\Settings;

/**
 * What code refuses whatever the strategist argues: judging on too little
 * data, switching off the last thing that sends, or more than one test at a
 * time. Checked when proposed and again before applying, since a person may
 * approve days later.
 */
class OutreachGuardrails
{
    public function __construct(
        private OutreachPerformance $performance,
        private PreSendCheck $check,
        private Settings $settings,
    ) {}

    /**
     * Why this cannot happen, or null.
     */
    public function refusal(OutreachDecision $decision): ?string
    {
        return match ($decision->type) {
            OutreachDecisionType::PauseSegment => $this->pauseSegment($decision),
            OutreachDecisionType::RetireVariant => $this->retireVariant($decision),
            OutreachDecisionType::AddChallenger => $this->addChallenger($decision),
            OutreachDecisionType::UpdateCriteria => ($decision->payload['criteria'] ?? []) === [] ? 'Give the criteria fields to change.' : null,
            OutreachDecisionType::CreateProfile => $this->createProfile($decision),
        };
    }

    private function pauseSegment(OutreachDecision $decision): ?string
    {
        $profile = $decision->targetProfile;

        if ($profile === null || ! $profile->is_active) {
            return 'That audience is already off.';
        }

        $enough = (int) $this->settings->array('outreach.optimizer')['min_segment_sample'];
        $matured = $this->performance->bySegment($decision->project_id)->get($profile->id)['matured'] ?? 0;

        if ($matured < $enough) {
            return "Only {$matured} matured contacts: at least {$enough} are needed before pausing an audience.";
        }

        $others = TargetProfile::query()
            ->where('project_id', $decision->project_id)
            ->where('is_active', true)
            ->whereKeyNot($profile->id)
            ->exists();

        return $others ? null : 'It is the only active audience: add another before pausing it.';
    }

    private function retireVariant(OutreachDecision $decision): ?string
    {
        $variant = $decision->variant;

        if ($variant === null || $variant->retired_at !== null) {
            return 'That version is already retired.';
        }

        if (! $variant->step->isOpener()) {
            return 'Only versions of the first email are tested.';
        }

        if ($variant->step->variants()->whereNull('retired_at')->count() < 2) {
            return 'It is the only version of that email.';
        }

        $enough = (int) $this->settings->array('outreach.optimizer')['min_variant_sample'];
        $matured = $this->performance->byOpener($decision->project_id)->get($variant->id)['matured'] ?? 0;

        return $matured < $enough
            ? "Only {$matured} matured contacts: at least {$enough} are needed before retiring a version."
            : null;
    }

    private function addChallenger(OutreachDecision $decision): ?string
    {
        $campaign = $decision->campaign;
        $opener = $campaign === null ? null : self::opener($campaign);

        if ($opener === null) {
            return 'That campaign has no first email.';
        }

        if ($opener->variants()->whereNull('retired_at')->count() >= 2) {
            return 'A test is already running on that campaign: wait for it or retire a version first.';
        }

        $subject = trim((string) ($decision->payload['subject'] ?? ''));
        $body = trim((string) ($decision->payload['body'] ?? ''));

        if ($subject === '' || $body === '') {
            return 'Give both a subject and a body.';
        }

        $account = EmailAccount::query()->sendableFor($decision->project)->first();
        $problems = $account === null ? [] : $this->check->problems($subject, $body, $account, $decision->project);

        return $problems === [] ? null : 'The mail would be held at send time: '.implode('; ', $problems);
    }

    private function createProfile(OutreachDecision $decision): ?string
    {
        if (trim((string) ($decision->payload['name'] ?? '')) === '') {
            return 'Give the audience a name.';
        }

        $recent = OutreachDecision::query()
            ->where('project_id', $decision->project_id)
            ->where('type', OutreachDecisionType::CreateProfile)
            ->whereIn('status', [AdDecisionStatus::Proposed, AdDecisionStatus::Approved, AdDecisionStatus::Applied])
            ->whereKeyNot($decision->id)
            ->where('created_at', '>', now()->subWeek())
            ->exists();

        return $recent ? 'One new audience a week: one was already proposed.' : null;
    }

    public static function opener(Campaign $campaign): ?CampaignStep
    {
        return $campaign->steps()->where('type', CampaignStepType::Email)->first();
    }

    /**
     * @return array<int, StepVariant>
     */
    public static function liveOpeners(Campaign $campaign): array
    {
        return self::opener($campaign)?->variants()->whereNull('retired_at')->orderBy('id')->get()->all() ?? [];
    }
}
