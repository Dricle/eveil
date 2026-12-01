<?php

namespace App\Http\Controllers\Api;

use App\Actions\DecideOutreachDecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdDecisionRequest;
use App\Http\Resources\OutreachDecisionResource;
use App\Models\OutreachDecision;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * What the weekly outreach review changed or wants to change, and the answer
 * to what is waiting.
 */
class OutreachDecisionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return OutreachDecisionResource::collection(
            OutreachDecision::query()->with(['targetProfile', 'campaign'])->latest('id')->paginate(50)
        );
    }

    public function update(AdDecisionRequest $request, DecideOutreachDecision $decide, int $outreach_decision): OutreachDecisionResource
    {
        $decision = OutreachDecision::query()->findOrFail($outreach_decision);

        // A token belongs to an organization, so no person is recorded.
        $request->validated('decision') === 'approve'
            ? $decide->approve($decision)
            : $decide->reject($decision, reason: $request->validated('reason'));

        return OutreachDecisionResource::make($decision->refresh());
    }
}
