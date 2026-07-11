# Feature: Call Graph

**Group:** Map · **Status:** Draft · **Governs:** resolving Call Edges and assembling
the Call Graph with complete static resolution (ADR-0004).

## Summary

Given the whole-program Symbol Table and type index, this extractor resolves **Call
Edges** — "caller Symbol invokes callee Symbol" — as completely as is possible without
executing the code (ADR-0004). Every call site is either resolved (with the *kind* of
resolution recorded) or explicitly enumerated as runtime-only unresolved (ADR-0001).
The full set is the Call Graph: "what calls what".

## Behavior

1. **Prerequisite: whole-program index.** Run against the completed Symbol Table and
   type index from `static-code-analysis.md` (all files parsed first), so a call in
   one file can resolve to a definition in any other.
2. **Find call sites** — in each method/function body: function calls, static calls
   (`Foo::bar()`, `self::`/`static::`/`parent::`), and instance calls (`$x->bar()`).
3. **Resolve the receiver's type** via inference: typed params/properties/returns,
   constructor injection, `new`, assignment flow, and PHPDoc (`@var`/`@param`/
   `@return`/`@property`). Then resolve the call to the concrete callee Symbol.
4. **Record each edge with a resolution kind:**
   - `direct` — statically unambiguous (free function, static call, `new X` then call,
     `$this->foo()` on a known type).
   - `inferred` — resolved through type inference on the receiver (e.g. an injected
     service's declared/documented type).
   - `polymorphic` — receiver is an interface/abstract type; emit an edge to **each**
     implementer/overrider present in the source (fan-out), all tagged `polymorphic`.
   - `unresolved` — genuinely runtime-only (`$obj->$method()`, `call_user_func` on a
     runtime callable, reflection, `new $class`). Record the **call site** (file +
     line + caller Symbol); do not invent a callee.
5. **External calls** — calls into vendor/framework code (callee not in the source
   tree) are marked `external`, not resolved into vendor.
6. **Assemble** — the edge set (with kinds) is the Call Graph, consumed by diagram
   generation, metrics, and the report.

## Inputs / Outputs

- **In:** the Symbol Table + type index for the Run.
- **Out:** `Call Edge`s (each with a `resolution` kind); the enumerated list of
  `unresolved` call sites; count of `external` calls.

## Domain Entities

- **Writes:** `Call Edge` (with `resolution`).
- **Reads:** `Symbol`, and the type index.

## Edge Cases & Known Gaps

- **Interface/abstract dispatch** → `polymorphic` fan-out to all in-source implementers
  (not dropped, not a single guess).
- **Untyped, docblock-less code** → more `inferred` failures fall through to
  `unresolved`; this is a property of the input, surfaced honestly, not hidden.
- **Recursion / cycles** → represented faithfully; the graph may contain cycles and
  self-edges.
- **Runtime-only dispatch** → always `unresolved` with its call site (ADR-0001). This
  set must be small and named, never approximated.

## Testing (Pest)

- Unit: `A::run()` calls `B::help()` → one `direct` edge.
- Unit: `$this->service->do()` where `service` is a constructor-injected typed
  property → one `inferred` edge to the concrete method.
- Unit: a call on an interface with two implementers in-source → two `polymorphic`
  edges.
- Unit: `$obj->$method()` → one `unresolved` entry recording the call site, no invented edge.
- Unit: a call into a vendor class not in-source → marked `external`.
- Unit: a self-recursive method → a self-edge.

## Related

- ADR-0001 (never execute — the ceiling), ADR-0004 (complete static resolution)
- `static-code-analysis.md`, `diagram-generation.md`, `metrics-summary.md`
