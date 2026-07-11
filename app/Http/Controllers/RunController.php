<?php

namespace App\Http\Controllers;

use App\Enums\AnalysisRunStatus;
use App\Enums\MetricKey;
use App\Models\AnalysisRun;
use App\Models\AnalyzedModel;
use App\Models\Endpoint;
use App\Models\Symbol;
use App\Policies\AnalysisRunPolicy;
use App\Services\RunComparator;
use App\Support\RunComparison;
use App\Support\RunComparisonChangeSet;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RunController extends Controller
{
    /**
     * The number of Symbols shown per page in the browsable Code Map list.
     */
    private const SYMBOLS_PER_PAGE = 25;

    /**
     * The Run dashboard (analysis-dashboard.md). Owner-scoped (ADR-0002): a
     * non-owner is rejected with 403 by the {@see AnalysisRunPolicy}.
     *
     * The core Run object (status, metrics, endpoints, models, report metadata)
     * is sent eagerly; the heavy Code Map sections — searchable/paginated Symbols
     * and the Mermaid Diagrams — are Inertia deferred props resolved after the
     * initial render. While the Run is non-terminal the frontend polls this
     * endpoint for status and shows skeletons instead of a Code Map.
     */
    public function show(Request $request, AnalysisRun $run): Response
    {
        Gate::authorize('view', $run);

        $run->loadMissing(['repository', 'onboardingReport']);

        $isComplete = $run->status === AnalysisRunStatus::Complete;

        $payload = [
            'run' => $this->serializeRun($run),
        ];

        // Heavy Code Map props are deferred and only exist once the Run has one.
        if ($isComplete) {
            $payload['run.symbols'] = Inertia::defer(fn (): array => $this->symbols($request, $run));
            $payload['run.diagrams'] = Inertia::defer(fn (): array => $this->diagrams($run));
        }

        return Inertia::render('runs/Show', $payload);
    }

    /**
     * The Run Comparison view (run-comparison.md). Owner-scoped through the
     * `{run}` context Run; `?base=&head=` select any two complete Runs of the
     * same Repository (defaults to latest complete vs. immediately previous).
     * A base/head that is not a complete Run of this Repository (non-complete or
     * cross-repo) is rejected with 404 — never a silent empty payload.
     */
    public function comparison(Request $request, AnalysisRun $run, RunComparator $comparator): Response
    {
        Gate::authorize('view', $run);

        $run->loadMissing('repository');
        $repository = $run->repository;

        /** @var Collection<int, AnalysisRun> $completeRuns */
        $completeRuns = $repository->analysisRuns()
            ->where('status', AnalysisRunStatus::Complete)
            ->orderByDesc('id')
            ->get();

        $resolve = function (?int $id, ?AnalysisRun $fallback) use ($completeRuns): ?AnalysisRun {
            if ($id === null) {
                return $fallback;
            }

            $found = $completeRuns->firstWhere('id', $id);

            abort_if($found === null, 404);

            return $found;
        };

        $head = $resolve($request->integer('head') ?: null, $completeRuns->first());
        $base = $resolve($request->integer('base') ?: null, $completeRuns->get(1));

        $comparison = ($base !== null && $head !== null)
            ? $this->serializeComparison($comparator->compare($base, $head))
            : null;

        return Inertia::render('runs/Comparison', [
            'repository' => [
                'id' => $repository->id,
                'name' => $this->deriveName($repository->url),
            ],
            'contextRunId' => $run->id,
            'selectedBaseId' => $base?->id,
            'selectedHeadId' => $head?->id,
            'availableRuns' => $completeRuns->map(fn (AnalysisRun $complete): array => [
                'id' => $complete->id,
                'ref' => $complete->ref,
                'commitSha' => $complete->commit_sha,
                'finishedAt' => $complete->finished_at?->toIso8601String(),
            ])->values()->all(),
            'comparison' => $comparison,
        ]);
    }

    /**
     * Serialize the eager portion of the Run per analysis-api.md.
     *
     * @return array<string, mixed>
     */
    private function serializeRun(AnalysisRun $run): array
    {
        $isComplete = $run->status === AnalysisRunStatus::Complete;

        return [
            'id' => $run->id,
            'repositoryId' => $run->repository_id,
            'repositoryName' => $this->deriveName($run->repository->url),
            'status' => $run->status->value,
            'ref' => $run->ref,
            'commitSha' => $run->commit_sha,
            'startedAt' => $run->started_at?->toIso8601String(),
            'finishedAt' => $run->finished_at?->toIso8601String(),
            'error' => $run->error,
            'metrics' => $this->metrics($run),
            'endpoints' => $isComplete ? $this->endpoints($run) : [],
            'models' => $isComplete ? $this->models($run) : [],
            'report' => [
                'available' => $run->onboardingReport !== null,
                'generatedAt' => $run->onboardingReport?->generated_at?->toIso8601String(),
            ],
            'previousRunId' => $this->previousCompleteRunId($run),
        ];
    }

    /**
     * The full Metric set keyed by name, defaulting absent keys to 0 so the shape
     * is always a complete object (metrics-summary.md).
     *
     * @return array<string, int>
     */
    private function metrics(AnalysisRun $run): array
    {
        /** @var Collection<string, int> $values */
        $values = $run->metrics()->pluck('value', 'key');

        $metrics = [];

        foreach (MetricKey::cases() as $key) {
            $metrics[$key->value] = (int) ($values[$key->value] ?? 0);
        }

        return $metrics;
    }

    /**
     * The Run's Endpoints as `{ httpMethod, uri, handler?, middleware[] }`.
     *
     * @return array<int, array<string, mixed>>
     */
    private function endpoints(AnalysisRun $run): array
    {
        return $run->endpoints()
            ->with('handler')
            ->orderBy('uri')
            ->orderBy('http_method')
            ->get()
            ->map(fn (Endpoint $endpoint): array => [
                'httpMethod' => $endpoint->http_method,
                'uri' => $endpoint->uri,
                'handler' => $this->symbolRef($endpoint->handler),
                'middleware' => $endpoint->middleware ?? [],
            ])
            ->values()
            ->all();
    }

    /**
     * The Run's Models as `{ name, fqn, attributes[], relationships[] }`.
     *
     * @return array<int, array<string, mixed>>
     */
    private function models(AnalysisRun $run): array
    {
        return $run->analyzedModels()
            ->with('backingClass')
            ->get()
            ->map(fn (AnalyzedModel $model): array => [
                'name' => $model->backingClass->name,
                'fqn' => $model->backingClass->fully_qualified_name,
                'attributes' => $model->getAttribute('attributes') ?? [],
                'relationships' => $model->relationships ?? [],
            ])
            ->values()
            ->all();
    }

    /**
     * The Run's Symbols, searched (by name / FQN) and paginated for browsing.
     *
     * @return array<string, mixed>
     */
    private function symbols(Request $request, AnalysisRun $run): array
    {
        $search = trim((string) $request->string('symbolSearch'));

        /** @var LengthAwarePaginator<int, Symbol> $paginator */
        $paginator = $run->symbols()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('fully_qualified_name', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('fully_qualified_name')
            ->paginate(self::SYMBOLS_PER_PAGE, ['*'], 'symbolPage')
            ->withQueryString();

        return [
            'data' => collect($paginator->items())
                ->map(fn (Symbol $symbol): array => [
                    'id' => $symbol->id,
                    'name' => $symbol->name,
                    'fqn' => $symbol->fully_qualified_name,
                    'namespace' => $symbol->namespace,
                    'kind' => $symbol->kind->value,
                    'visibility' => $symbol->visibility?->value,
                ])
                ->all(),
            'currentPage' => $paginator->currentPage(),
            'lastPage' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'search' => $search,
        ];
    }

    /**
     * The Run's Diagrams as `{ type, source, truncated, omittedNote }` (ADR-0003).
     *
     * @return array<int, array<string, mixed>>
     */
    private function diagrams(AnalysisRun $run): array
    {
        return $run->diagrams()
            ->orderBy('type')
            ->get()
            ->map(fn ($diagram): array => [
                'type' => $diagram->type->value,
                'source' => $diagram->source,
                'truncated' => $diagram->truncated,
                'omittedNote' => $diagram->omitted_note,
            ])
            ->values()
            ->all();
    }

    /**
     * The id of the complete Run immediately preceding this one, for the default
     * comparison link, or null when there is nothing earlier to compare against.
     */
    private function previousCompleteRunId(AnalysisRun $run): ?int
    {
        return $run->repository->analysisRuns()
            ->where('status', AnalysisRunStatus::Complete)
            ->where('id', '<', $run->id)
            ->orderByDesc('id')
            ->value('id');
    }

    /**
     * Serialize a computed {@see RunComparison} to the analysis-api.md shape.
     *
     * @return array<string, mixed>
     */
    private function serializeComparison(RunComparison $comparison): array
    {
        return [
            'baseRunId' => $comparison->baseRunId,
            'headRunId' => $comparison->headRunId,
            'symbolChanges' => $this->serializeChangeSet(
                $comparison->symbolChanges,
                fn (Symbol $symbol): array => $this->symbolChangeRef($symbol),
            ),
            'endpointChanges' => $this->serializeChangeSet(
                $comparison->endpointChanges,
                fn (Endpoint $endpoint): array => $this->endpointRef($endpoint),
            ),
            'modelChanges' => $this->serializeChangeSet(
                $comparison->modelChanges,
                fn (AnalyzedModel $model): array => $this->modelRef($model),
            ),
            'metricDeltas' => $comparison->metricDeltas,
        ];
    }

    /**
     * Serialize one dimension's added / removed / changed sets with a per-row
     * mapper; "changed" rows keep both before (base) and after (head) sides.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  RunComparisonChangeSet<TModel>  $changeSet
     * @param  callable(TModel): array<string, mixed>  $ref
     * @return array<string, mixed>
     */
    private function serializeChangeSet(RunComparisonChangeSet $changeSet, callable $ref): array
    {
        return [
            'added' => array_map($ref, $changeSet->added),
            'removed' => array_map($ref, $changeSet->removed),
            'changed' => array_map(fn ($change): array => [
                'key' => $change->key,
                'base' => $ref($change->base),
                'head' => $ref($change->head),
            ], $changeSet->changed),
        ];
    }

    /**
     * A compact handler reference for an Endpoint's controller-action Symbol.
     *
     * @return array{name: string, fqn: string}|null
     */
    private function symbolRef(?Symbol $symbol): ?array
    {
        if ($symbol === null) {
            return null;
        }

        return [
            'name' => $symbol->name,
            'fqn' => $symbol->fully_qualified_name,
        ];
    }

    /**
     * A Symbol row for a comparison change set.
     *
     * @return array<string, mixed>
     */
    private function symbolChangeRef(Symbol $symbol): array
    {
        return [
            'name' => $symbol->name,
            'fqn' => $symbol->fully_qualified_name,
            'kind' => $symbol->kind->value,
            'visibility' => $symbol->visibility?->value,
        ];
    }

    /**
     * An Endpoint row for a comparison change set.
     *
     * @return array<string, mixed>
     */
    private function endpointRef(Endpoint $endpoint): array
    {
        return [
            'httpMethod' => $endpoint->http_method,
            'uri' => $endpoint->uri,
            'handler' => $this->symbolRef($endpoint->handler),
            'middleware' => $endpoint->middleware ?? [],
        ];
    }

    /**
     * A Model row for a comparison change set.
     *
     * @return array<string, mixed>
     */
    private function modelRef(AnalyzedModel $model): array
    {
        return [
            'name' => $model->backingClass->name,
            'fqn' => $model->backingClass->fully_qualified_name,
            'attributes' => $model->getAttribute('attributes') ?? [],
            'relationships' => $model->relationships ?? [],
        ];
    }

    /**
     * Derive a display name ("owner/repo") from a GitHub URL.
     */
    private function deriveName(string $url): string
    {
        return trim((string) parse_url($url, PHP_URL_PATH), '/') ?: $url;
    }
}
