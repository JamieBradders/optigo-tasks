<?php

namespace Database\Factories;

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * Define the model's default state. The number is claimed from the Project's sequence, as it is for real Tasks.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'number' => fn (array $attributes): int => Project::query()->whereKey($attributes['project_id'])->firstOrFail()->claimNextTaskNumber(),
            'title' => fake()->sentence(4),
            'status' => Status::Todo,
            'position' => 0,
            'creator_id' => User::factory(),
        ];
    }
}
