<?php

namespace App\Models;

use Database\Factories\SourceFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A single `.php` file read during an Analysis Run.
 *
 * @property int $id
 * @property int $analysis_run_id
 * @property string $path
 * @property int $byte_size
 * @property int $line_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AnalysisRun $analysisRun
 */
#[Fillable(['analysis_run_id', 'path', 'byte_size', 'line_count'])]
class SourceFile extends Model
{
    /** @use HasFactory<SourceFileFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
            'line_count' => 'integer',
        ];
    }

    /**
     * The Analysis Run this file was read during.
     *
     * @return BelongsTo<AnalysisRun, $this>
     */
    public function analysisRun(): BelongsTo
    {
        return $this->belongsTo(AnalysisRun::class);
    }

    /**
     * The Symbols extracted from this file.
     *
     * @return HasMany<Symbol, $this>
     */
    public function symbols(): HasMany
    {
        return $this->hasMany(Symbol::class);
    }
}
