<?php

namespace App\Models;

use App\Enums\ResolutionKind;
use Database\Factories\CallEdgeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A directed "caller Symbol invokes callee Symbol" relationship resolved
 * statically (ADR-0004). The full set forms the Call Graph.
 *
 * @property int $id
 * @property int $analysis_run_id
 * @property int $caller_symbol_id
 * @property int|null $callee_symbol_id
 * @property ResolutionKind $resolution
 * @property string $call_site_path
 * @property int $call_site_line
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AnalysisRun $analysisRun
 * @property-read Symbol $caller
 * @property-read Symbol|null $callee
 */
#[Fillable([
    'analysis_run_id',
    'caller_symbol_id',
    'callee_symbol_id',
    'resolution',
    'call_site_path',
    'call_site_line',
])]
class CallEdge extends Model
{
    /** @use HasFactory<CallEdgeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolution' => ResolutionKind::class,
            'call_site_line' => 'integer',
        ];
    }

    /**
     * The Analysis Run this edge belongs to.
     *
     * @return BelongsTo<AnalysisRun, $this>
     */
    public function analysisRun(): BelongsTo
    {
        return $this->belongsTo(AnalysisRun::class);
    }

    /**
     * The Symbol that makes the call.
     *
     * @return BelongsTo<Symbol, $this>
     */
    public function caller(): BelongsTo
    {
        return $this->belongsTo(Symbol::class, 'caller_symbol_id');
    }

    /**
     * The Symbol being called (null when `unresolved` or `external`).
     *
     * @return BelongsTo<Symbol, $this>
     */
    public function callee(): BelongsTo
    {
        return $this->belongsTo(Symbol::class, 'callee_symbol_id');
    }
}
