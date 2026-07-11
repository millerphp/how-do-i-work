<?php

namespace Database\Factories;

use App\Enums\ResolutionKind;
use App\Models\AnalysisRun;
use App\Models\CallEdge;
use App\Models\Symbol;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CallEdge>
 */
class CallEdgeFactory extends Factory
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
            'caller_symbol_id' => Symbol::factory()->method(),
            'callee_symbol_id' => Symbol::factory()->method(),
            'resolution' => ResolutionKind::Direct,
            'call_site_path' => 'src/'.fake()->word().'.php',
            'call_site_line' => fake()->numberBetween(1, 400),
        ];
    }

    /**
     * A directly resolved edge.
     */
    public function direct(): static
    {
        return $this->state(fn (array $attributes) => [
            'resolution' => ResolutionKind::Direct,
        ]);
    }

    /**
     * An edge resolved via type inference.
     */
    public function inferred(): static
    {
        return $this->state(fn (array $attributes) => [
            'resolution' => ResolutionKind::Inferred,
        ]);
    }

    /**
     * An edge fanned out to an in-source implementer.
     */
    public function polymorphic(): static
    {
        return $this->state(fn (array $attributes) => [
            'resolution' => ResolutionKind::Polymorphic,
        ]);
    }

    /**
     * An edge whose callee is vendor/framework code not in the source.
     */
    public function external(): static
    {
        return $this->state(fn (array $attributes) => [
            'resolution' => ResolutionKind::External,
            'callee_symbol_id' => null,
        ]);
    }

    /**
     * A genuinely runtime-only call whose callee could not be resolved.
     * The call site is always retained so the residue is enumerated.
     */
    public function unresolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'resolution' => ResolutionKind::Unresolved,
            'callee_symbol_id' => null,
            'call_site_path' => 'src/Runtime.php',
            'call_site_line' => fake()->numberBetween(1, 400),
        ]);
    }
}
