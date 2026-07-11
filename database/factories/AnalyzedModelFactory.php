<?php

namespace Database\Factories;

use App\Enums\SymbolKind;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\Symbol;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnalyzedModel>
 */
class AnalyzedModelFactory extends Factory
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
            'symbol_id' => Symbol::factory()->state(['kind' => SymbolKind::ClassKind]),
            'attributes' => ['id', 'name', 'email', 'created_at'],
            'relationships' => [
                ['name' => 'posts', 'type' => 'hasMany', 'related' => 'App\\Models\\Post'],
            ],
        ];
    }
}
