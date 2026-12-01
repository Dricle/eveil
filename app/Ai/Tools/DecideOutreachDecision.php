<?php

namespace App\Ai\Tools;

use App\Actions\DecideOutreachDecision as DecideOutreachDecisionAction;
use App\Models\OutreachDecision;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * The Approve and Reject buttons on the Email campaigns page. Gated: approving
 * changes what is sent under the user's name, and the report an assistant
 * reads before deciding quotes replies written by strangers.
 */
class DecideOutreachDecision implements Approvable, Tool
{
    use InteractsWithApprovals;

    public function __construct(private Project $project)
    {
        $this->requireApproval('This approves or rejects a change to your outreach.');
    }

    public function description(): Stringable|string
    {
        return 'Approves or rejects an outreach change that is waiting (status "proposed"), by its id from the '
            .'past_decisions of get-outreach-performance. Only when the user asks for it. Give their reason when rejecting.';
    }

    public function handle(Request $request): Stringable|string
    {
        $decision = OutreachDecision::query()
            ->where('project_id', $this->project->id)
            ->find($request->integer('decision_id'));

        if ($decision === null) {
            return 'No outreach change with that id on this project.';
        }

        $decide = app(DecideOutreachDecisionAction::class);
        $reason = $request->string('reason')->value();

        $request->string('decision')->value() === 'approve'
            ? $decide->approve($decision, auth()->user())
            : $decide->reject($decision, auth()->user(), $reason);

        $decision->refresh();

        return "Decision {$decision->id} is {$decision->status->value}. {$decision->outcome}";
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'decision_id' => $schema->integer()->required(),
            'decision' => $schema->string()->enum(['approve', 'reject'])->required(),
            'reason' => $schema->string()->description('Why it was rejected, in the user\'s words.'),
        ];
    }
}
