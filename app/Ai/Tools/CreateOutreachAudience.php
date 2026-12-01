<?php

namespace App\Ai\Tools;

use App\Models\Project;
use App\Services\Outreach\OutreachProposals;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Opens a new audience next to what already works.
 */
class CreateOutreachAudience implements Tool
{
    public function __construct(private Project $project, private ?int $agentRunId) {}

    public function description(): Stringable|string
    {
        return 'Creates a new audience to search for and write to.';
    }

    public function handle(Request $request): Stringable|string
    {
        return app(OutreachProposals::class)->createProfile($this->project, $this->agentRunId, $request->string('name')->value(), $request->string('type')->value() === 'partner' ? 'partner' : 'customer', (array) ($request->all()['criteria'] ?? []), $request->string('reasoning')->value());
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'type' => $schema->string()->enum(['customer', 'partner'])->required(),
            'criteria' => $schema->object([
                'sectors' => $schema->array()->items($schema->string()),
                'geography' => $schema->array()->items($schema->string()),
                'company_size' => $schema->string(),
                'job_titles' => $schema->array()->items($schema->string()),
                'search_queries' => $schema->array()->items($schema->string()),
                'rationale' => $schema->string(),
            ])->description('Who to look for.')->required(),
            'reasoning' => $schema->string()->description('Why, citing the numbers.')->required(),
        ];
    }
}
