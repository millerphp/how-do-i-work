<?php

namespace Database\Factories;

use App\Enums\DiagramType;
use App\Models\AnalysisRun;
use App\Models\Diagram;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Diagram>
 */
class DiagramFactory extends Factory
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
            'type' => DiagramType::ClassDiagram,
            'source' => "classDiagram\n    class User\n    class Post\n    User --> Post",
        ];
    }

    /**
     * A Call Graph diagram.
     */
    public function callGraph(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => DiagramType::CallGraph,
            'source' => "flowchart TD\n    A --> B",
        ]);
    }

    /**
     * A route-map diagram.
     */
    public function routeMap(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => DiagramType::RouteMap,
            'source' => "flowchart LR\n    GET_/ --> HomeController",
        ]);
    }
}
