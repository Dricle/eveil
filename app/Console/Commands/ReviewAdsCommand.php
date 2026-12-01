<?php

namespace App\Console\Commands;

use App\Ai\Agents\AdStrategist;
use App\Enums\AgentRunStatus;
use App\Enums\ReviewFrequency;
use App\Jobs\ReviewAds;
use App\Models\AgentRun;
use App\Models\Project;
use Illuminate\Console\Command;

/**
 * Queues a review for every project with an ads budget and an account to
 * spend it on. A project with neither costs no model call.
 */
class ReviewAdsCommand extends Command
{
    protected $signature = 'eveil:ads-review {--project= : Only this project id}';

    protected $description = 'Let the ad agent review each project\'s campaigns and act on them';

    public function handle(): int
    {
        $projects = Project::query()
            ->when($this->option('project'), fn ($query, $id) => $query->whereKey($id))
            ->where('ads_monthly_budget_micros', '>', 0)
            // Naming a project runs it now, whatever its schedule says.
            ->when(! $this->option('project'), fn ($query) => $query->dueForReview('ads'))
            ->get()
            ->filter(fn (Project $project): bool => $project->runsAds());

        foreach ($projects as $project) {
            // From the start of the day, so the daily pass a week later is
            // not a few seconds early.
            if ($project->ads_review_frequency !== ReviewFrequency::Off) {
                $project->update(['ads_review_next_at' => now()->startOfDay()->addDays($project->ads_review_frequency->days())]);
            }

            ReviewAds::dispatch($project, AgentRun::create([
                'project_id' => $project->id,
                'agent' => AdStrategist::slug(),
                'status' => AgentRunStatus::Pending,
            ]));
        }

        $this->info("Queued an ad review for {$projects->count()} project(s).");

        return self::SUCCESS;
    }
}
