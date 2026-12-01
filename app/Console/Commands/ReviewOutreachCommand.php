<?php

namespace App\Console\Commands;

use App\Actions\ReviewOutreach as ReviewOutreachAction;
use App\Ai\Agents\OutreachStrategist;
use App\Enums\AgentRunStatus;
use App\Jobs\ReviewOutreach;
use App\Models\AgentRun;
use App\Models\Project;
use Illuminate\Console\Command;

/**
 * Queues a review for every project that has written to enough people to
 * learn something.
 */
class ReviewOutreachCommand extends Command
{
    protected $signature = 'eveil:outreach-review {--project= : Only this project id}';

    protected $description = 'Let the outreach agent improve each project\'s audiences and emails';

    public function handle(ReviewOutreachAction $review): int
    {
        $projects = Project::query()
            ->when($this->option('project'), fn ($query, $id) => $query->whereKey($id))
            ->get()
            ->filter(fn (Project $project): bool => $review->worthReviewing($project));

        foreach ($projects as $project) {
            ReviewOutreach::dispatch($project, AgentRun::create([
                'project_id' => $project->id,
                'agent' => OutreachStrategist::slug(),
                'status' => AgentRunStatus::Pending,
            ]));
        }

        $this->info("Queued an outreach review for {$projects->count()} project(s).");

        return self::SUCCESS;
    }
}
