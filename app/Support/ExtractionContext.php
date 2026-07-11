<?php

namespace App\Support;

use App\Models\AnalysisRun;
use App\Models\Symbol;

/**
 * Everything a framework extractor needs, all already built — extractors resolve
 * against the whole-program indexes and the retained route-file ASTs; they never
 * re-parse or execute the target (ADR-0001/0007).
 *
 * `$symbolIds` maps every persisted Symbol's fully-qualified name to its database
 * id, so a resolved handler/backing class links to a real {@see Symbol}
 * row (the same id-binding the Call Graph uses).
 */
readonly class ExtractionContext
{
    /**
     * @param  list<ParsedFile>  $routeFiles  Retained ASTs of files under `routes/` (single parse pass — no reparse).
     * @param  array<string, int>  $symbolIds  Fully-qualified Symbol name => persisted Symbol id.
     */
    public function __construct(
        public AnalysisRun $run,
        public SymbolTable $symbols,
        public TypeIndex $types,
        public string $sourcePath,
        public array $routeFiles,
        public FrameworkSet $detected,
        public array $symbolIds,
    ) {}

    /**
     * The persisted Symbol id for a fully-qualified name, or null when the
     * referenced Symbol is not in source (e.g. a vendor controller).
     */
    public function symbolId(?string $fullyQualifiedName): ?int
    {
        if ($fullyQualifiedName === null) {
            return null;
        }

        return $this->symbolIds[ltrim($fullyQualifiedName, '\\')] ?? null;
    }
}
