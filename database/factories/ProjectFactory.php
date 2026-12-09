<?php

namespace Database\Factories;

use App\Enums\AutonomyLevel;
use App\Models\EmailAccount;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->company(),
            'url' => fake()->url(),
            'email_autonomy_level' => AutonomyLevel::SemiAuto,
        ];
    }

    /**
     * A connected mailbox the project may send from: what the scheduled
     * searches wait for.
     */
    public function withMailbox(): static
    {
        return $this->afterCreating(fn (Project $project) => $project->emailAccounts()->attach(
            EmailAccount::factory()->create(['organization_id' => $project->organization_id]),
        ));
    }

    /**
     * A monthly ads budget, in the currency `AdAccountFactory` bills in.
     */
    public function withAdsBudget(int $micros = 300_000_000): static
    {
        return $this->state(fn (): array => ['ads_monthly_budget_micros' => $micros, 'ads_currency' => 'EUR']);
    }
}
