<?php

namespace App\Ai\Tools;

use App\Models\Project;
use App\Services\Outreach\OutreachReport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * The report the outreach strategist reviews from, read only.
 */
class GetOutreachPerformance implements Tool
{
    public function __construct(private Project $project) {}

    public function description(): Stringable|string
    {
        return 'Reads how email outreach is doing: interested replies per audience, per campaign, per version of each first email '
            .'and per job title, with intervals, recent replies, and what Eveil changed on its own or proposed, with its reasoning. '
            .'Use it for "which audience works" or "why did you pause that audience". Read only.';
    }

    public function handle(Request $request): Stringable|string
    {
        return (string) json_encode(app(OutreachReport::class)->build($this->project));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
