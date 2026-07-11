# Interface: Resolution Engine

**Consumed by:** `static-code-analysis.md`, `call-graph.md`, `endpoint-mapping.md`,
`model-mapping.md` · **Status:** Draft · **Realizes:** ADR-0004 under ADR-0001.

## Purpose

The whole-program engine that makes "complete static resolution" real (ADR-0004): a
repo-wide **Symbol Table**, a **Type Index**, and resolvers that map references to
concrete Symbols — **all without executing the code** (ADR-0001). Two-pass: build the
indexes from every parsed file first, then resolve.

## Contracts

### SymbolTable

```php
interface SymbolTable
{
    /** Register a parsed file's Symbols. Called for EVERY file before any resolution. */
    public function index(ParsedFile $file): void;

    /** Look up a class-like Symbol by fully-qualified name. */
    public function findType(string $fqn): ?Symbol;

    /** All in-source implementers/subtypes of an interface/abstract FQN (for fan-out). */
    public function implementorsOf(string $fqn): SymbolCollection;

    /** Resolve a member (method/property) on a type, walking parents and traits. */
    public function memberOf(string $typeFqn, string $member): ?Symbol;
}
```

### TypeInference

```php
interface TypeInference
{
    /**
     * Infer the possible types of an expression within a scope, from type
     * declarations, constructor injection, `new`, self/static/parent, assignment
     * flow, and PHPDoc (@var/@param/@return/@property).
     *
     * @return TypeSet Zero or more candidate FQNs (empty when not inferable).
     */
    public function typeOf(Node $expression, ResolutionScope $scope): TypeSet;
}
```

### CallResolver

```php
interface CallResolver
{
    /**
     * Resolve a call site to zero or more callee Symbols, each tagged with how it
     * was resolved. Interface/abstract receivers fan out to all implementers
     * (polymorphic). Genuinely runtime-only calls resolve to a single Unresolved
     * result carrying the call site — never fabricated (ADR-0001/0004).
     *
     * @return list<ResolvedCall>
     */
    public function resolve(Node $callSite, ResolutionScope $scope): array;
}
```

### ResolvedCall / ResolutionKind (shapes)

```php
enum ResolutionKind: string {
    case Direct = 'direct';           // statically unambiguous
    case Inferred = 'inferred';       // via type inference on the receiver
    case Polymorphic = 'polymorphic'; // interface/abstract fan-out (one per implementer)
    case External = 'external';       // callee not in source (vendor/framework)
    case Unresolved = 'unresolved';   // genuinely runtime-only; callee is null
}

/**
 * @property ?string        $calleeFqn  Resolved callee (null for Unresolved/External).
 * @property ResolutionKind $kind
 * @property CallSite        $site       file + line + caller Symbol (always recorded).
 */
```

## Invariants

- **Never executes** anything (ADR-0001) — resolution is over the AST + indexes only,
  and this ceiling outranks completeness.
- **Whole-program before resolution:** every file is `index()`-ed before any
  `resolve()` call, so cross-file references resolve.
- **No fabricated edges:** an unresolvable call becomes exactly one `Unresolved`
  result with its call site; it is never approximated or dropped.
- **Deterministic** for a given commit (supports the OQ-7 cache).

## Related

- ADR-0001 (ceiling), ADR-0004 (complete static resolution), ADR-0005 (parser)
- `call-graph.md`, `endpoint-mapping.md`, `model-mapping.md`
