<?php

namespace App\Http\Controllers;

use App\Actions\DecideOutreachDecision;
use App\Http\Requests\AdDecisionRequest;
use App\Models\OutreachDecision;
use Illuminate\Http\RedirectResponse;

/**
 * Approving or rejecting an outreach change that waited for a person. The
 * answer has the same shape as an ad decision's, hence the shared request.
 */
class OutreachDecisionController extends Controller
{
    public function update(AdDecisionRequest $request, int $outreachDecision, DecideOutreachDecision $decide): RedirectResponse
    {
        $decision = OutreachDecision::query()->findOrFail($outreachDecision);

        if ($request->validated('decision') === 'approve') {
            $decide->approve($decision, $request->user());
        } else {
            $decide->reject($decision, $request->user(), $request->validated('reason'));
        }

        return back();
    }
}
