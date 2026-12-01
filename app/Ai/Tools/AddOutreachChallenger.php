<?php

namespace App\Ai\Tools;

use App\Models\Project;
use App\Services\Outreach\OutreachProposals;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Puts a new first email in competition with the one running.
 */
class AddOutreachChallenger implements Tool
{
    public function __construct(private Project $project, private ?int $agentRunId) {}

    public function description(): Stringable|string
    {
        return 'Adds a second version of a campaign\'s first email, to test a different angle.';
    }

    public function handle(Request $request): Stringable|string
    {
        return app(OutreachProposals::class)->addChallenger($this->project, $this->agentRunId, $request->integer('campaign_id'), $request->string('subject')->value(), $request->string('body')->value(), $request->string('hypothesis')->value(), $request->string('reasoning')->value());
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'campaign_id' => $schema->integer()->required(),
            'subject' => $schema->string()->required(),
            'body' => $schema->string()->description('Plain text, no signature, no links, no merge tags.')->required(),
            'hypothesis' => $schema->string()->description('What this version tests, in one sentence.')->required(),
            'reasoning' => $schema->string()->description('Why, citing the numbers.')->required(),
        ];
    }
}
