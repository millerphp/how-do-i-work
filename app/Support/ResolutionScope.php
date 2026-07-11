<?php

namespace App\Support;

/**
 * The inference context for a single method/function body: the type of `$this`
 * (the owner, for `self`/`static`/`$this`), the parent class type (for
 * `parent`), the caller's fully-qualified name and file path (for building call
 * sites), and best-effort tracking of local `$var = ...` assignment types.
 *
 * Mutable only in its variable table, which {@see CallSiteVisitor}
 * updates as it walks the body in source order.
 */
class ResolutionScope
{
    /**
     * @param  array<string, list<string>>  $variableTypes  Local variable name => candidate FQNs.
     */
    public function __construct(
        public readonly ?string $thisType,
        public readonly ?string $parentType,
        public readonly string $callerFqn,
        public readonly string $callSitePath,
        private array $variableTypes = [],
    ) {}

    /**
     * Record (or overwrite) the inferred types of a local variable.
     *
     * @param  list<string>  $types
     */
    public function setVariable(string $name, array $types): void
    {
        $this->variableTypes[$name] = $types;
    }

    /**
     * The tracked candidate types of a local variable (empty when unknown).
     *
     * @return list<string>
     */
    public function variableTypes(string $name): array
    {
        return $this->variableTypes[$name] ?? [];
    }
}
