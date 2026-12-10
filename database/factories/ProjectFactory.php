<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'key' => fake()->unique()->regexify('[A-Z]{4}'),
            'owner_id' => User::factory(),
        ];
    }

    /**
     * Configure the model factory so the Owner is always a Member.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Project $project): void {
            $project->members()->syncWithoutDetaching([$project->owner_id]);
        });
    }
}
