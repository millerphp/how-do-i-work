<?php

namespace Database\Factories;

use App\Models\AnalysisRun;
use App\Models\Metric;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Metric>
 */
class MetricFactory extends Factory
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
            'key' => fake()->unique()->randomElement(['classes', 'methods', 'functions', 'loc', 'endpoints', 'models']),
            'value' => fake()->numberBetween(0, 20000),
        ];
    }
}
