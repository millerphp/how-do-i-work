<?php

namespace App\Services;

use App\Contracts\EndpointExtractor;
use App\Contracts\FrameworkDetector;
use App\Contracts\ModelExtractor;
use App\Models\AnalysisRun;
use App\Models\Symbol;
use App\Support\ExtractionContext;
use App\Support\StaticAnalysisResult;

/**
 * The framework-extraction registry (M6, ADR-0007): detects the Repository's
 * framework(s), then runs every registered {@see EndpointExtractor} /
 * {@see ModelExtractor} whose framework is present, unioning and persisting their
 * results against the Run. Consumes the in-memory {@see StaticAnalysisResult} from
 * the single parse pass — no reparse, no execution (ADR-0001).
 *
 * When no supported framework is detected it records a note (surfaced in the
 * report's Known Gaps) rather than implying the repo has no endpoints/models by
 * silence.
 */
class FrameworkExtractor
{
    /**
     * @param  list<EndpointExtractor>  $endpointExtractors
     * @param  list<ModelExtractor>  $modelExtractors
     */
    public function __construct(
        private FrameworkDetector $detector,
        private array $endpointExtractors,
        private array $modelExtractors,
    ) {}

    /**
     * Detect the framework, extract Endpoints and Models, and persist them.
     */
    public function extract(AnalysisRun $run, StaticAnalysisResult $analysis, string $sourcePath): void
    {
        $detected = $this->detector->detect($sourcePath, $analysis->symbolTable);

        if ($detected->isEmpty()) {
            $analysis->addNote('No supported framework detected — no endpoints or models were extracted.');

            return;
        }

        $context = new ExtractionContext(
            run: $run,
            symbols: $analysis->symbolTable,
            types: $analysis->typeIndex,
            sourcePath: $sourcePath,
            routeFiles: $analysis->routeFiles,
            detected: $detected,
            symbolIds: $this->symbolIds($run),
        );

        foreach ($this->endpointExtractors as $extractor) {
            if (! $detected->has($extractor->framework())) {
                continue;
            }

            foreach ($extractor->extract($context) as $endpoint) {
                $endpoint->save();
            }
        }

        foreach ($this->modelExtractors as $extractor) {
            if (! $detected->has($extractor->framework())) {
                continue;
            }

            foreach ($extractor->extract($context) as $model) {
                $model->save();
            }
        }
    }

    /**
     * Map every persisted Symbol's fully-qualified name to its id, so extracted
     * handlers/backing classes link to real Symbol rows (as the Call Graph does).
     *
     * @return array<string, int>
     */
    private function symbolIds(AnalysisRun $run): array
    {
        /** @var array<string, int> $ids */
        $ids = [];

        $run->symbols()
            ->get(['id', 'fully_qualified_name'])
            ->each(function (Symbol $symbol) use (&$ids): void {
                $ids[$symbol->fully_qualified_name] = $symbol->id;
            });

        return $ids;
    }
}
