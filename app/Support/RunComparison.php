<?php

namespace App\Support;

use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\Endpoint;
use App\Models\Symbol;
use App\Services\RunComparator;

/**
 * The computed difference between two {@see AnalysisRun}s of the same
 * Repository — the "what changed since last time". This value object is computed
 * on demand by {@see RunComparator} and never persisted; there is
 * no `run_comparisons` table.
 *
 * It groups the diff across the four Code Map dimensions: Symbols, Endpoints,
 * and Models each as an added/removed/changed {@see RunComparisonChangeSet}, and
 * Metrics as a per-key signed delta (`head - base`).
 *
 * Known limits:
 * - No rename detection: a renamed Symbol/Endpoint/Model reads as one removal
 *   plus one addition, not a single "renamed" change.
 * - Comparability (the "complete Runs only" rule from run-comparison.md) is the
 *   caller's responsibility (enforced by the M11 UI); this engine only guards
 *   that both Runs belong to the same Repository.
 */
readonly class RunComparison
{
    /**
     * @param  RunComparisonChangeSet<Symbol>  $symbolChanges  Symbols matched by fully-qualified name
     * @param  RunComparisonChangeSet<Endpoint>  $endpointChanges  Endpoints matched by HTTP method + URI
     * @param  RunComparisonChangeSet<AnalyzedModel>  $modelChanges  Models matched by backing-class FQN
     * @param  array<string, int>  $metricDeltas  signed `head - base` per Metric key present in either Run
     */
    public function __construct(
        public int $baseRunId,
        public int $headRunId,
        public RunComparisonChangeSet $symbolChanges,
        public RunComparisonChangeSet $endpointChanges,
        public RunComparisonChangeSet $modelChanges,
        public array $metricDeltas,
    ) {}

    /**
     * Whether the two Runs are identical across every dimension — no added,
     * removed, or changed rows and every Metric delta is zero.
     */
    public function isEmpty(): bool
    {
        $everyDeltaIsZero = array_all($this->metricDeltas, static fn (int $delta): bool => $delta === 0);

        return $this->symbolChanges->isEmpty()
            && $this->endpointChanges->isEmpty()
            && $this->modelChanges->isEmpty()
            && $everyDeltaIsZero;
    }
}
