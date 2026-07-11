<?php

namespace App\Support;

use App\Enums\SymbolKind;

/**
 * The whole-program type index (indexing side of the resolution engine —
 * ADR-0004): declared and PHPDoc types on parameters, properties, and returns,
 * keyed by owner. It is the substrate M5's `TypeInference` resolves expression
 * types against; it performs no inference itself.
 *
 * Type strings are candidate lists — class references are fully-qualified (the
 * parser resolves names) while PHPDoc types are captured verbatim for M5 to
 * resolve. Held in memory for the Run; not persisted.
 */
class TypeIndex
{
    /** @var array<string, list<string>> "Owner::method" => return types. */
    private array $returnTypes = [];

    /** @var array<string, array<string, list<string>>> "Owner::method" => param name => types. */
    private array $parameterTypes = [];

    /** @var array<string, list<string>> "Owner::$property" => types. */
    private array $propertyTypes = [];

    /** @var array<string, list<string>> Function FQN => return types. */
    private array $functionReturnTypes = [];

    /** @var array<string, array<string, list<string>>> Function FQN => param name => types. */
    private array $functionParameterTypes = [];

    /**
     * Index a Symbol's declared/PHPDoc types.
     */
    public function add(ExtractedSymbol $symbol): void
    {
        if ($symbol->kind === SymbolKind::Function) {
            $this->functionReturnTypes[$symbol->fullyQualifiedName] = $symbol->returnTypes;
            $this->functionParameterTypes[$symbol->fullyQualifiedName] = $symbol->parameterTypes;

            return;
        }

        if ($symbol->parentFqn === null) {
            return;
        }

        if ($symbol->kind === SymbolKind::Method) {
            $key = $symbol->parentFqn.'::'.$symbol->name;
            $this->returnTypes[$key] = $symbol->returnTypes;
            $this->parameterTypes[$key] = $symbol->parameterTypes;

            return;
        }

        if ($symbol->kind === SymbolKind::Property) {
            $this->propertyTypes[$symbol->parentFqn.'::$'.$symbol->name] = $symbol->propertyTypes;
        }
    }

    /**
     * Index every Symbol extracted from a file.
     *
     * @param  iterable<ExtractedSymbol>  $symbols
     */
    public function addMany(iterable $symbols): void
    {
        foreach ($symbols as $symbol) {
            $this->add($symbol);
        }
    }

    /**
     * Candidate return types of a method on the owning type.
     *
     * @return list<string>
     */
    public function returnTypesOf(string $ownerFqn, string $method): array
    {
        return $this->returnTypes[$this->normalize($ownerFqn).'::'.$method] ?? [];
    }

    /**
     * Candidate parameter types of a method, keyed by parameter name.
     *
     * @return array<string, list<string>>
     */
    public function parameterTypesOf(string $ownerFqn, string $method): array
    {
        return $this->parameterTypes[$this->normalize($ownerFqn).'::'.$method] ?? [];
    }

    /**
     * Candidate types declared/documented for a property on the owning type.
     *
     * @return list<string>
     */
    public function propertyTypesOf(string $ownerFqn, string $property): array
    {
        return $this->propertyTypes[$this->normalize($ownerFqn).'::$'.ltrim($property, '$')] ?? [];
    }

    /**
     * Candidate return types of a free function.
     *
     * @return list<string>
     */
    public function functionReturnTypesOf(string $fqn): array
    {
        return $this->functionReturnTypes[$this->normalize($fqn)] ?? [];
    }

    /**
     * Candidate parameter types of a free function, keyed by parameter name.
     *
     * @return array<string, list<string>>
     */
    public function functionParameterTypesOf(string $fqn): array
    {
        return $this->functionParameterTypes[$this->normalize($fqn)] ?? [];
    }

    /**
     * Normalize an FQN for keyed lookups (drop any leading backslash).
     */
    private function normalize(string $fqn): string
    {
        return ltrim($fqn, '\\');
    }
}
