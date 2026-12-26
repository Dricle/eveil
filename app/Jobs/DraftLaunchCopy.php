<?php

namespace App\Jobs;

use App\Actions\DraftLaunchCopy as DraftLaunchCopyAction;
use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\LaunchItem;
use App\Support\CurrentProject;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One venue's copy, written off the request. The run row is opened as
 * `pending` by whoever queues this and pointed at by the item, which is how
 * the checklist shows a spinner on that one row.
 */
class DraftLaunchCopy implements ShouldQueue
{
    use Queueable;

    public function __construct(public LaunchItem $item, public AgentRun $run)
    {
        $this->onQueue('ai');
    }

    public function handle(DraftLaunchCopyAction $draft, CurrentProject $currentProject): void
    {
        $currentProject->run($this->item->project, fn () => $draft->handle($this->item, $this->run));
    }

    public function failed(Throwable $e): void
    {
        // The shortening call has a run of its own, so the one to mark is the
        // one pointed at now, even when the model answered but its answer
        // could not be used.
        $run = $this->item->refresh()->agentRun;

        if ($run !== null && $run->status !== AgentRunStatus::Failed) {
            $run->update([
                'status' => AgentRunStatus::Failed,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
