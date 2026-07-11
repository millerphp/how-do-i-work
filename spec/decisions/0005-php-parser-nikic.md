# ADR 0005 — PHP AST parsing via nikic/php-parser

**Status:** Accepted

## Context

Every extractor reads from an AST, and the resolution engine (ADR-0004) leans on the
parser heavily — it must handle the full PHP grammar the target repos use, expose
namespaces/`use`/type declarations/PHPDoc positions, and be reliable enough to build a
whole-program index on. We need a concrete parser behind the `PhpAstParser` interface.

## Decision

Use **`nikic/php-parser`** as the parsing library, wrapped behind the `PhpAstParser`
interface (`/spec/interfaces/php-ast-parser.md`). It is the de-facto standard PHP AST
library (the foundation of PHPStan, Rector, and others), supports modern PHP grammar,
and returns errors as data rather than requiring execution — consistent with ADR-0001.

Downstream code depends on our own interface, not on `nikic` node types, wherever
practical, so the library stays swappable.

## Consequences

- **Enables:** robust parsing of real-world PHP; a reliable AST substrate for the
  Symbol Table, Type Index, and resolvers.
- **Constrains:** adds `nikic/php-parser` as a dependency; parsing is bounded by the
  PHP versions the installed release supports (track when new PHP syntax appears).
  The parser is used **only to parse** — never to execute or evaluate (ADR-0001).

## Supersedes / Superseded by

Resolves OQ-1. Realizes the parser seam for ADR-0004; subordinate to ADR-0001.
