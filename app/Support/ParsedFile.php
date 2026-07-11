<?php

namespace App\Support;

use App\Contracts\PhpAstParser;
use PhpParser\Node;

/**
 * The result of parsing one file's source into an AST — the sole product of the
 * {@see PhpAstParser} seam. Purely the parse tree plus any gaps;
 * the source is never executed (ADR-0001).
 */
readonly class ParsedFile
{
    /**
     * @param  list<Node>  $ast  Top-level AST nodes (empty when wholly unparseable).
     * @param  list<ParseGap>  $gaps  Syntax errors / unparseable regions.
     */
    public function __construct(
        /** Repo-relative path, for diagnostics. */
        public string $path,
        public array $ast,
        public array $gaps,
    ) {}

    /**
     * Whether the file parsed cleanly, with no recorded gaps.
     */
    public function isParseable(): bool
    {
        return $this->gaps === [];
    }
}
