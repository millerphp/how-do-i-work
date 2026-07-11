<?php

namespace App\Services;

use App\Models\AnalysisRun;
use App\Models\CallEdge;
use App\Models\Symbol;
use App\Support\CallSiteVisitor;
use App\Support\ExtractedSymbol;
use App\Support\ResolutionScope;
use App\Support\ResolvedCall;
use App\Support\SymbolTable;
use App\Support\TypeIndex;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeTraverser;

/**
 * Assembles the Call Graph (M5, ADR-0004): for every caller Symbol with an AST
 * body it resolves each call site via {@see CallResolver} and persists a
 * {@see CallEdge} per resolved call — mapping caller and callee back to the Run's
 * persisted Symbol ids. `external`/`unresolved` edges keep a null callee but
 * always record their call site, so the runtime-only residue is enumerated, never
 * dropped (ADR-0001). Self-recursive calls become self-edges.
 */
class CallGraphBuilder
{
    /**
     * Resolve and persist the Call Graph for a Run from its whole-program indexes.
     *
     * The {@see SymbolTable}/{@see TypeIndex} are per-Run runtime objects (built by
     * {@see StaticAnalyzer}), so the resolvers are constructed over them here rather
     * than container-injected — realizing the two-pass engine (index, then resolve).
     */
    public function build(AnalysisRun $run, SymbolTable $symbols, TypeIndex $types): void
    {
        $inference = new TypeInference($symbols, $types);
        $resolver = new CallResolver($symbols, $inference);

        $index = $this->symbolIndex($run);

        /** @var list<array<string, mixed>> $rows */
        $rows = [];
        $now = now();

        $callers = $symbols->methods()->merge($symbols->functions());

        foreach ($callers as $caller) {
            $body = $this->bodyStatements($caller);
            $callerRef = $index[$caller->fullyQualifiedName] ?? null;

            if ($body === [] || $callerRef === null) {
                continue;
            }

            $scope = $this->scopeFor($caller, $symbols, $inference, $callerRef['path']);

            foreach ($this->resolveBody($body, $scope, $resolver, $inference) as $call) {
                $rows[] = [
                    'analysis_run_id' => $run->getKey(),
                    'caller_symbol_id' => $callerRef['id'],
                    'callee_symbol_id' => $call->calleeFqn !== null
                        ? ($index[$call->calleeFqn]['id'] ?? null)
                        : null,
                    'resolution' => $call->kind->value,
                    'call_site_path' => $call->site->path,
                    'call_site_line' => $call->site->line,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($rows !== []) {
            CallEdge::insert($rows);
        }
    }

    /**
     * Map every persisted Symbol's fully-qualified name to its id and source path,
     * so resolved caller/callee FQNs bind to the Run's Symbol rows.
     *
     * @return array<string, array{id: int, path: string}>
     */
    private function symbolIndex(AnalysisRun $run): array
    {
        /** @var array<string, array{id: int, path: string}> $index */
        $index = [];

        $run->symbols()
            ->with('sourceFile:id,path')
            ->get(['id', 'fully_qualified_name', 'source_file_id'])
            ->each(function (Symbol $symbol) use (&$index): void {
                $index[$symbol->fully_qualified_name] = [
                    'id' => $symbol->id,
                    'path' => $symbol->sourceFile->path,
                ];
            });

        return $index;
    }

    /**
     * Build the inference scope for a caller: `$this`'s owner type, the parent
     * class type, and seeded parameter types.
     */
    private function scopeFor(ExtractedSymbol $caller, SymbolTable $symbols, TypeInference $inference, string $path): ResolutionScope
    {
        $thisType = $caller->parentFqn;
        $parentType = null;

        if ($thisType !== null) {
            $extends = $symbols->findType($thisType)?->extends;
            $parentType = $extends !== null ? ltrim($extends, '\\') : null;
        }

        $scope = new ResolutionScope($thisType, $parentType, $caller->fullyQualifiedName, $path);

        foreach ($caller->parameterTypes as $name => $types) {
            $scope->setVariable($name, $inference->resolveTypeStrings($types, $scope));
        }

        return $scope;
    }

    /**
     * The statements of a caller's body (empty for abstract/interface methods).
     *
     * @return list<Stmt>
     */
    private function bodyStatements(ExtractedSymbol $caller): array
    {
        $node = $caller->node;

        if ($node instanceof ClassMethod || $node instanceof Function_) {
            return array_values($node->stmts ?? []);
        }

        return [];
    }

    /**
     * Resolve every call site in a body, tracking assignment flow across it.
     *
     * @param  list<Stmt>  $statements
     * @return list<ResolvedCall>
     */
    private function resolveBody(array $statements, ResolutionScope $scope, CallResolver $resolver, TypeInference $inference): array
    {
        $visitor = new CallSiteVisitor($resolver, $inference, $scope);

        (new NodeTraverser($visitor))->traverse($statements);

        return $visitor->resolvedCalls();
    }
}
