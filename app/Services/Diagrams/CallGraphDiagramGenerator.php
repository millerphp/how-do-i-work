<?php

namespace App\Services\Diagrams;

use App\Enums\DiagramType;
use App\Enums\ResolutionKind;
use App\Models\AnalysisRun;
use App\Models\CallEdge;
use App\Support\GeneratedDiagram;
use App\Support\Mermaid;
use App\Support\MermaidNodeIds;

/**
 * Renders a Run's Call Edges as a Mermaid `flowchart` (diagram-format.md). Edge
 * style encodes the Resolution Kind — `polymorphic` is dotted-labelled, and the
 * `unresolved`/`external` residue (null callee) is routed to a distinct terminal
 * node rather than dropped (ADR-0004).
 *
 * Full call graphs can be huge, so rendering is capped at {@see self::MAX_EDGES}
 * edges. When the cap bites, the result is flagged truncated with a human note —
 * never a silent truncation (ADR-0003).
 */
class CallGraphDiagramGenerator
{
    /** Maximum Call Edges rendered before the graph is capped for legibility. */
    public const MAX_EDGES = 150;

    public function generate(AnalysisRun $run): GeneratedDiagram
    {
        $total = $run->callEdges()->count();

        if ($total === 0) {
            return new GeneratedDiagram(
                DiagramType::CallGraph,
                "flowchart TD\n    empty[\"No call edges found\"]",
            );
        }

        $edges = $run->callEdges()
            ->with(['caller', 'callee'])
            ->orderBy('id')
            ->limit(self::MAX_EDGES)
            ->get();

        $ids = new MermaidNodeIds;
        $declarations = [];
        $lines = [];
        $terminalsDeclared = [];

        $declareSymbol = function (int $symbolId, string $fqn) use ($ids, &$declarations): string {
            $key = 'sym:'.$symbolId;

            if (! $ids->has($key)) {
                $id = $ids->for($key);
                $declarations[] = "    {$id}".Mermaid::label($fqn);

                return $id;
            }

            return $ids->for($key);
        };

        $declareTerminal = function (string $id, string $text) use (&$declarations, &$terminalsDeclared): void {
            if (! isset($terminalsDeclared[$id])) {
                $terminalsDeclared[$id] = true;
                $declarations[] = "    {$id}([".Mermaid::label($text).'])';
            }
        };

        foreach ($edges as $edge) {
            /** @var CallEdge $edge */
            $callerId = $declareSymbol($edge->caller_symbol_id, $edge->caller->fully_qualified_name);

            if ($edge->callee !== null) {
                $calleeId = $declareSymbol($edge->callee_symbol_id, $edge->callee->fully_qualified_name);

                $lines[] = $edge->resolution === ResolutionKind::Polymorphic
                    ? "    {$callerId} -. polymorphic .-> {$calleeId}"
                    : "    {$callerId} --> {$calleeId}";

                continue;
            }

            // Null callee: route the unresolved/external residue to a shared,
            // clearly-labelled terminal node so it is never silently dropped.
            if ($edge->resolution === ResolutionKind::External) {
                $declareTerminal('externalCalls', 'External calls');
                $lines[] = "    {$callerId} -. external .-> externalCalls";
            } else {
                $declareTerminal('unresolvedCalls', 'Unresolved calls');
                $lines[] = "    {$callerId} -. unresolved .-> unresolvedCalls";
            }
        }

        $source = "flowchart TD\n".implode("\n", array_merge($declarations, $lines));

        $truncated = $total > self::MAX_EDGES;
        $omittedNote = null;

        if ($truncated) {
            $omitted = $total - self::MAX_EDGES;
            $omittedNote = 'Showing the first '.self::MAX_EDGES." of {$total} call edges; {$omitted} were omitted to keep the graph legible.";
        }

        return new GeneratedDiagram(DiagramType::CallGraph, $source, $truncated, $omittedNote);
    }
}
