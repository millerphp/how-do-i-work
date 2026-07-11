<?php

namespace Database\Factories;

use App\Models\AnalysisRun;
use App\Models\Endpoint;
use App\Models\Symbol;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Endpoint>
 */
class EndpointFactory extends Factory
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
            'http_method' => fake()->randomElement(['GET', 'POST', 'PUT', 'DELETE']),
            'uri' => '/'.fake()->slug(2),
            'handler_symbol_id' => Symbol::factory()->method(),
            'middleware' => ['web', 'auth'],
        ];
    }

    /**
     * Indicate that the route is handled by a closure (no handler Symbol).
     */
    public function closure(): static
    {
        return $this->state(fn (array $attributes) => [
            'handler_symbol_id' => null,
        ]);
    }
}
