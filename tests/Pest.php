<?php

use App\Services\CallResolver;
use App\Services\NikicPhpAstParser;
use App\Services\SymbolExtractor;
use App\Services\TypeInference;
use App\Support\CallSiteVisitor;
use App\Support\ExtractedSymbol;
use App\Support\ResolutionScope;
use App\Support\ResolvedCall;
use App\Support\SymbolTable;
use App\Support\TypeIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeTraverser;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Absolute path to the committed source tree used by the parsing/extraction tests.
 */
function analysisTreePath(): string
{
    return __DIR__.'/Support/fixtures/analysis-tree';
}

/**
 * Parse and extract every Symbol in the analysis fixture tree, keyed by FQN.
 *
 * @return Collection<string, ExtractedSymbol>
 */
function extractedSymbols(): Collection
{
    $parser = new NikicPhpAstParser;
    $extractor = new SymbolExtractor;

    $symbols = collect();

    foreach (Finder::create()->files()->name('*.php')->in(analysisTreePath()) as $file) {
        $parsed = $parser->parse($file->getContents(), $file->getRelativePathname());
        $symbols = $symbols->merge($extractor->extract($parsed));
    }

    return $symbols->keyBy('fullyQualifiedName');
}

/**
 * Absolute path to the committed source tree used by the Call Graph tests.
 */
function callGraphTreePath(): string
{
    return __DIR__.'/Support/fixtures/call-graph';
}

/**
 * Resolve every call site in a caller's body against the whole call-graph
 * fixture tree (whole-program, no database) — the standalone core M5 resolves.
 *
 * @return list<ResolvedCall>
 */
function resolveCallsFor(string $callerFqn): array
{
    $parser = new NikicPhpAstParser;
    $extractor = new SymbolExtractor;

    $table = new SymbolTable;
    $index = new TypeIndex;

    /** @var Collection<string, ExtractedSymbol> $byFqn */
    $byFqn = collect();

    foreach (Finder::create()->files()->name('*.php')->in(callGraphTreePath()) as $file) {
        $symbols = $extractor->extract($parser->parse($file->getContents(), $file->getRelativePathname()));
        $table->addMany($symbols);
        $index->addMany($symbols);

        foreach ($symbols as $symbol) {
            $byFqn[$symbol->fullyQualifiedName] = $symbol;
        }
    }

    $inference = new TypeInference($table, $index);
    $resolver = new CallResolver($table, $inference);

    $caller = $byFqn[$callerFqn];
    $node = $caller->node;
    $statements = ($node instanceof ClassMethod || $node instanceof Function_)
        ? ($node->stmts ?? [])
        : [];

    $parentType = $caller->parentFqn !== null ? $table->findType($caller->parentFqn)?->extends : null;

    $scope = new ResolutionScope(
        $caller->parentFqn,
        $parentType,
        $caller->fullyQualifiedName,
        'src/fixture.php',
    );

    foreach ($caller->parameterTypes as $name => $types) {
        $scope->setVariable($name, $inference->resolveTypeStrings($types, $scope));
    }

    $visitor = new CallSiteVisitor($resolver, $inference, $scope);
    (new NodeTraverser($visitor))->traverse($statements);

    return $visitor->resolvedCalls();
}
