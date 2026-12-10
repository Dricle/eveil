<?php

namespace App\Actions;

use App\Jobs\AnalyzeProject;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Settings;

/**
 * A new project, from the app's form (`ProjectController::store()`) or from
 * an assistant over MCP (`App\Mcp\Tools\CreateProject`). One place, so the
 * trial's lead cap and the analysis that follows cannot drift between them.
 */
class CreateProject
{
    public function __construct(private Settings $settings) {}

    /**
     * @param  array<string, mixed>  $data  validated `ProjectRequest` fields: name and url, and the optional limits
     */
    public function handle(Organization $organization, array $data): Project
    {
        // A cap on leads DISCOVERED, not chosen by the user, so a trial
        // organization cannot opt out of it by leaving the field blank.
        // Reuses `lead_limit`, which continuous discovery already respects.
        if ($organization->isOnTrial()) {
            $data['lead_limit'] = $this->settings->int('billing.trial_lead_limit');
        }

        $project = $organization->projects()->create($data);

        AnalyzeProject::dispatch($project);

        return $project;
    }
}
