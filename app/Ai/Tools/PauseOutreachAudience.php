<?php

namespace App\Ai\Tools;

use App\Models\Project;
use App\Services\Outreach\OutreachProposals;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Switches an audience off: no more searching, no more sending.
 */
class PauseOutreachAudience implements Tool
{
    public function __construct(private Project $project, private ?int $agentRunId) {}

    public function description(): Stringable|string
    {
        return 'Pauses an audience that had a fair chance and clearly underperforms. Its campaigns stop sending.';
    }

    public function handle(Request $request): Stringable|string
    {
        return app(OutreachProposals::class)->pauseSegment($this->project, $this->agentRunId, $request->integer('audience_id'), $request->string('reasoning')->value());
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'audience_id' => $schema->integer()->required(),
            'reasoning' => $schema->string()->description('Why, citing the numbers.')->required(),
        ];
    }
}
