<?php

namespace App\Jobs;

use App\Contracts\SourceFetcher;
use App\Enums\AnalysisRunStatus;
use App\Exceptions\SourceFetchException;
use App\Models\AnalysisRun;
use App\Services\CallGraphBuilder;
use App\Services\Diagrams\DiagramGenerator;
use App\Services\FrameworkExtractor;
use App\Services\MetricsCalculator;
use App\Services\ReportGenerator;
use App\Services\StaticAnalyzer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs the full analysis pipeline for one Analysis Run on the queue (ADR-0006):
 * fetch + pin commit → parse & extract Symbols (M4) → resolve the Call Graph
 * (M5) → extract framework Endpoints & Models (M6) → compute Metrics (M7) →
 * render Diagrams (M8) → compile the Onboarding Report (M9), ending at
 * `complete`. On a fetch failure the Run is marked `failed` with a readable
 * error.
 *
 * Carries the owning `user_id` (ADR-0002/0006) so results are attributed to the
 * User even though ownership on the Run itself traces through the Repository.
 *
 * Commit cache (OQ-7): the earlier short-circuit — which marked a *new* Run
 * `complete` when a prior complete Run shared the commit SHA — has been removed.
 * It violated the invariant that a Run is never `complete` without a real Code
 * Map + report (it produced an empty complete Run). We instead recompute: the
 * analysis is a deterministic pure function of the source at a pinned SHA
 * (ADR-0001), so re-running the same commit yields the same Code Map and report.
 * Recomputing is the simpler correct fix for the POC than copying every derived
 * row of the cached Run onto the new one; a caching optimisation can layer back
 * on later without ever emitting an empty complete Run.
 */
class ProcessAnalysisRun implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct(
        public AnalysisRun $analysisRun,
        public int $userId,
    ) {}

    /**
     * Fetch the source, parse & extract Symbols (M4), resolve the Call Graph
     * (M5), extract framework Endpoints & Models (M6), compute Metrics (M7),
     * render Diagrams (M8), compile the Onboarding Report (M9), and mark the Run
     * `complete`.
     */
    public function handle(SourceFetcher $fetcher, StaticAnalyzer $analyzer, CallGraphBuilder $callGraph, ?FrameworkExtractor $frameworkExtractor = null): void
    {
        $frameworkExtractor ??= app(FrameworkExtractor::class);

        $run = $this->analysisRun;

        $run->update([
            'status' => AnalysisRunStatus::Reading,
            'started_at' => now(),
        ]);

        try {
            $fetched = $fetcher->fetch($run->repository->url, $run->ref);
        } catch (SourceFetchException $exception) {
            $this->markFailed($exception->getMessage());

            return;
        }

        $run->commit_sha = $fetched->commitSha;
        $run->save();

        // --- Mapping phase: build the whole Code Map from a single parse pass. ---
        $run->update(['status' => AnalysisRunStatus::Mapping]);

        // M4 — parse every .php file once and hold the whole-program indexes in
        // memory so M5/M6 reuse them without reparsing.
        $analysis = $analyzer->analyze($run, $fetched->path);

        // M5 — resolve call sites against the whole-program index and persist the
        // Call Graph (ADR-0004). Runs on the same in-memory $analysis; no reparse.
        $callGraph->build($run, $analysis->symbolTable, $analysis->typeIndex);

        // M6 — detect the framework and extract Endpoints & Models from the same
        // in-memory $analysis (ADR-0007). Records a Known-Gaps note when no
        // supported framework is detected. No reparse, no execution (ADR-0001).
        $frameworkExtractor->extract($run, $analysis, $fetched->path);

        // M7 — compute summary Metrics over the now-persisted Code Map.
        app(MetricsCalculator::class)->calculate($run);

        // --- Diagramming phase: render Mermaid diagrams from the Code Map (ADR-0003). ---
        $run->update(['status' => AnalysisRunStatus::Diagramming]);
        app(DiagramGenerator::class)->generate($run);

        // M9 — compile the Onboarding Report from the persisted Code Map plus the
        // in-memory parse gaps / framework notes (only surfaced here). Diagrams
        // embed by their persisted source, so nothing is re-rendered (ADR-0003).
        app(ReportGenerator::class)->generate($run, $analysis);

        // A Run only becomes `complete` once it has a real Code Map AND a report;
        // this is the sole place `complete` + `finished_at` are set on success.
        $run->update([
            'status' => AnalysisRunStatus::Complete,
            'finished_at' => now(),
        ]);
    }

    /**
     * Mark the Run failed with a human-readable reason.
     */
    protected function markFailed(string $reason): void
    {
        $this->analysisRun->update([
            'status' => AnalysisRunStatus::Failed,
            'error' => $reason,
            'finished_at' => now(),
        ]);
    }

    /**
     * Record the failure if the job itself throws unexpectedly.
     */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed($exception?->getMessage() ?? 'Analysis failed unexpectedly.');
    }
}
