<?php

namespace App\Mcp\Tools;

use App\Actions\CreateProject as CreateProjectAction;
use App\Http\Resources\ProjectResource;
use App\Rules\ReachableUrl;
use App\Support\TokenScope;
use App\Support\Url;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * The app's "paste your URL", for an assistant: what lets somebody start
 * with Eveil from their own agent without opening the app first. Acts on no
 * project (`CallProjectTool`); the project goes to the organization the
 * connection belongs to (`TokenScope::organizationForNewProject()`).
 *
 * Flagged destructive, like the Evie tools that ask first: reading the site
 * spends credits, so the client asks its user before calling it.
 */
#[Description('Create a project from a product\'s website. Eveil reads the site, writes the knowledge base and works out who buys the product, which takes a few minutes; then call list-target-profiles and get-knowledge-base on the new slug. Spends credits.')]
class CreateProject extends Tool
{
    public function handle(Request $request, TokenScope $tokenScope, CreateProjectAction $createProject): Response|ResponseFactory
    {
        $request->merge(['url' => is_string($request->get('url')) ? Url::fromInput($request->get('url')) : $request->get('url')]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'url:http,https', 'max:255', new ReachableUrl],
        ]);

        $organization = $tokenScope->organizationForNewProject();

        if ($organization->hasReachedTrialProjectLimit()) {
            return Response::error('A trial organization may have one project. Add a payment method in Eveil to create more, or use the existing project from list-projects.');
        }

        $project = $createProject->handle($organization, $data);

        return Response::structured([
            'project' => ProjectResource::make($project->load('organization'))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function annotations(): array
    {
        return ['destructiveHint' => true];
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The product or business name.')->required(),
            'url' => $schema->string()->description('The product\'s website. The scheme may be left out.')->required(),
        ];
    }
}
