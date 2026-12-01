<?php

namespace App\Actions;

use App\Models\Project;

/**
 * Changes how often the ads and outreach reviews run. A changed one is due at
 * the next daily pass.
 */
class SetReviewSchedule
{
    /**
     * @param  array<string, string>  $frequencies  `ads_review_frequency` and/or `outreach_review_frequency`
     */
    public function handle(Project $project, array $frequencies): void
    {
        foreach ($frequencies as $column => $frequency) {
            $project->setAttribute($column, $frequency);

            if ($project->isDirty($column)) {
                $project->setAttribute(str_replace('_frequency', '_next_at', $column), null);
            }
        }

        $project->save();
    }
}
