<?php

namespace App\Http\Requests;

use App\Enums\VideoStyle;
use App\Enums\VideoVoiceMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Asking for a draft's video, or for a new version of it: what to change,
 * the second of the video the user paused at, and optional style/voice overrides.
 */
class SocialPostVideoRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'feedback' => ['nullable', 'string', 'max:2000'],
            'at' => ['nullable', 'numeric', 'min:0', 'max:600'],
            'style' => ['nullable', 'string', Rule::enum(VideoStyle::class)],
            'voice_mode' => ['nullable', 'string', Rule::enum(VideoVoiceMode::class)],
            'fresh' => ['nullable', 'boolean'],
        ];
    }
}
