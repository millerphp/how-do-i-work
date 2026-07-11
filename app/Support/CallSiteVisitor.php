<?php

namespace App\Support;

use App\Services\CallResolver;
use App\Services\TypeInference;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeVisitorAbstract;

/**
 * Walks a method/function body in source order, resolving every call site to
 * {@see ResolvedCall}s and threading best-effort local assignment flow through
 * the {@see ResolutionScope}: `$var = <expr>` updates the variable's tracked type
 * before any later statement that uses it. Reads the AST only (ADR-0001).
 */
class CallSiteVisitor extends NodeVisitorAbstract
{
    /** @var list<ResolvedCall> */
    private array $calls = [];

    public function __construct(
        private readonly CallResolver $resolver,
        private readonly TypeInference $inference,
        private readonly ResolutionScope $scope,
    ) {}

    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof Assign && $node->var instanceof Variable && is_string($node->var->name)) {
            $this->scope->setVariable($node->var->name, $this->inference->typeOf($node->expr, $this->scope)->all());
        }

        if ($this->isCallSite($node)) {
            foreach ($this->resolver->resolve($node, $this->scope) as $call) {
                $this->calls[] = $call;
            }
        }

        return null;
    }

    /**
     * The call sites resolved during traversal, in source order.
     *
     * @return list<ResolvedCall>
     */
    public function resolvedCalls(): array
    {
        return $this->calls;
    }

    /**
     * Whether a node is a resolvable call site (function, static, or instance call).
     */
    private function isCallSite(Node $node): bool
    {
        return $node instanceof FuncCall
            || $node instanceof StaticCall
            || $node instanceof MethodCall
            || $node instanceof NullsafeMethodCall;
    }
}
