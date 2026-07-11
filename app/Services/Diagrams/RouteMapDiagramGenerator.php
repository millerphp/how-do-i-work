<?php

namespace App\Services\Diagrams;

use App\Enums\DiagramType;
use App\Models\AnalysisRun;
use App\Models\Endpoint;
use App\Support\GeneratedDiagram;
use App\Support\Mermaid;
use App\Support\MermaidNodeIds;

/**
 * Renders a Run's Endpoints as a Mermaid `flowchart` (diagram-format.md): each
 * Endpoint (method + uri) links to its handler Symbol. Closure-handled routes
 * have no handler Symbol, so their node is shown unlinked (endpoint-mapping.md).
 */
class RouteMapDiagramGenerator
{
    public function generate(AnalysisRun $run): GeneratedDiagram
    {
        $endpoints = $run->endpoints()
            ->with('handler')
            ->orderBy('id')
            ->get();

        if ($endpoints->isEmpty()) {
            return new GeneratedDiagram(
                DiagramType::RouteMap,
                "flowchart LR\n    empty[\"No endpoints found\"]",
            );
        }

        $ids = new MermaidNodeIds;
        $declarations = [];
        $lines = [];

        foreach ($endpoints as $index => $endpoint) {
            /** @var Endpoint $endpoint */
            $endpointId = 'e'.($index + 1);
            $declarations[] = "    {$endpointId}".Mermaid::label($endpoint->http_method.' '.$endpoint->uri);

            if ($endpoint->handler === null) {
                // Closure handler: the Endpoint node is shown unlinked.
                continue;
            }

            $handlerKey = 'sym:'.$endpoint->handler_symbol_id;
            $handlerId = $ids->for($handlerKey);

            if (! isset($declarations['h:'.$handlerKey])) {
                $declarations['h:'.$handlerKey] = "    {$handlerId}".Mermaid::label($endpoint->handler->fully_qualified_name);
            }

            $lines[] = "    {$endpointId} --> {$handlerId}";
        }

        $source = "flowchart LR\n".implode("\n", array_merge(array_values($declarations), $lines));

        return new GeneratedDiagram(DiagramType::RouteMap, $source);
    }
}
