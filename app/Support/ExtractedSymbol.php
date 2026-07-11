<?php

namespace App\Support;

use App\Enums\SymbolKind;
use App\Enums\Visibility;
use App\Services\SymbolExtractor;
use PhpParser\Node;

/**
 * An in-memory Symbol produced by {@see SymbolExtractor} from a
 * parsed AST — the shared record that is both persisted as a {@see
 * \App\Models\Symbol} row (for browsing) and registered into the whole-program
 * {@see SymbolTable} / {@see TypeIndex} (the substrate M5 resolves against).
 *
 * It carries the originating AST {@see $node} so downstream resolution (M5) and
 * framework extraction (M6) can walk method bodies without reparsing — parsing
 * happens exactly once per file.
 *
 * Type slots hold candidate type strings gathered from declared type hints
 * *and* PHPDoc (`@param`/`@return`/`@var`/`@property`); class references are
 * fully-qualified (the parser resolves names), while PHPDoc types are captured
 * verbatim for M5 to resolve.
 */
readonly class ExtractedSymbol
{
    /**
     * @param  list<string>  $implements  Implemented interface FQNs (also the parent interfaces for an interface Symbol).
     * @param  list<string>  $usesTraits  FQNs of traits used by the type.
     * @param  list<string>  $returnTypes  Candidate return type strings (method/function).
     * @param  array<string, list<string>>  $parameterTypes  Parameter name => candidate type strings.
     * @param  list<string>  $propertyTypes  Candidate property type strings.
     */
    public function __construct(
        public SymbolKind $kind,
        public string $name,
        public ?string $namespace,
        public string $fullyQualifiedName,
        public ?Visibility $visibility,
        /** Owning type FQN for a method/property; null for types and free functions. */
        public ?string $parentFqn,
        /** Parent class FQN for a class; null otherwise. */
        public ?string $extends,
        public array $implements,
        public array $usesTraits,
        public array $returnTypes = [],
        public array $parameterTypes = [],
        public array $propertyTypes = [],
        public ?Node $node = null,
    ) {}

    /**
     * Whether this Symbol is a class-like type (class/interface/trait/enum).
     */
    public function isType(): bool
    {
        return in_array($this->kind, [
            SymbolKind::ClassKind,
            SymbolKind::Interface,
            SymbolKind::Trait,
            SymbolKind::Enum,
        ], true);
    }

    /**
     * Whether this Symbol is a type member (method/property) owned by a type.
     */
    public function isMember(): bool
    {
        return in_array($this->kind, [SymbolKind::Method, SymbolKind::Property], true);
    }
}
