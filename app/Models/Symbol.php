<?php

namespace App\Models;

use App\Enums\SymbolKind;
use App\Enums\Visibility;
use Database\Factories\SymbolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Any named code construct extracted from source — a Class, Interface, Trait,
 * Enum, Method, Function, or Property — modeled as one concept with a `kind`.
 *
 * @property int $id
 * @property int $analysis_run_id
 * @property int $source_file_id
 * @property SymbolKind $kind
 * @property string $name
 * @property string|null $namespace
 * @property string $fully_qualified_name
 * @property Visibility|null $visibility
 * @property int|null $parent_symbol_id
 * @property string|null $extends
 * @property list<string>|null $implements
 * @property list<string>|null $uses_traits
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AnalysisRun $analysisRun
 * @property-read SourceFile $sourceFile
 * @property-read Symbol|null $parent
 */
#[Fillable([
    'analysis_run_id',
    'source_file_id',
    'kind',
    'name',
    'namespace',
    'fully_qualified_name',
    'visibility',
    'parent_symbol_id',
    'extends',
    'implements',
    'uses_traits',
])]
class Symbol extends Model
{
    /** @use HasFactory<SymbolFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SymbolKind::class,
            'visibility' => Visibility::class,
            'implements' => 'array',
            'uses_traits' => 'array',
        ];
    }

    /**
     * The Analysis Run this Symbol was extracted during.
     *
     * @return BelongsTo<AnalysisRun, $this>
     */
    public function analysisRun(): BelongsTo
    {
        return $this->belongsTo(AnalysisRun::class);
    }

    /**
     * The Source File this Symbol was extracted from.
     *
     * @return BelongsTo<SourceFile, $this>
     */
    public function sourceFile(): BelongsTo
    {
        return $this->belongsTo(SourceFile::class);
    }

    /**
     * The owning type for a Method or Property.
     *
     * @return BelongsTo<Symbol, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Symbol::class, 'parent_symbol_id');
    }

    /**
     * The Methods and Properties owned by this type Symbol.
     *
     * @return HasMany<Symbol, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Symbol::class, 'parent_symbol_id');
    }

    /**
     * Call Edges where this Symbol is the caller.
     *
     * @return HasMany<CallEdge, $this>
     */
    public function outgoingCalls(): HasMany
    {
        return $this->hasMany(CallEdge::class, 'caller_symbol_id');
    }

    /**
     * Call Edges where this Symbol is the callee.
     *
     * @return HasMany<CallEdge, $this>
     */
    public function incomingCalls(): HasMany
    {
        return $this->hasMany(CallEdge::class, 'callee_symbol_id');
    }
}
