<?php

namespace App\Services;

use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\Endpoint;
use App\Models\Symbol;
use App\Support\RunComparison;
use App\Support\RunComparisonChange;
use App\Support\RunComparisonChangeSet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The diff engine behind the Run Comparison feature (run-comparison.md): given a
 * base and a head {@see AnalysisRun}, it computes the added / removed / changed
 * rows across Symbols, Endpoints, and Models plus the per-key Metric deltas, and
 * returns them as an on-demand {@see RunComparison} value object (no persistence).
 *
 * Matching keys per dimension:
 * - Symbols by `fully_qualified_name`.
 * - Endpoints by `http_method` + `uri`.
 * - Models by their backing class's `fully_qualified_name`.
 *
 * Because rows are matched by a stable natural key (never the per-Run primary
 * key), a renamed construct reads as a removal plus an addition — there is no
 * rename detection. Callers are responsible for only passing Runs they deem
 * comparable (the "complete Runs only" rule lives in the M11 UI); this engine
 * only guards that both Runs belong to the same Repository.
 */
class RunComparator
{
    /**
     * Compute the difference between two Analysis Runs of the same Repository.
     *
     * @throws InvalidArgumentException when the Runs belong to different Repositories
     */
    public function compare(AnalysisRun $base, AnalysisRun $head): RunComparison
    {
        if ($base->repository_id !== $head->repository_id) {
            throw new InvalidArgumentException(
                "Cannot compare Analysis Runs from different Repositories (base repository {$base->repository_id}, head repository {$head->repository_id})."
            );
        }

        return new RunComparison(
            baseRunId: $base->id,
            headRunId: $head->id,
            symbolChanges: $this->diffSymbols($base, $head),
            endpointChanges: $this->diffEndpoints($base, $head),
            modelChanges: $this->diffModels($base, $head),
            metricDeltas: $this->diffMetrics($base, $head),
        );
    }

    /**
     * Diff Symbols, matched by fully-qualified name. "changed" means the same
     * FQN with a differing kind, visibility, or type relationships.
     *
     * @return RunComparisonChangeSet<Symbol>
     */
    private function diffSymbols(AnalysisRun $base, AnalysisRun $head): RunComparisonChangeSet
    {
        return $this->diff(
            $base->symbols()->get(),
            $head->symbols()->get(),
            static fn (Symbol $symbol): string => $symbol->fully_qualified_name,
            static fn (Symbol $b, Symbol $h): bool => $b->kind !== $h->kind
                || $b->visibility !== $h->visibility
                || $b->extends !== $h->extends
                || ($b->implements ?? []) != ($h->implements ?? [])
                || ($b->uses_traits ?? []) != ($h->uses_traits ?? []),
        );
    }

    /**
     * Diff Endpoints, matched by HTTP method + URI. "changed" means the same
     * route with a differing handler (compared by the handler Symbol's FQN, not
     * its per-Run id) or differing middleware.
     *
     * @return RunComparisonChangeSet<Endpoint>
     */
    private function diffEndpoints(AnalysisRun $base, AnalysisRun $head): RunComparisonChangeSet
    {
        return $this->diff(
            $base->endpoints()->with('handler')->get(),
            $head->endpoints()->with('handler')->get(),
            static fn (Endpoint $endpoint): string => $endpoint->http_method.' '.$endpoint->uri,
            static fn (Endpoint $b, Endpoint $h): bool => $b->handler?->fully_qualified_name !== $h->handler?->fully_qualified_name
                || ($b->middleware ?? []) != ($h->middleware ?? []),
        );
    }

    /**
     * Diff Models, matched by their backing class's FQN. "changed" means the
     * same backing class with differing attributes or relationships.
     *
     * @return RunComparisonChangeSet<AnalyzedModel>
     */
    private function diffModels(AnalysisRun $base, AnalysisRun $head): RunComparisonChangeSet
    {
        return $this->diff(
            $base->analyzedModels()->with('backingClass')->get(),
            $head->analyzedModels()->with('backingClass')->get(),
            static fn (AnalyzedModel $model): string => $model->backingClass->fully_qualified_name,
            static fn (AnalyzedModel $b, AnalyzedModel $h): bool => ($b->attributes ?? []) != ($h->attributes ?? [])
                || ($b->relationships ?? []) != ($h->relationships ?? []),
        );
    }

    /**
     * Diff Metrics into a signed `head - base` delta per key, covering every key
     * present in either Run (a key absent from one Run counts as 0 there). Keys
     * are sorted for deterministic output.
     *
     * @return array<string, int>
     */
    private function diffMetrics(AnalysisRun $base, AnalysisRun $head): array
    {
        /** @var Collection<string, int> $baseValues */
        $baseValues = $base->metrics()->pluck('value', 'key');
        /** @var Collection<string, int> $headValues */
        $headValues = $head->metrics()->pluck('value', 'key');

        $keys = $baseValues->keys()
            ->merge($headValues->keys())
            ->unique()
            ->sort()
            ->values();

        $deltas = [];

        foreach ($keys as $key) {
            $deltas[$key] = ($headValues[$key] ?? 0) - ($baseValues[$key] ?? 0);
        }

        return $deltas;
    }

    /**
     * Core added/removed/changed diff over two collections matched by a natural
     * key. Rows only in head are added, rows only in base are removed, and rows
     * in both for which `$differs` returns true are changed.
     *
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $baseRows
     * @param  Collection<int, TModel>  $headRows
     * @param  callable(TModel): string  $keyFor
     * @param  callable(TModel, TModel): bool  $differs
     * @return RunComparisonChangeSet<TModel>
     */
    private function diff(Collection $baseRows, Collection $headRows, callable $keyFor, callable $differs): RunComparisonChangeSet
    {
        $baseByKey = $baseRows->keyBy($keyFor);
        $headByKey = $headRows->keyBy($keyFor);

        $added = [];
        $removed = [];
        $changed = [];

        foreach ($headByKey as $key => $headRow) {
            if (! $baseByKey->has($key)) {
                $added[] = $headRow;

                continue;
            }

            $baseRow = $baseByKey->get($key);

            if ($differs($baseRow, $headRow)) {
                $changed[] = new RunComparisonChange((string) $key, $baseRow, $headRow);
            }
        }

        foreach ($baseByKey as $key => $baseRow) {
            if (! $headByKey->has($key)) {
                $removed[] = $baseRow;
            }
        }

        return new RunComparisonChangeSet($added, $removed, $changed);
    }
}
