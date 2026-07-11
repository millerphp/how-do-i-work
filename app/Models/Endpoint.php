<?php

namespace App\Models;

use Database\Factories\EndpointFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An HTTP route exposed by the Repository.
 *
 * @property int $id
 * @property int $analysis_run_id
 * @property string $http_method
 * @property string $uri
 * @property int|null $handler_symbol_id
 * @property list<string>|null $middleware
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AnalysisRun $analysisRun
 * @property-read Symbol|null $handler
 */
#[Fillable([
    'analysis_run_id',
    'http_method',
    'uri',
    'handler_symbol_id',
    'middleware',
])]
class Endpoint extends Model
{
    /** @use HasFactory<EndpointFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'middleware' => 'array',
        ];
    }

    /**
     * The Analysis Run this Endpoint belongs to.
     *
     * @return BelongsTo<AnalysisRun, $this>
     */
    public function analysisRun(): BelongsTo
    {
        return $this->belongsTo(AnalysisRun::class);
    }

    /**
     * The controller-action Symbol that handles the route (null for closures).
     *
     * @return BelongsTo<Symbol, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(Symbol::class, 'handler_symbol_id');
    }
}
