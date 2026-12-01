<?php

namespace App\Actions;

use App\Ai\Agents\OutreachStrategist;
use App\Enums\AdDecisionStatus;
use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\OutreachDecision;
use App\Models\Project;
use App\Notifications\OutreachDecisionsAwaiting;
use App\Services\Outreach\OutreachPerformance;
use App\Services\Outreach\OutreachReport;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;

/**
 * One weekly review of a project's outreach. Below the sample at which
 * anything could be judged there is no model call at all.
 */
class ReviewOutreach
{
    public function __construct(
        private OutreachPerformance $performance,
        private OutreachReport $report,
        private Settings $settings,
    ) {}

    public function worthReviewing(Project $project): bool
    {
        return $project->email_enabled
            && $project->knowledge_base !== null
            && $this->performance->byCampaign($project->id)->sum('matured')
                >= (int) $this->settings->array('outreach.optimizer')['min_variant_sample'];
    }

    public function handle(Project $project, ?AgentRun $run = null): void
    {
        if (! $this->worthReviewing($project)) {
            $run?->update(['status' => AgentRunStatus::Aborted, 'error' => 'Not enough people written to yet.']);

            return;
        }

        $agent = new OutreachStrategist($project, $this->report->build($project));

        if ($run !== null) {
            $agent->recordInto($run);
        }

        $lastId = (int) OutreachDecision::query()->where('project_id', $project->id)->max('id');

        $agent->review();

        $waiting = OutreachDecision::query()
            ->with(['targetProfile', 'campaign'])
            ->where('project_id', $project->id)
            ->where('id', '>', $lastId)
            ->where('status', AdDecisionStatus::Proposed)
            ->oldest('id')
            ->get();

        if ($waiting->isNotEmpty()) {
            Notification::send($project->notifiableUsers(), OutreachDecisionsAwaiting::for($project, $waiting));
        }
    }
}
