<?php

namespace App\Http\Controllers;

use App\Enums\Channel;
use App\Enums\VideoStyle;
use App\Enums\VideoVoiceMode;
use App\Http\Requests\ProjectRequest;
use App\Http\Resources\ProjectDetailResource;
use App\Jobs\AnalyzeProject;
use App\Support\CurrentProject;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A project is one product to promote. Two fields create one: a name and the
 * address of its site, and everything else about it is derived from there.
 *
 * There is no index: the project list lives in the sidebar switcher, and the
 * project being edited is always the current one, from the `{project:slug}`
 * segment of the URL.
 */
class ProjectController extends Controller
{
    public function __construct(private CurrentProject $currentProject, private Settings $settings) {}

    public function create(Request $request): Response
    {
        return Inertia::render('projects/Create', [
            // The organization this project should join: the switcher's
            // current one, or the one `organizations/Create` just made.
            // Nothing server side can name it, this route has no `{project}`.
            'organizationId' => $request->integer('organization_id') ?: null,
            // One-shot: set by CreateNewUser when registration arrived with a
            // URL from the marketing homepage's hero form, and `pull()` clears
            // it so a later visit to this screen never resurrects a stale
            // value from someone else's session on a shared machine.
            'prefillUrl' => $request->session()->pull('pending_project_url'),
        ]);
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        $organization = $request->organization($this->currentProject);
        $data = $request->safe()->except('organization_id');

        // The second trial guard, next to the credit spend: a cap on leads
        // DISCOVERED, not chosen by the user, so a trial organization cannot
        // opt out of it by leaving the field blank.
        // Reuses `lead_limit`, which continuous discovery already respects,
        // rather than a second column meaning the same thing.
        if ($organization->isOnTrial()) {
            $data['lead_limit'] = $this->settings->int('billing.trial_lead_limit');
        }

        $project = $organization->projects()->create($data);

        AnalyzeProject::dispatch($project);

        // Land on what was just created rather than on whatever was selected
        // before. Creating a project is how you say you want to work on it.
        $request->session()->put('current_project_id', $project->id);

        // Straight into the guided run: the site is being read right now, and
        // watching that happen is the whole first impression. A dashboard of
        // zeroes at this moment reads as a product that does nothing.
        //
        // Explicit `project` param: this request's own URL is project-agnostic
        // (`projects.store`), so there is no `URL::defaults()` bound yet to
        // fill it in - unlike every route inside `{project:slug}`.
        return to_route('onboarding', ['project' => $project->slug]);
    }

    public function edit(): Response
    {
        $project = $this->currentProject->getOrFail()->load('latestAnalysis');

        return Inertia::render('settings/Project', [
            'project' => ProjectDetailResource::make($project),
            'channels' => Channel::forProject($project),
            'videoStyles' => VideoStyle::options(),
            'videoVoiceModes' => VideoVoiceMode::options(),
        ]);
    }

    public function update(ProjectRequest $request): RedirectResponse
    {
        $project = $this->currentProject->getOrFail();

        $project->fill($request->validated());

        // A rename says nothing new about the site; a new address is a
        // different site, and the knowledge base built from the old one is now
        // describing a product we are no longer promoting.
        $addressChanged = $project->isDirty('url');

        $project->save();

        if ($addressChanged) {
            AnalyzeProject::dispatch($project);
        }

        return to_route('settings.project.edit');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->currentProject->getOrFail()->delete();

        // The next request picks whatever is left, or the create screen.
        $request->session()->forget('current_project_id');

        return to_route('app.home');
    }
}
