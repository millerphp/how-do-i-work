<?php

namespace App\Services;

use App\Enums\SymbolKind;
use App\Support\ResolutionScope;
use App\Support\SymbolTable;
use App\Support\TypeIndex;
use App\Support\TypeSet;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

/**
 * Whole-program type inference over the AST (ADR-0004, under ADR-0001 — reads the
 * tree, never executes it). Infers the candidate types of an expression from
 * declared/promoted/documented types (via the {@see TypeIndex}), constructor
 * injection, `new`, `self`/`static`/`parent`, method return types, and tracked
 * local assignments — resolving each against the whole-program {@see SymbolTable}.
 *
 * Returns a {@see TypeSet} of fully-qualified class names, empty when the type is
 * not statically inferable.
 */
class TypeInference
{
    /**
     * PHPDoc/native pseudo-types that are never class-like callees and are dropped
     * from inferred type sets.
     *
     * @var list<string>
     */
    private const array BUILTINS = [
        'int', 'integer', 'float', 'double', 'string', 'bool', 'boolean', 'array',
        'list', 'object', 'mixed', 'void', 'null', 'never', 'false', 'true',
        'callable', 'iterable', 'resource', 'scalar', 'numeric', 'class-string',
        'callable-string', 'non-empty-string', 'positive-int', 'negative-int',
    ];

    public function __construct(
        private SymbolTable $symbols,
        private TypeIndex $types,
    ) {}

    /**
     * Infer the possible types of an expression within a scope.
     */
    public function typeOf(Node $expression, ResolutionScope $scope): TypeSet
    {
        return match (true) {
            $expression instanceof Variable => $this->typeOfVariable($expression, $scope),
            $expression instanceof PropertyFetch,
            $expression instanceof NullsafePropertyFetch => $this->typeOfProperty($expression, $scope),
            $expression instanceof New_ => $this->typeOfNew($expression, $scope),
            $expression instanceof MethodCall,
            $expression instanceof NullsafeMethodCall => $this->typeOfMethodCall($expression, $scope),
            $expression instanceof StaticCall => $this->typeOfStaticCall($expression, $scope),
            default => TypeSet::empty(),
        };
    }

    /**
     * Resolve a class-reference {@see Name} to a fully-qualified name, mapping
     * `self`/`static` to `$this`'s type and `parent` to the parent class.
     */
    public function resolveClassName(Name $name, ResolutionScope $scope): ?string
    {
        $lower = strtolower($name->toString());

        if ($lower === 'self' || $lower === 'static') {
            return $scope->thisType;
        }

        if ($lower === 'parent') {
            return $scope->parentType;
        }

        return ltrim($name->toString(), '\\');
    }

    /**
     * Resolve raw type strings (declared or PHPDoc) to concrete class FQNs,
     * expanding `self`/`static`/`parent` and dropping builtin pseudo-types.
     *
     * @param  list<string>  $rawTypes
     * @return list<string>
     */
    public function resolveTypeStrings(array $rawTypes, ResolutionScope $scope): array
    {
        $resolved = [];

        foreach ($rawTypes as $type) {
            $normalized = ltrim(trim($type), '\\');

            if ($normalized === '') {
                continue;
            }

            $lower = strtolower($normalized);

            if ($lower === 'self' || $lower === 'static' || $lower === '$this') {
                if ($scope->thisType !== null) {
                    $resolved[] = $scope->thisType;
                }

                continue;
            }

            if ($lower === 'parent') {
                if ($scope->parentType !== null) {
                    $resolved[] = $scope->parentType;
                }

                continue;
            }

            if (in_array($lower, self::BUILTINS, true)) {
                continue;
            }

            $resolved[] = $normalized;
        }

        return array_values(array_unique($resolved));
    }

    /**
     * Infer a variable's type: `$this` from the scope, otherwise from tracked
     * assignments and seeded parameter types.
     */
    private function typeOfVariable(Variable $variable, ResolutionScope $scope): TypeSet
    {
        if (! is_string($variable->name)) {
            return TypeSet::empty();
        }

        if ($variable->name === 'this') {
            return $scope->thisType !== null ? TypeSet::of([$scope->thisType]) : TypeSet::empty();
        }

        return TypeSet::of($scope->variableTypes($variable->name));
    }

    /**
     * Infer a property access `$obj->prop` from the receiver's type and the
     * property's declared/promoted/documented type.
     */
    private function typeOfProperty(PropertyFetch|NullsafePropertyFetch $fetch, ResolutionScope $scope): TypeSet
    {
        if (! $fetch->name instanceof Identifier) {
            return TypeSet::empty();
        }

        $property = $fetch->name->toString();
        $result = TypeSet::empty();

        foreach ($this->typeOf($fetch->var, $scope)->all() as $ownerFqn) {
            $member = $this->symbols->memberOf($ownerFqn, $property);

            if ($member === null || $member->kind !== SymbolKind::Property) {
                continue;
            }

            $result = $result->merge(TypeSet::of($this->resolveTypeStrings($member->propertyTypes, $scope)));
        }

        return $result;
    }

    /**
     * Infer the type produced by a `new X` expression (empty for `new $class`).
     */
    private function typeOfNew(New_ $new, ResolutionScope $scope): TypeSet
    {
        if (! $new->class instanceof Name) {
            return TypeSet::empty();
        }

        $class = $this->resolveClassName($new->class, $scope);

        return $class !== null ? TypeSet::of([$class]) : TypeSet::empty();
    }

    /**
     * Infer the type returned by an instance method call `$obj->m()`.
     */
    private function typeOfMethodCall(MethodCall|NullsafeMethodCall $call, ResolutionScope $scope): TypeSet
    {
        if (! $call->name instanceof Identifier) {
            return TypeSet::empty();
        }

        $method = $call->name->toString();
        $result = TypeSet::empty();

        foreach ($this->typeOf($call->var, $scope)->all() as $ownerFqn) {
            $result = $result->merge($this->returnTypesOf($ownerFqn, $method, $scope));
        }

        return $result;
    }

    /**
     * Infer the type returned by a static method call `Foo::m()`.
     */
    private function typeOfStaticCall(StaticCall $call, ResolutionScope $scope): TypeSet
    {
        if (! $call->name instanceof Identifier || ! $call->class instanceof Name) {
            return TypeSet::empty();
        }

        $class = $this->resolveClassName($call->class, $scope);

        if ($class === null) {
            return TypeSet::empty();
        }

        return $this->returnTypesOf($class, $call->name->toString(), $scope);
    }

    /**
     * Resolve the candidate return types of a method on a type, walking to its
     * declaring owner so inherited/trait methods resolve.
     */
    private function returnTypesOf(string $ownerFqn, string $method, ResolutionScope $scope): TypeSet
    {
        $member = $this->symbols->memberOf($ownerFqn, $method);

        if ($member === null || $member->parentFqn === null) {
            return TypeSet::empty();
        }

        return TypeSet::of($this->resolveTypeStrings(
            $this->types->returnTypesOf($member->parentFqn, $method),
            $scope,
        ));
    }
}
