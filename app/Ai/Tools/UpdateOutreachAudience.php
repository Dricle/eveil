<?php

namespace App\Ai\Tools;

use App\Models\Project;
use App\Services\Outreach\OutreachProposals;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Changes who an audience's searches look for.
 */
class UpdateOutreachAudience implements Tool
{
    public function __construct(private Project $project, private ?int $agentRunId) {}

    public function description(): Stringable|string
    {
        return 'Changes criteria of an audience toward what answers. Give only the fields to change; each replaces the old value.';
    }

    public function handle(Request $request): Stringable|string
    {
        return app(OutreachProposals::class)->updateCriteria($this->project, $this->agentRunId, $request->integer('audience_id'), (array) ($request->all()['criteria'] ?? []), $request->string('reasoning')->value());
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'audience_id' => $schema->integer()->required(),
            'criteria' => $schema->object([
                'sectors' => $schema->array()->items($schema->string()),
                'geography' => $schema->array()->items($schema->string()),
                'company_size' => $schema->string(),
                'job_titles' => $schema->array()->items($schema->string()),
                'search_queries' => $schema->array()->items($schema->string()),
                'rationale' => $schema->string(),
            ])->description('Only the fields to change.')->required(),
            'reasoning' => $schema->string()->description('Why, citing the numbers.')->required(),
        ];
    }
}
