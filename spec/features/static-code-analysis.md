# Feature: Static Code Analysis (Symbol Extraction)

**Group:** Read + Map · **Status:** Draft · **Governs:** parsing Source Files to ASTs
and extracting Symbols. This is the foundation every other extractor reads from.

## Summary

For a Run whose source is fetched, this stage walks the source tree, parses every
`.php` file into an AST (ADR-0005), and extracts **Symbols** — classes, interfaces,
traits, enums, methods, functions, and properties — with their namespaces, visibility,
ownership, and type relationships. It never executes the code (ADR-0001).

Because resolution is **whole-program** (ADR-0004), this stage also builds the two
indexes every downstream extractor resolves against:

- the **Symbol Table** — every fully-qualified name, its kind, inheritance/trait use,
  and member signatures, across the entire repo;
- the **type index** — declared and documented types on parameters, properties, and
  returns (including PHPDoc `@var`/`@param`/`@return`/`@property`) used for type
  inference.

All files are parsed and indexed **before** resolution runs, so a reference in one
file can resolve to a definition in any other.

## Behavior

1. **Enumerate** — find every `.php` file under the checked-out source; record each as
   a `Source File` (`path`, `byte_size`, `line_count`).
2. **Parse** — parse each file to an AST using `nikic/php-parser` (ADR-0005). A file that
   fails to parse is recorded as a gap (see below), not fatal to the Run.
3. **Extract type Symbols** — for each class/interface/trait/enum: `name`,
   `namespace`, `fully_qualified_name`, and relationships `extends`, `implements[]`,
   `uses_traits[]`.
4. **Extract member Symbols** — for each method/property: `name`, `visibility`, and
   `parent_symbol_id` (the owning type). For free-standing functions: as `function`
   Symbols with no parent.
5. **Persist** — write all Symbols against the Analysis Run; advance the Run through
   `mapping` as downstream extractors (call graph, endpoints, models, metrics) run.

## Inputs / Outputs

- **In:** a Run with a fetched source tree.
- **Out:** `Source File`s and `Symbol`s for the Run, plus the whole-program **Symbol
  Table** and **type index** — the substrate all resolution (call graph, endpoints,
  models) runs against.

## Domain Entities

- **Writes:** `Source File`, `Symbol`.
- **Reads:** `Analysis Run` (source location).

## Interfaces

- Parsing is behind an injected interface (e.g. `PhpAstParser`) so the concrete parser
  (`nikic/php-parser`, ADR-0005) is swappable and tests can feed fixtures. See
  `/spec/interfaces/php-ast-parser.md`.

## Edge Cases & Known Gaps

- **Unparseable file** (syntax the parser rejects) → recorded as a parse gap on the
  Run; extraction continues for other files.
- **Dynamically defined symbols** (e.g. `class_alias`, eval'd code, string-built
  names) are invisible to static reading — a known ADR-0001 limitation, noted as a gap.
- **Conditionally declared types** (declared inside `if`) → extracted as present;
  note that reachability is not evaluated.

## Testing (Pest)

- Unit: a fixture file with a class, interface, trait, enum, methods, and properties
  yields the expected Symbols with correct kinds, namespaces, visibility, and parents.
- Unit: `extends` / `implements` / `uses_traits` relationships extracted correctly.
- Unit: an unparseable fixture records a gap and does not abort the run.

## Related

- ADR-0001, ADR-0005
- `call-graph.md`, `endpoint-mapping.md`, `model-mapping.md`, `metrics-summary.md`
