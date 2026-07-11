<?php

namespace App\Contracts;

use App\Services\NikicPhpAstParser;
use App\Support\ParsedFile;

/**
 * Turns PHP source text into an AST for extraction, **purely by parsing — never
 * by executing, including, autoloading, or `eval`-ing it** (ADR-0001). Injected
 * (DIP) so the concrete parser (`nikic/php-parser`, ADR-0005) is swappable and
 * extraction can be tested against fixture ASTs.
 *
 * @see NikicPhpAstParser
 */
interface PhpAstParser
{
    /**
     * Parse one file's source into an AST.
     *
     * MUST NOT execute, include, autoload, or eval the source (ADR-0001).
     * MUST NOT throw on syntax errors — they are returned as parse gaps so one
     * bad file does not abort the Run.
     *
     * @param  string  $code  Raw file contents.
     * @param  string  $path  Repo-relative path, for diagnostics.
     */
    public function parse(string $code, string $path): ParsedFile;
}
