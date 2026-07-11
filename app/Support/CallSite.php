<?php

namespace App\Support;

/**
 * Where a call happens: the file path, line, and the fully-qualified name of the
 * caller Symbol. Always recorded — even for `unresolved`/`external` calls — so the
 * runtime-only residue is enumerated rather than dropped (ADR-0001/0004).
 */
readonly class CallSite
{
    public function __construct(
        public string $path,
        public int $line,
        public string $callerFqn,
    ) {}
}
