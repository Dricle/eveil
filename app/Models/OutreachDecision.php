<?php

namespace App\Models;

use App\Enums\AdDecisionStatus;
use App\Enums\OutreachDecisionType;
use App\Models\Concerns\BelongsToProject;
use Database\Factories\OutreachDecisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change the outreach strategist wants made. It never edits anything
 * itself: it writes one of these, and `ApplyOutreachDecision` carries it out,
 * at once or after a person approves. It is also the record the user reads and
 * the one the strategist reads back.
 *
 * The status is the same life as an ad decision's, hence the shared enum.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $target_profile_id
 * @property int|null $campaign_id
 * @property int|null $step_variant_id
 * @property int|null $agent_run_id
 * @property OutreachDecisionType $type
 * @property array<string, mixed> $payload
 * @property string $reasoning
 * @property AdDecisionStatus $status
 * @property string|null $outcome
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $applied_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'project_id', 'target_profile_id', 'campaign_id', 'step_variant_id', 'agent_run_id',
    'type', 'payload', 'reasoning', 'status', 'outcome', 'decided_by', 'decided_at', 'applied_at',
])]
class OutreachDecision extends Model
{
    /** @use HasFactory<OutreachDecisionFactory> */
    use BelongsToProject, HasFactory;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<TargetProfile, $this>
     */
    public function targetProfile(): BelongsTo
    {
        return $this->belongsTo(TargetProfile::class);
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<StepVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(StepVariant::class, 'step_variant_id');
    }

    /**
     * What it is about, in the words the user knows it by.
     */
    public function subject(): string
    {
        return match ($this->type) {
            OutreachDecisionType::PauseSegment, OutreachDecisionType::UpdateCriteria => (string) $this->targetProfile?->name,
            OutreachDecisionType::RetireVariant, OutreachDecisionType::AddChallenger => (string) $this->campaign?->name,
            OutreachDecisionType::CreateProfile => (string) ($this->payload['name'] ?? ''),
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OutreachDecisionType::class,
            'payload' => 'array',
            'status' => AdDecisionStatus::class,
            'decided_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }
}
