<?php

namespace App\Models;

use App\Enums\DiagramType;
use Database\Factories\DiagramFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A visual rendering of part of the Code Map, stored as Mermaid source (ADR-0003).
 *
 * @property int $id
 * @property int $analysis_run_id
 * @property DiagramType $type
 * @property string $source
 * @property bool $truncated
 * @property string|null $omitted_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AnalysisRun $analysisRun
 */
#[Fillable(['analysis_run_id', 'type', 'source', 'truncated', 'omitted_note'])]
class Diagram extends Model
{
    /** @use HasFactory<DiagramFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DiagramType::class,
            'truncated' => 'boolean',
        ];
    }

    /**
     * The Analysis Run this Diagram was rendered from.
     *
     * @return BelongsTo<AnalysisRun, $this>
     */
    public function analysisRun(): BelongsTo
    {
        return $this->belongsTo(AnalysisRun::class);
    }
}
