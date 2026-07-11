# ADR 0004 — Complete static resolution via whole-program type inference

**Status:** Accepted

## Context

The value of the map hinges on the Call Graph and on linking Endpoints/Models to the
Symbols that back them. A shallow, name-only pass would miss most real edges (calls
through injected services, interfaces, inheritance). We want the map to be **as
complete as it can be**, while **never executing the target code** (ADR-0001 — which
is non-negotiable and outranks this decision).

## Decision

Build a **whole-program static resolution engine**, not a per-file scan:

1. **Two passes.** First parse *every* `.php` file and build a repo-wide **Symbol
   Table** (fully-qualified names, inheritance, trait use, signatures). Then resolve
   references against it, so a reference in one file resolves to a definition in any
   other.
2. **Type inference.** Infer expression types from type declarations (params,
   properties, returns), constructor injection, `new`, `self`/`static`/`parent`, and
   PHPDoc (`@var`, `@param`, `@return`, `@property`). This is what resolves
   `$this->service->method()` to a concrete method.
3. **Polymorphic fan-out.** A call on an interface/abstract type resolves to **all
   implementers/overriders present in the source**, recorded as polymorphic edges —
   not discarded.
4. **Resolution kind on every edge.** Each Call Edge (and each handler/relationship
   link) records how it was resolved: `direct` | `inferred` | `polymorphic` |
   `unresolved`.
5. **Enumerate the residue.** Calls that are genuinely runtime-only (per ADR-0001)
   are recorded as `unresolved` **with their call site**, never approximated or
   silently dropped. "Complete resolution" means: everything statically determinable
   is resolved, and everything else is explicitly listed.

## Consequences

- **Enables:** a call graph and cross-links that reflect real structure (DI,
  interfaces, inheritance); an auditable, honest map where every edge states its
  confidence and every gap is named.
- **Constrains:** significantly more engineering than a naive pass, and higher
  per-Run cost (whole-repo parse + index held in memory/DB). Resolution quality is
  bounded by the type information present in the source — untyped, docblock-less code
  yields more `inferred`/`unresolved` edges. Vendor/framework code is not in the
  source tree, so calls into it are marked external rather than resolved into vendor.

## Supersedes / Superseded by

Resolves OQ-6. Subordinate to ADR-0001.
