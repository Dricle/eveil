<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EmailVoiceDraftRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'mode' => ['required', 'in:suggestion,preview'],
            'prompt_instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
