<?php

namespace App\Ai\Tools;

use App\Actions\SetReviewSchedule as SetReviewScheduleAction;
use App\Enums\ReviewFrequency;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * The "how often" select of the ads and outreach reviews. Gated: each review
 * is billed, so a more frequent one spends the user's money.
 */
class SetReviewSchedule implements Approvable, Tool
{
    use InteractsWithApprovals;

    public function __construct(private Project $project)
    {
        $this->requireApproval('This changes how often a billed review runs.');
    }

    public function description(): Stringable|string
    {
        return 'Sets how often Eveil reviews the ads (off, daily, weekly, biweekly, monthly) or the email outreach '
            .'(off, weekly, biweekly, monthly). Each review is billed. Only when the user asks.';
    }

    public function handle(Request $request): Stringable|string
    {
        $review = $request->string('review')->value() === 'ads' ? 'ads' : 'outreach';
        $frequency = ReviewFrequency::tryFrom($request->string('frequency')->value());

        if ($frequency === null || ($review === 'outreach' && ! in_array($frequency, ReviewFrequency::forOutreach(), true))) {
            return 'That review cannot run that often.';
        }

        app(SetReviewScheduleAction::class)->handle($this->project, ["{$review}_review_frequency" => $frequency->value]);

        return "The {$review} review is now {$frequency->value}.";
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'review' => $schema->string()->enum(['ads', 'outreach'])->required(),
            'frequency' => $schema->string()->enum(array_column(ReviewFrequency::cases(), 'value'))->required(),
        ];
    }
}
