<?php

namespace Database\Factories;

use App\Enums\AdDecisionStatus;
use App\Enums\OutreachDecisionType;
use App\Models\OutreachDecision;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutreachDecision>
 */
class OutreachDecisionFactory extends Factory
{
    protected $model = OutreachDecision::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'type' => OutreachDecisionType::CreateProfile,
            'payload' => ['name' => fake()->words(2, true), 'type' => 'customer', 'criteria' => []],
            'reasoning' => fake()->sentence(),
            'status' => AdDecisionStatus::Proposed,
        ];
    }
}
