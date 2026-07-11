<?php

namespace App\Enums;

/**
 * The kind of Code Map view a Diagram renders as Mermaid source (ADR-0003).
 *
 * The "class" case is named {@see DiagramType::ClassDiagram} because `Class` is
 * a reserved constant name in PHP; the backing value remains `class`.
 */
enum DiagramType: string
{
    case ClassDiagram = 'class';
    case CallGraph = 'call-graph';
    case Model = 'model';
    case RouteMap = 'route-map';
}
