<?php

namespace App\Services\Diagrams;

use App\Jobs\ProcessAnalysisRun;
use App\Models\AnalysisRun;
use App\Models\Diagram;
use App\Support\GeneratedDiagram;

/**
 * Coordinates the diagramming stage (diagram-generation.md): renders all four
 * Mermaid views of a Run's Code Map and persists each as a {@see Diagram}.
 *
 * The orchestrator ({@see ProcessAnalysisRun}) calls {@see self::generate()}
 * during the `diagramming` stage. Persistence is idempotent — re-running a Run
 * updates its one Diagram per type in place rather than accumulating duplicates.
 */
class DiagramGenerator
{
    public function __construct(
        private ClassDiagramGenerator $classDiagram,
        private CallGraphDiagramGenerator $callGraph,
        private ModelDiagramGenerator $model,
        private RouteMapDiagramGenerator $routeMap,
    ) {}

    /**
     * Generate and persist the class, call-graph, model, and route-map Diagrams
     * for a Run from its already-persisted Code Map (no reparse).
     */
    public function generate(AnalysisRun $run): void
    {
        $diagrams = [
            $this->classDiagram->generate($run),
            $this->callGraph->generate($run),
            $this->model->generate($run),
            $this->routeMap->generate($run),
        ];

        foreach ($diagrams as $diagram) {
            $this->persist($run, $diagram);
        }
    }

    /**
     * Upsert a single generated Diagram, keyed by its type so re-runs stay idempotent.
     */
    private function persist(AnalysisRun $run, GeneratedDiagram $diagram): void
    {
        $run->diagrams()->updateOrCreate(
            ['type' => $diagram->type],
            [
                'source' => $diagram->source,
                'truncated' => $diagram->truncated,
                'omitted_note' => $diagram->omittedNote,
            ],
        );
    }
}
