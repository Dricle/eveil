<?php

namespace App\Ai\Tools;

use App\Models\Project;
use App\Services\Outreach\OutreachProposals;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Stops sending one version of a first email. Its record is kept.
 */
class RetireEmailVersion implements Tool
{
    public function __construct(private Project $project, private ?int $agentRunId) {}

    public function description(): Stringable|string
    {
        return 'Retires a version of a first email that clearly loses to another one.';
    }

    public function handle(Request $request): Stringable|string
    {
        return app(OutreachProposals::class)->retireVariant($this->project, $this->agentRunId, $request->integer('version_id'), $request->string('reasoning')->value());
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'version_id' => $schema->integer()->required(),
            'reasoning' => $schema->string()->description('Why, citing the numbers.')->required(),
        ];
    }
}
