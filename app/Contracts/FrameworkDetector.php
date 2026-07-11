<?php

namespace App\Contracts;

use App\Support\ExtractionContext;
use App\Support\FrameworkSet;
use App\Support\SymbolTable;

/**
 * Identifies the framework(s) a Repository uses, from static signals only —
 * `composer.json` requires, marker files (e.g. `artisan`), and base-class /
 * namespace conventions in the Symbol Table. Reading `composer.json` is reading
 * data, not executing it (ADR-0001).
 *
 * Note: the interface takes the source path and Symbol Table directly rather than
 * an {@see ExtractionContext} (as the interface spec sketches),
 * because detection *produces* the `detected` set the context carries — feeding it
 * its own output would be circular. The context is assembled once detection has run.
 */
interface FrameworkDetector
{
    public function detect(string $sourcePath, SymbolTable $symbols): FrameworkSet;
}
