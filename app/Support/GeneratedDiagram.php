<?php

namespace App\Support;

use App\Enums\DiagramType;
use App\Models\Diagram;

/**
 * The in-memory result of rendering one Code Map view as Mermaid, before it is
 * persisted as a {@see Diagram}. Carries the legibility-cap outcome
 * (diagram-format.md): when {@see self::$truncated} is true, {@see self::$omittedNote}
 * always explains what was omitted and why — never a silent truncation (ADR-0003).
 */
final class GeneratedDiagram
{
    public function __construct(
        public DiagramType $type,
        public string $source,
        public bool $truncated = false,
        public ?string $omittedNote = null,
    ) {}
}
