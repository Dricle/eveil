<?php

namespace App\Http\Controllers;

use App\Http\Requests\VideoPreferencesRequest;
use App\Support\CurrentProject;
use Illuminate\Http\RedirectResponse;

/**
 * Updates the current project's optional video preferences without touching
 * the general project fields.
 */
class VideoPreferencesController extends Controller
{
    public function __construct(private CurrentProject $currentProject) {}

    public function update(VideoPreferencesRequest $request): RedirectResponse
    {
        $project = $this->currentProject->getOrFail();
        $validated = $request->validated();

        $preferences = array_filter([
            'styles' => isset($validated['styles']) ? array_values(array_unique($validated['styles'])) : [],
            'voice_mode' => $validated['voice_mode'] ?? 'auto',
            'voice_id' => isset($validated['voice_id']) && trim((string) $validated['voice_id']) !== '' ? trim((string) $validated['voice_id']) : null,
            'captions' => array_key_exists('captions', $validated) && $validated['captions'] !== null ? (bool) $validated['captions'] : true,
        ], fn (mixed $value): bool => $value !== null);

        $project->update(['video_preferences' => $preferences]);

        return back();
    }
}
