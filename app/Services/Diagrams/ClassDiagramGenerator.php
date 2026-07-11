<?php

namespace App\Services\Diagrams;

use App\Enums\DiagramType;
use App\Enums\SymbolKind;
use App\Models\AnalysisRun;
use App\Models\Symbol;
use App\Support\GeneratedDiagram;
use App\Support\Mermaid;
use App\Support\MermaidNodeIds;

/**
 * Renders a Run's type Symbols as a Mermaid `classDiagram` (diagram-format.md):
 * `extends` as inheritance (`<|--`), `implements` as realization (`<|..`), and
 * `uses_traits` as a `uses` dependency (`..>`). Targets that are not themselves
 * in-source Symbols (e.g. a framework base class) still get a node so the
 * relationship stays visible.
 */
class ClassDiagramGenerator
{
    /** Symbol kinds that participate as classes/nodes in the diagram. */
    private const TYPE_KINDS = [
        SymbolKind::ClassKind,
        SymbolKind::Interface,
        SymbolKind::Trait,
        SymbolKind::Enum,
    ];

    public function generate(AnalysisRun $run): GeneratedDiagram
    {
        $types = $run->symbols()
            ->whereIn('kind', self::TYPE_KINDS)
            ->orderBy('fully_qualified_name')
            ->get();

        if ($types->isEmpty()) {
            return new GeneratedDiagram(
                DiagramType::ClassDiagram,
                "classDiagram\n    class NoTypes[\"No types found\"]",
            );
        }

        $ids = new MermaidNodeIds;
        $declarations = [];
        $relations = [];

        $declare = function (string $fqn) use ($ids, &$declarations): string {
            if (! $ids->has($fqn)) {
                $id = $ids->for($fqn);
                $declarations[] = "    class {$id}".Mermaid::label($fqn);

                return $id;
            }

            return $ids->for($fqn);
        };

        foreach ($types as $type) {
            /** @var Symbol $type */
            $typeId = $declare($type->fully_qualified_name);

            if ($type->extends !== null) {
                $parentId = $declare($type->extends);
                $relations[] = "    {$parentId} <|-- {$typeId}";
            }

            foreach ($type->implements ?? [] as $interface) {
                $interfaceId = $declare($interface);
                $relations[] = "    {$interfaceId} <|.. {$typeId}";
            }

            foreach ($type->uses_traits ?? [] as $trait) {
                $traitId = $declare($trait);
                $relations[] = "    {$typeId} ..> {$traitId} : uses";
            }
        }

        $source = "classDiagram\n".implode("\n", array_merge($declarations, $relations));

        return new GeneratedDiagram(DiagramType::ClassDiagram, $source);
    }
}
