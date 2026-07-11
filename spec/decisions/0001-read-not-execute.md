# ADR 0001 — Analyze by reading source, never by executing it

**Status:** Accepted

## Context

**how do i work** ingests arbitrary third-party PHP repositories from GitHub. Running
untrusted code — even to "just boot the framework" or reflect over classes — would
execute attacker-controlled code on our infrastructure. It would also require
resolving each repository's dependencies and runtime environment, which is fragile
and slow.

## Decision

All analysis is performed by **statically reading source files into an AST and
extracting information from that tree**.

**This is an inviolable invariant.** The pipeline MUST NEVER, for the target code:

- `include` / `require` / autoload it, or load it as a PHP class in our process;
- boot its framework or service providers;
- instantiate it or use Reflection over live instances of it;
- `eval` it or run any part of it in a subprocess;
- `composer install` (or otherwise resolve/run its dependencies) in order to execute it.

Analysis operates only on the AST and on a symbol/type index we build from the AST.
**This invariant outranks every other goal, including resolution completeness
(ADR-0004): we never execute one line to resolve one more edge.**

## Consequences

- **Enables:** safe analysis of any repository regardless of its dependencies,
  runtime, or state; deterministic results pinned to a commit SHA.
- **Constrains:** a small residue of behavior is *only* knowable at runtime — dynamic
  dispatch on a runtime-computed method/class name (`$obj->$method()`,
  `new $class`), `call_user_func` on runtime callables, reflection-based dispatch,
  `eval`, and routes/bindings registered from runtime data. These are **genuinely
  unresolvable statically**. ADR-0004 requires we resolve everything *else* completely
  and **enumerate this residue explicitly** (never approximate or silently drop it),
  so the map is honest about its own edges rather than wrong.

## Supersedes / Superseded by

None.
