<?php

namespace App\Support;

/**
 * A region of source the parser could not read — a syntax error or otherwise
 * unparseable construct. Recorded (never thrown) so one bad file does not abort
 * the Analysis Run (ADR-0001); surfaced later as a Known Gap in the report.
 */
readonly class ParseGap
{
    public function __construct(
        /** Repo-relative path of the file the gap was found in. */
        public string $path,
        /** 1-based line the parser reported the error on (-1 when unknown). */
        public int $line,
        /** Human-readable description of what could not be parsed. */
        public string $message,
    ) {}
}
