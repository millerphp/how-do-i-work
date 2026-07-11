<?php

namespace Database\Factories;

use App\Enums\SymbolKind;
use App\Enums\Visibility;
use App\Models\AnalysisRun;
use App\Models\SourceFile;
use App\Models\Symbol;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Symbol>
 */
class SymbolFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $namespace = 'App\\'.fake()->word();
        $name = fake()->unique()->firstName();

        return [
            'analysis_run_id' => AnalysisRun::factory(),
            'source_file_id' => SourceFile::factory(),
            'kind' => SymbolKind::ClassKind,
            'name' => $name,
            'namespace' => $namespace,
            'fully_qualified_name' => $namespace.'\\'.$name,
            'visibility' => null,
            'parent_symbol_id' => null,
            'extends' => null,
            'implements' => null,
            'uses_traits' => null,
        ];
    }

    /**
     * Indicate that the Symbol is a class with type relationships.
     */
    public function classSymbol(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => SymbolKind::ClassKind,
            'visibility' => null,
            'extends' => 'App\\Models\\Model',
            'implements' => ['App\\Contracts\\Arrayable'],
            'uses_traits' => ['App\\Concerns\\HasUuids'],
        ]);
    }

    /**
     * Indicate that the Symbol is a method owned by a type.
     */
    public function method(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => SymbolKind::Method,
            'visibility' => Visibility::Public,
        ]);
    }

    /**
     * Indicate that the Symbol is a free-standing function.
     */
    public function functionSymbol(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => SymbolKind::Function,
            'visibility' => null,
        ]);
    }
}
