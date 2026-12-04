<?php

namespace App\Http\Requests;

use App\Enums\VideoStyle;
use App\Enums\VideoVoiceMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Optional per-project defaults for generated social videos: which archetypes
 * may be picked in auto rotation, default voice mode, an optional ElevenLabs
 * voice ID (for a brand's own voice), and whether kinetic captions show when
 * voiced.
 */
class VideoPreferencesRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'styles' => ['nullable', 'array'],
            'styles.*' => ['string', Rule::enum(VideoStyle::class)],
            'voice_mode' => ['nullable', 'string', Rule::enum(VideoVoiceMode::class)],
            'voice_id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'captions' => ['nullable', 'boolean'],
        ];
    }
}
