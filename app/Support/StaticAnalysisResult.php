<?php

namespace App\Support;

/**
 * The in-memory product of the parsing & extraction stage (M4): the
 * whole-program {@see SymbolTable} and {@see TypeIndex} that downstream
 * resolution (M5) and framework extraction (M6) consume, the retained
 * {@see ParsedFile} ASTs of the `routes/` directory (route definitions are
 * top-level statements, not Symbols — M6's endpoint extractor needs their trees,
 * kept from the single parse pass so nothing is reparsed), plus the parse
 * {@see ParseGap}s and framework {@see $notes} surfaced as Known Gaps in the
 * report (M9).
 *
 * Symbols and Source Files are persisted to the database during analysis; this
 * transient index is held in memory for the remainder of the Run only. It is
 * mutable in `$notes` alone, which the extraction stage appends to.
 */
class StaticAnalysisResult
{
    /**
     * @param  list<ParseGap>  $gaps
     * @param  list<ParsedFile>  $routeFiles
     * @param  list<string>  $notes  Framework-extraction notes (e.g. unsupported framework), carried to M9.
     */
    public function __construct(
        public readonly SymbolTable $symbolTable,
        public readonly TypeIndex $typeIndex,
        public readonly array $gaps,
        public readonly array $routeFiles = [],
        public array $notes = [],
    ) {}

    /**
     * Record a framework-extraction note to be surfaced in the report's Known
     * Gaps (M9). Never implies the repo has no endpoints/models by silence.
     */
    public function addNote(string $note): void
    {
        $this->notes[] = $note;
    }
}
