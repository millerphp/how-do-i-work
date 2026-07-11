<?php

namespace App\Services;

use App\Enums\ResolutionKind;
use App\Enums\SymbolKind;
use App\Support\CallSite;
use App\Support\ExtractedSymbol;
use App\Support\ResolutionScope;
use App\Support\ResolvedCall;
use App\Support\SymbolTable;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;

/**
 * Resolves a call site to zero or more callee Symbols, each tagged with the
 * {@see ResolutionKind} that describes how it was resolved (ADR-0004, under
 * ADR-0001). Handles free-function calls, static calls (incl.
 * `self`/`static`/`parent`), and instance calls, inferring the receiver's type
 * via {@see TypeInference}. Interface/abstract receivers fan out to every
 * in-source implementer (`polymorphic`); genuinely runtime-only calls yield a
 * single `unresolved` result carrying the call site — never a fabricated edge.
 */
class CallResolver
{
    /**
     * Runtime dispatch builtins whose target is only knowable at runtime; recorded
     * as `unresolved` residue rather than resolved (ADR-0001).
     *
     * @var list<string>
     */
    private const array RUNTIME_DISPATCH = ['call_user_func', 'call_user_func_array'];

    public function __construct(
        private SymbolTable $symbols,
        private TypeInference $inference,
    ) {}

    /**
     * Resolve a single call-site node.
     *
     * @return list<ResolvedCall>
     */
    public function resolve(Node $callSite, ResolutionScope $scope): array
    {
        $site = new CallSite($scope->callSitePath, $callSite->getStartLine(), $scope->callerFqn);

        return match (true) {
            $callSite instanceof FuncCall => $this->resolveFunctionCall($callSite, $site),
            $callSite instanceof StaticCall => $this->resolveStaticCall($callSite, $scope, $site),
            $callSite instanceof MethodCall,
            $callSite instanceof NullsafeMethodCall => $this->resolveMethodCall($callSite, $scope, $site),
            default => [],
        };
    }

    /**
     * Resolve a free-function call: `direct` when the function is in source,
     * `external` when it is a vendor/builtin function, `unresolved` when the name
     * is computed at runtime.
     *
     * @return list<ResolvedCall>
     */
    private function resolveFunctionCall(FuncCall $call, CallSite $site): array
    {
        if (! $call->name instanceof Name) {
            return [new ResolvedCall(null, ResolutionKind::Unresolved, $site)];
        }

        if (in_array(strtolower($call->name->toString()), self::RUNTIME_DISPATCH, true)) {
            return [new ResolvedCall(null, ResolutionKind::Unresolved, $site)];
        }

        foreach ($this->functionCandidates($call->name) as $candidate) {
            $function = $this->symbols->findFunction($candidate);

            if ($function !== null) {
                return [new ResolvedCall($function->fullyQualifiedName, ResolutionKind::Direct, $site)];
            }
        }

        return [new ResolvedCall(null, ResolutionKind::External, $site)];
    }

    /**
     * Resolve a static call `Foo::bar()` (incl. `self`/`static`/`parent`):
     * `direct` when resolvable in source, `external` when the class/method is
     * vendor code, `unresolved` when the class or method is computed at runtime.
     *
     * @return list<ResolvedCall>
     */
    private function resolveStaticCall(StaticCall $call, ResolutionScope $scope, CallSite $site): array
    {
        if (! $call->name instanceof Identifier || ! $call->class instanceof Name) {
            return [new ResolvedCall(null, ResolutionKind::Unresolved, $site)];
        }

        $classFqn = $this->inference->resolveClassName($call->class, $scope);

        if ($classFqn === null) {
            return [new ResolvedCall(null, ResolutionKind::Unresolved, $site)];
        }

        $member = $this->symbols->memberOf($classFqn, $call->name->toString());

        if ($member !== null) {
            return [new ResolvedCall($member->fullyQualifiedName, ResolutionKind::Direct, $site)];
        }

        return [new ResolvedCall(null, ResolutionKind::External, $site)];
    }

    /**
     * Resolve an instance call `$obj->bar()` from the receiver's inferred type:
     * `direct` for `$this`/`new X`, `inferred` for other typed receivers,
     * `polymorphic` fan-out for interface/abstract receivers, `external` for
     * vendor receivers, `unresolved` when nothing about the receiver is known or
     * the method name is computed at runtime.
     *
     * @return list<ResolvedCall>
     */
    private function resolveMethodCall(MethodCall|NullsafeMethodCall $call, ResolutionScope $scope, CallSite $site): array
    {
        if (! $call->name instanceof Identifier) {
            return [new ResolvedCall(null, ResolutionKind::Unresolved, $site)];
        }

        $method = $call->name->toString();
        $receiverTypes = $this->inference->typeOf($call->var, $scope);

        if ($receiverTypes->isEmpty()) {
            return [new ResolvedCall(null, ResolutionKind::Unresolved, $site)];
        }

        $directReceiver = $this->isDirectReceiver($call->var);

        /** @var array<string, ResolvedCall> $edges */
        $edges = [];

        foreach ($receiverTypes->all() as $typeFqn) {
            $type = $this->symbols->findType($typeFqn);

            if ($type === null) {
                $this->collect($edges, new ResolvedCall(null, ResolutionKind::External, $site));

                continue;
            }

            if ($this->isPolymorphic($type)) {
                $this->collectPolymorphic($edges, $typeFqn, $method, $site);

                continue;
            }

            $member = $this->symbols->memberOf($typeFqn, $method);

            if ($member === null) {
                $this->collect($edges, new ResolvedCall(null, ResolutionKind::External, $site));

                continue;
            }

            $kind = $directReceiver ? ResolutionKind::Direct : ResolutionKind::Inferred;
            $this->collect($edges, new ResolvedCall($member->fullyQualifiedName, $kind, $site));
        }

        return $edges === []
            ? [new ResolvedCall(null, ResolutionKind::Unresolved, $site)]
            : array_values($edges);
    }

    /**
     * Fan out an interface/abstract receiver to every in-source implementer that
     * resolves the member; a receiver with no in-source implementer is `external`.
     *
     * @param  array<string, ResolvedCall>  $edges
     */
    private function collectPolymorphic(array &$edges, string $typeFqn, string $method, CallSite $site): void
    {
        $matched = false;

        foreach ($this->symbols->implementorsOf($typeFqn) as $implementer) {
            $member = $this->symbols->memberOf($implementer->fullyQualifiedName, $method);

            if ($member === null) {
                continue;
            }

            $matched = true;
            $this->collect($edges, new ResolvedCall($member->fullyQualifiedName, ResolutionKind::Polymorphic, $site));
        }

        if (! $matched) {
            $this->collect($edges, new ResolvedCall(null, ResolutionKind::External, $site));
        }
    }

    /**
     * Add a resolved edge, de-duplicating identical (callee, kind) pairs within a
     * single call site.
     *
     * @param  array<string, ResolvedCall>  $edges
     */
    private function collect(array &$edges, ResolvedCall $edge): void
    {
        $edges[($edge->calleeFqn ?? '').'|'.$edge->kind->value] = $edge;
    }

    /**
     * Whether a receiver expression resolves the call `direct` — a literal
     * `$this` or `new X` receiver, as opposed to an inferred variable/property.
     */
    private function isDirectReceiver(Expr $receiver): bool
    {
        if ($receiver instanceof New_) {
            return true;
        }

        return $receiver instanceof Variable && $receiver->name === 'this';
    }

    /**
     * Whether a type dispatches polymorphically — an interface or an abstract
     * class (its concrete behavior lives in implementers/overriders).
     */
    private function isPolymorphic(ExtractedSymbol $type): bool
    {
        if ($type->kind === SymbolKind::Interface) {
            return true;
        }

        return $type->kind === SymbolKind::ClassKind
            && $type->node instanceof Class_
            && $type->node->isAbstract();
    }

    /**
     * Candidate FQNs for a called function name: the namespace-qualified form the
     * parser recorded, then the bare name (PHP's global fallback).
     *
     * @return list<string>
     */
    private function functionCandidates(Name $name): array
    {
        $candidates = [];

        $namespaced = $name->getAttribute('namespacedName');

        if ($namespaced instanceof Name) {
            $candidates[] = ltrim($namespaced->toString(), '\\');
        }

        $candidates[] = ltrim($name->toString(), '\\');

        return array_values(array_unique($candidates));
    }
}
