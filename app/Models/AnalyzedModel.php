<?php

namespace App\Models;

use Database\Factories\AnalyzedModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A data Model discovered in the Repository (e.g. an Eloquent model), with its
 * attributes and relationships to other Models.
 *
 * The domain term is "Model"; the PHP class is named `AnalyzedModel` so it never
 * shadows Eloquent's own {@see Model}. The `attributes` column is read through
 * Eloquent's magic accessor (it is not a declared property).
 *
 * @property int $id
 * @property int $analysis_run_id
 * @property int $symbol_id
 * @property list<mixed>|null $relationships
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AnalysisRun $analysisRun
 * @property-read Symbol $backingClass
 */
#[Fillable([
    'analysis_run_id',
    'symbol_id',
    'attributes',
    'relationships',
])]
class AnalyzedModel extends Model
{
    /** @use HasFactory<AnalyzedModelFactory> */
    use HasFactory;

    protected $table = 'analyzed_models';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'relationships' => 'array',
        ];
    }

    /**
     * The Analysis Run this Model was discovered during.
     *
     * @return BelongsTo<AnalysisRun, $this>
     */
    public function analysisRun(): BelongsTo
    {
        return $this->belongsTo(AnalysisRun::class);
    }

    /**
     * The backing class Symbol for this Model.
     *
     * @return BelongsTo<Symbol, $this>
     */
    public function backingClass(): BelongsTo
    {
        return $this->belongsTo(Symbol::class, 'symbol_id');
    }
}
