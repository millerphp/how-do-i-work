<?php

namespace App\Services;

use App\Enums\MetricKey;
use App\Enums\ResolutionKind;
use App\Enums\SymbolKind;
use App\Models\AnalysisRun;
use App\Models\Metric;
use Illuminate\Support\Facades\DB;

/**
 * Computes the headline summary Metrics for an Analysis Run (metrics-summary.md).
 *
 * By the time this stage runs the Code Map is already persisted (M4–M6), so every
 * Metric is derived purely from the Run's persisted rows — Source Files, Symbols,
 * Endpoints, Models, and Call Edges — never from an in-memory analysis or a
 * reparse. An empty Repository yields all-zero Metrics (not an error), and the
 * Call Edge resolution-kind breakdown always sums to `call_edges` (ADR-0004).
 */
class MetricsCalculator
{
    /**
     * Compute every {@see MetricKey} for the Run and persist one Metric row per
     * key. Idempotent: any existing Metrics for the Run are cleared first, so a
     * re-run replaces the set rather than duplicating it.
     */
    public function calculate(AnalysisRun $run): void
    {
        $values = $this->compute($run);

        DB::transaction(function () use ($run, $values): void {
            $run->metrics()->delete();

            $now = now();

            /** @var list<array<string, mixed>> $rows */
            $rows = [];

            foreach ($values as $key => $value) {
                $rows[] = [
                    'analysis_run_id' => $run->getKey(),
                    'key' => $key,
                    'value' => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            Metric::insert($rows);
        });
    }

    /**
     * Derive every Metric value from the Run's persisted Code Map. Every
     * {@see MetricKey} is present in the result, defaulting to 0 so an empty
     * Repository produces a full set of zero Metrics.
     *
     * @return array<string, int>
     */
    private function compute(AnalysisRun $run): array
    {
        $values = [];

        foreach (MetricKey::cases() as $key) {
            $values[$key->value] = 0;
        }

        $values[MetricKey::SourceFiles->value] = $run->sourceFiles()->count();
        $values[MetricKey::Loc->value] = (int) $run->sourceFiles()->sum('line_count');
        $values[MetricKey::Endpoints->value] = $run->endpoints()->count();
        $values[MetricKey::Models->value] = $run->analyzedModels()->count();
        $values[MetricKey::CallEdges->value] = $run->callEdges()->count();

        $symbolCounts = $run->symbols()
            ->toBase()
            ->selectRaw('kind, count(*) as total')
            ->groupBy('kind')
            ->pluck('total', 'kind');

        foreach ($symbolCounts as $kind => $total) {
            $metricKey = MetricKey::forSymbolKind(SymbolKind::from((string) $kind));

            if ($metricKey !== null) {
                $values[$metricKey->value] = (int) $total;
            }
        }

        $edgeCounts = $run->callEdges()
            ->toBase()
            ->selectRaw('resolution, count(*) as total')
            ->groupBy('resolution')
            ->pluck('total', 'resolution');

        foreach ($edgeCounts as $resolution => $total) {
            $metricKey = MetricKey::forResolutionKind(ResolutionKind::from((string) $resolution));
            $values[$metricKey->value] = (int) $total;
        }

        return $values;
    }
}
