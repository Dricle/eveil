<?php

namespace App\Jobs;

use App\Actions\DraftLaunchCopy;
use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\Project;
use App\Support\CurrentProject;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * The project's listing kit, written off the request. The run row is opened
 * as `pending` by whoever queues this and pointed at by the project, which
 * is how the Launch page shows a spinner.
 */
class DraftLaunchKit implements ShouldQueue
{
    use Queueable;

    public function __construct(public Project $project, public AgentRun $run)
    {
        $this->onQueue('ai');
    }

    public function handle(DraftLaunchCopy $draft, CurrentProject $currentProject): void
    {
        $currentProject->run($this->project, fn () => $draft->handleKit($this->project, $this->run));
    }

    public function failed(Throwable $e): void
    {
        // The shortening call has a run of its own, so the one to mark is the
        // one pointed at now, even when the model answered but its answer
        // could not be used.
        $run = $this->project->refresh()->launchKitRun;

        if ($run !== null && $run->status !== AgentRunStatus::Failed) {
            $run->update([
                'status' => AgentRunStatus::Failed,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
