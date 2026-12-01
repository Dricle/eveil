<?php

namespace App\Http\Requests;

use App\Enums\ReviewFrequency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How often to review, from either screen or the API. Each field is optional
 * on its own; at least one is expected.
 */
class ReviewScheduleRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'ads_review_frequency' => ['required_without:outreach_review_frequency', Rule::enum(ReviewFrequency::class)],
            'outreach_review_frequency' => ['required_without:ads_review_frequency', Rule::enum(ReviewFrequency::class)->only(ReviewFrequency::forOutreach())],
        ];
    }
}
