<?php

namespace App\Services;

use App\Contracts\PhpAstParser;
use App\Models\AnalysisRun;
use App\Models\SourceFile;
use App\Models\Symbol;
use App\Support\ExtractedSymbol;
use App\Support\StaticAnalysisResult;
use App\Support\SymbolTable;
use App\Support\TypeIndex;
use Symfony\Component\Finder\Finder;

/**
 * Drives the parsing & Symbol-extraction stage (M4) over a fetched source tree:
 * enumerates every `.php` file, parses each **exactly once** (ADR-0001 — read,
 * never execute), extracts and persists Source Files and Symbols against the
 * Run, and builds the whole-program {@see SymbolTable} and {@see TypeIndex}.
 *
 * The returned {@see StaticAnalysisResult} holds those indexes in memory so M5
 * (resolution) and M6 (extraction) consume the same single parse pass without
 * reparsing.
 */
class StaticAnalyzer
{
    public function __construct(
        private PhpAstParser $parser,
        private SymbolExtractor $extractor,
    ) {}

    /**
     * Analyze the checked-out source tree, persisting results against the Run.
     */
    public function analyze(AnalysisRun $run, string $sourcePath): StaticAnalysisResult
    {
        $symbolTable = new SymbolTable;
        $typeIndex = new TypeIndex;
        $gaps = [];
        $routeFiles = [];

        foreach ($this->phpFiles($sourcePath) as $file) {
            $relativePath = $file->getRelativePathname();
            $code = $file->getContents();

            $sourceFile = $run->sourceFiles()->create([
                'path' => $relativePath,
                'byte_size' => $file->getSize(),
                'line_count' => $this->lineCount($code),
            ]);

            $parsed = $this->parser->parse($code, $relativePath);

            foreach ($parsed->gaps as $gap) {
                $gaps[] = $gap;
            }

            // Route definitions are top-level statements (not Symbols), so retain
            // their ASTs from this single parse pass for M6's endpoint extractor —
            // only the handful of `routes/` files, never every AST (memory).
            if ($this->isRouteFile($relativePath)) {
                $routeFiles[] = $parsed;
            }

            $symbols = $this->extractor->extract($parsed);

            $this->persist($run, $sourceFile, $symbols);

            $symbolTable->addMany($symbols);
            $typeIndex->addMany($symbols);
        }

        return new StaticAnalysisResult($symbolTable, $typeIndex, $gaps, $routeFiles);
    }

    /**
     * Whether a repo-relative path lives in a `routes/` directory (Laravel and
     * many other frameworks keep route definitions there).
     */
    private function isRouteFile(string $relativePath): bool
    {
        $path = str_replace('\\', '/', $relativePath);

        return str_starts_with($path, 'routes/') || str_contains($path, '/routes/');
    }

    /**
     * Every `.php` file under the tree, in a stable order (VCS/dot dirs skipped;
     * symlinks not followed — ADR-0001). No size cap (OQ-8).
     */
    private function phpFiles(string $sourcePath): Finder
    {
        return Finder::create()
            ->files()
            ->name('*.php')
            ->in($sourcePath)
            ->sortByName();
    }

    /**
     * Persist Symbols parent-first, wiring members to their owning type's id.
     *
     * @param  list<ExtractedSymbol>  $symbols
     */
    private function persist(AnalysisRun $run, SourceFile $sourceFile, array $symbols): void
    {
        /** @var array<string, int> $typeIds */
        $typeIds = [];

        foreach ($symbols as $symbol) {
            if ($symbol->isMember()) {
                continue;
            }

            $model = $this->createSymbol($run, $sourceFile, $symbol, null);
            $typeIds[$symbol->fullyQualifiedName] = $model->id;
        }

        foreach ($symbols as $symbol) {
            if (! $symbol->isMember()) {
                continue;
            }

            $this->createSymbol(
                $run,
                $sourceFile,
                $symbol,
                $typeIds[$symbol->parentFqn] ?? null,
            );
        }
    }

    /**
     * Persist a single Symbol row.
     */
    private function createSymbol(
        AnalysisRun $run,
        SourceFile $sourceFile,
        ExtractedSymbol $symbol,
        ?int $parentSymbolId,
    ): Symbol {
        return $sourceFile->symbols()->create([
            'analysis_run_id' => $run->getKey(),
            'kind' => $symbol->kind,
            'name' => $symbol->name,
            'namespace' => $symbol->namespace,
            'fully_qualified_name' => $symbol->fullyQualifiedName,
            'visibility' => $symbol->visibility,
            'parent_symbol_id' => $parentSymbolId,
            'extends' => $symbol->extends,
            'implements' => $symbol->isType() ? $symbol->implements : null,
            'uses_traits' => $symbol->isType() ? $symbol->usesTraits : null,
        ]);
    }

    /**
     * Count the lines in a file's contents (0 for an empty file).
     */
    private function lineCount(string $code): int
    {
        if ($code === '') {
            return 0;
        }

        return substr_count($code, "\n") + (str_ends_with($code, "\n") ? 0 : 1);
    }
}
