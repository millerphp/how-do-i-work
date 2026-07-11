<?php

namespace App\Support;

use App\Enums\SymbolKind;
use Illuminate\Support\Collection;

/**
 * The whole-program Symbol Table (indexing side of the resolution engine —
 * ADR-0004). Every parsed file's Symbols are registered here *before* any
 * resolution runs, so a reference in one file can resolve to a definition in
 * any other. M5's resolvers consume this read API; it performs no call
 * resolution itself.
 *
 * Lookups are keyed by fully-qualified name (leading backslashes are
 * tolerated). Kept in memory for the duration of the Analysis Run.
 */
class SymbolTable
{
    /** @var array<string, ExtractedSymbol> */
    private array $types = [];

    /** @var array<string, ExtractedSymbol> */
    private array $functions = [];

    /** @var array<string, array<string, ExtractedSymbol>> Owner FQN => method name => Symbol. */
    private array $methods = [];

    /** @var array<string, array<string, ExtractedSymbol>> Owner FQN => property name => Symbol. */
    private array $properties = [];

    /** @var array<string, list<string>> Parent type FQN => direct subtype FQNs. */
    private array $subtypes = [];

    /**
     * Register a Symbol. The first declaration of a given FQN wins (conditional
     * redeclarations are tolerated deterministically — ADR-0001 does not
     * evaluate reachability).
     */
    public function add(ExtractedSymbol $symbol): void
    {
        if ($symbol->isType()) {
            $this->addType($symbol);

            return;
        }

        if ($symbol->kind === SymbolKind::Function) {
            $this->functions[$symbol->fullyQualifiedName] ??= $symbol;

            return;
        }

        if ($symbol->parentFqn === null) {
            return;
        }

        if ($symbol->kind === SymbolKind::Method) {
            $this->methods[$symbol->parentFqn][$symbol->name] ??= $symbol;

            return;
        }

        $this->properties[$symbol->parentFqn][$symbol->name] ??= $symbol;
    }

    /**
     * Register every Symbol extracted from a file.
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
     * Look up a class-like Symbol by fully-qualified name.
     */
    public function findType(string $fqn): ?ExtractedSymbol
    {
        return $this->types[$this->normalize($fqn)] ?? null;
    }

    /**
     * Look up a free function Symbol by fully-qualified name.
     */
    public function findFunction(string $fqn): ?ExtractedSymbol
    {
        return $this->functions[$this->normalize($fqn)] ?? null;
    }

    /**
     * All in-source implementers/subtypes of an interface/abstract FQN,
     * transitively (for polymorphic fan-out in M5).
     *
     * @return Collection<int, ExtractedSymbol>
     */
    public function implementorsOf(string $fqn): Collection
    {
        $root = $this->normalize($fqn);
        $found = [];
        $queue = [$root];

        while ($queue !== []) {
            $current = array_shift($queue);

            foreach ($this->subtypes[$current] ?? [] as $subtype) {
                if (isset($found[$subtype])) {
                    continue;
                }

                $found[$subtype] = true;
                $queue[] = $subtype;
            }
        }

        return collect(array_keys($found))
            ->map(fn (string $subtype): ?ExtractedSymbol => $this->types[$subtype] ?? null)
            ->filter()
            ->values();
    }

    /**
     * Resolve a member (method, then property) on a type, walking used traits,
     * the parent class, and — for interfaces — extended interfaces.
     */
    public function memberOf(string $typeFqn, string $member): ?ExtractedSymbol
    {
        return $this->resolveMember($this->normalize($typeFqn), $member, []);
    }

    /**
     * Every registered class-like Symbol.
     *
     * @return Collection<int, ExtractedSymbol>
     */
    public function types(): Collection
    {
        return collect(array_values($this->types));
    }

    /**
     * Every registered free function Symbol.
     *
     * @return Collection<int, ExtractedSymbol>
     */
    public function functions(): Collection
    {
        return collect(array_values($this->functions));
    }

    /**
     * Every registered method Symbol across all owning types — the caller side of
     * the Call Graph (M5) walks these bodies alongside {@see functions()}.
     *
     * @return Collection<int, ExtractedSymbol>
     */
    public function methods(): Collection
    {
        $methods = [];

        foreach ($this->methods as $byName) {
            foreach ($byName as $method) {
                $methods[] = $method;
            }
        }

        return collect($methods);
    }

    /**
     * Register a type and its parent edges for implementer fan-out.
     */
    private function addType(ExtractedSymbol $symbol): void
    {
        $fqn = $symbol->fullyQualifiedName;

        if (isset($this->types[$fqn])) {
            return;
        }

        $this->types[$fqn] = $symbol;

        $parents = $symbol->extends === null
            ? $symbol->implements
            : [$symbol->extends, ...$symbol->implements];

        foreach ($parents as $parent) {
            $this->subtypes[$this->normalize($parent)][] = $fqn;
        }
    }

    /**
     * Recursively resolve a member, guarding against inheritance cycles.
     *
     * @param  list<string>  $visited
     */
    private function resolveMember(string $typeFqn, string $member, array $visited): ?ExtractedSymbol
    {
        if (in_array($typeFqn, $visited, true)) {
            return null;
        }

        $visited[] = $typeFqn;

        if (isset($this->methods[$typeFqn][$member])) {
            return $this->methods[$typeFqn][$member];
        }

        if (isset($this->properties[$typeFqn][$member])) {
            return $this->properties[$typeFqn][$member];
        }

        $type = $this->types[$typeFqn] ?? null;

        if ($type === null) {
            return null;
        }

        $ancestors = $type->extends === null
            ? [...$type->usesTraits, ...$type->implements]
            : [...$type->usesTraits, $type->extends, ...$type->implements];

        foreach ($ancestors as $ancestor) {
            $resolved = $this->resolveMember($this->normalize($ancestor), $member, $visited);

            if ($resolved !== null) {
                return $resolved;
            }
        }

        return null;
    }

    /**
     * Normalize an FQN for keyed lookups (drop any leading backslash).
     */
    private function normalize(string $fqn): string
    {
        return ltrim($fqn, '\\');
    }
}
