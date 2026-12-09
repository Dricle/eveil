<?php

namespace App\Console\Commands;

use App\Actions\WriteMissingCampaigns;
use App\Ai\Agents\SequenceWriter;
use App\Ai\Contracts\SpendGuardInterface;
use App\Enums\AutonomyLevel;
use App\Models\Project;
use App\Support\CurrentProject;
use Illuminate\Console\Command;

/**
 * A sequence for every segment that has none, on the projects left to run
 * themselves.
 *
 * Hourly rather than every few minutes: this is the most expensive single call
 * the product makes, and target profiles appear once or twice in a project's
 * life rather than continuously.
 *
 * Semi-auto too, not only autonomous: a written sequence is a draft that sends
 * nothing until somebody starts it, and a segment filling with companies and no
 * email ready for them is where new projects stalled. Supervised still writes
 * nothing on its own.
 *
 * Self-healing by construction, which is why it is a tick and not a hook on
 * derivation: it also covers a profile added by hand and a project moved to
 * autonomous long after its segments were worked out.
 */
class WriteMissingCommand extends Command
{
    protected $signature = 'eveil:write-missing';

    protected $description = 'Write a sequence for every segment that has none, on semi-auto and autonomous projects';

    public function handle(WriteMissingCampaigns $write, CurrentProject $currentProject, SpendGuardInterface $spendGuard): int
    {
        $queued = 0;

        Project::query()
            ->whereIn('email_autonomy_level', [AutonomyLevel::SemiAuto, AutonomyLevel::Autonomous])
            ->each(function (Project $project) use ($write, $currentProject, $spendGuard, &$queued): void {
                // The writer would be refused anyway, but only after its run
                // row exists: every hour, one failed run per segment for an
                // organization that simply has not topped up yet.
                if ($spendGuard->refusal($project, SequenceWriter::slug()) !== null) {
                    return;
                }

                $queued += $currentProject->run($project, fn () => $write->handle($project)->count());
            });

        $this->info($queued === 0
            ? 'Every segment already has a sequence.'
            : "Queued {$queued} sequence(s).");

        return self::SUCCESS;
    }
}
