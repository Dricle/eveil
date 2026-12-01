<?php

namespace App\Http\Controllers;

use App\Actions\SetReviewSchedule;
use App\Http\Requests\ReviewScheduleRequest;
use App\Support\CurrentProject;
use Illuminate\Http\RedirectResponse;

/**
 * The "how often" select on the Ads and Email campaigns pages.
 */
class ReviewScheduleController extends Controller
{
    public function update(ReviewScheduleRequest $request, CurrentProject $currentProject, SetReviewSchedule $set): RedirectResponse
    {
        $set->handle($currentProject->getOrFail(), $request->validated());

        return back();
    }
}
