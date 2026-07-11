<?php

namespace Database\Factories;

use App\Enums\AnalysisRunStatus;
use App\Models\AnalysisRun;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnalysisRun>
 */
class AnalysisRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'repository_id' => Repository::factory(),
            'ref' => 'main',
            'commit_sha' => fake()->sha1(),
            'status' => AnalysisRunStatus::Queued,
            'started_at' => null,
            'finished_at' => null,
            'error' => null,
        ];
    }

    /**
     * Indicate that the Run completed successfully.
     */
    public function complete(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AnalysisRunStatus::Complete,
            'started_at' => now()->subMinutes(2),
            'finished_at' => now(),
            'error' => null,
        ]);
    }

    /**
     * Indicate that the Run failed, recording the error.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AnalysisRunStatus::Failed,
            'started_at' => now()->subMinutes(1),
            'finished_at' => now(),
            'error' => 'Clone failed: repository not found.',
        ]);
    }
}
