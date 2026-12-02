<?php

namespace App\Http\Controllers;

use App\Ai\Agents\EmailVoiceWriter;
use App\Ai\OutOfCredit;
use App\Http\Requests\EmailVoiceDraftRequest;
use App\Support\CurrentProject;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

class EmailVoiceDraftController extends Controller
{
    public function store(EmailVoiceDraftRequest $request, CurrentProject $currentProject): JsonResponse
    {
        $project = $currentProject->getOrFail();
        $preview = $request->validated('mode') === 'preview';

        if (! $project->hasProductDescription()) {
            throw ValidationException::withMessages([
                'mode' => 'Add a product description in Project knowledge first.',
            ]);
        }

        try {
            $voice = $preview ? $request->string('prompt_instructions')->value() : null;

            return response()->json((new EmailVoiceWriter($project, $preview, $voice))->draft());
        } catch (OutOfCredit $exception) {
            return response()->json(['message' => $exception->getMessage()], 402);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Eveil could not draft the email voice right now. Try again.'], 502);
        }
    }
}
