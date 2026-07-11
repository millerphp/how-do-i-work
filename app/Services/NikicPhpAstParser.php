<?php

namespace App\Services;

use App\Contracts\PhpAstParser;
use App\Support\ParsedFile;
use App\Support\ParseGap;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * The `nikic/php-parser` implementation of the {@see PhpAstParser} seam
 * (ADR-0005). It **only parses** — it never includes, autoloads, evaluates, or
 * otherwise executes the target source (ADR-0001).
 *
 * Names are resolved to their fully-qualified form (via {@see NameResolver}) so
 * downstream extraction sees absolute references for `extends`/`implements`/type
 * hints regardless of the file's `use` statements. Syntax errors are collected
 * as {@see ParseGap}s rather than thrown, so a single malformed file never
 * aborts the Run. Deterministic: the same bytes yield the same AST + gaps,
 * which the OQ-7 commit cache relies on.
 */
class NikicPhpAstParser implements PhpAstParser
{
    private Parser $parser;

    public function __construct(?Parser $parser = null)
    {
        $this->parser = $parser ?? (new ParserFactory)->createForNewestSupportedVersion();
    }

    /**
     * Parse source to an AST, recording (never throwing) syntax errors as gaps.
     */
    public function parse(string $code, string $path): ParsedFile
    {
        $errorHandler = new Collecting;

        $ast = $this->parser->parse($code, $errorHandler) ?? [];

        if ($ast !== []) {
            $traverser = new NodeTraverser(new NameResolver);
            $ast = $traverser->traverse($ast);
        }

        $gaps = [];

        foreach ($errorHandler->getErrors() as $error) {
            $gaps[] = new ParseGap($path, $error->getStartLine(), $error->getRawMessage());
        }

        return new ParsedFile($path, array_values($ast), $gaps);
    }
}
