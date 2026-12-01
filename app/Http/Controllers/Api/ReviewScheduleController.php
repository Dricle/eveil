<?php

namespace App\Http\Controllers\Api;

use App\Actions\SetReviewSchedule;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewScheduleRequest;
use App\Support\CurrentProject;
use Illuminate\Http\JsonResponse;

/**
 * How often the ads and outreach reviews run.
 */
class ReviewScheduleController extends Controller
{
    public function show(CurrentProject $currentProject): JsonResponse
    {
        $project = $currentProject->getOrFail()->refresh();

        return response()->json([
            'ads_review_frequency' => $project->ads_review_frequency->value,
            'outreach_review_frequency' => $project->outreach_review_frequency->value,
        ]);
    }

    public function update(ReviewScheduleRequest $request, CurrentProject $currentProject, SetReviewSchedule $set): JsonResponse
    {
        $set->handle($currentProject->getOrFail(), $request->validated());

        return $this->show($currentProject);
    }
}
