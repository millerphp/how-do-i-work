<?php

namespace Database\Factories;

use App\Models\AnalysisRun;
use App\Models\SourceFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourceFile>
 */
class SourceFileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'analysis_run_id' => AnalysisRun::factory(),
            'path' => 'src/'.fake()->unique()->word().'.php',
            'byte_size' => fake()->numberBetween(200, 20000),
            'line_count' => fake()->numberBetween(10, 600),
        ];
    }
}
