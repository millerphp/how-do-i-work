# Interface: Framework Extraction

**Consumed by:** `endpoint-mapping.md`, `model-mapping.md` · **Status:** Draft ·
**Realizes:** ADR-0007 under ADR-0001.

## Purpose

Endpoints and Models are framework-specific. This is the seam that keeps that
knowledge pluggable (ADR-0007): a **detector** identifies the framework(s) a
Repository uses (statically), and per-framework **extractors** turn the resolved Code
Map into `Endpoint`s and `Model`s. Laravel implementations ship first; more frameworks
are added by registering more extractors, not by changing the pipeline.

## Framework identity

```php
enum Framework: string {
    case Laravel = 'laravel';
    // Future: Symfony, Slim, PlainPhp — add cases + extractors, nothing else.
}
```

## Detection

```php
interface FrameworkDetector
{
    /**
     * Identify the framework(s) present, from static signals only — composer.json
     * requires, marker files (e.g. `artisan`), and base-class/namespace conventions
     * in the Symbol Table. Reading composer.json is reading data, not executing it
     * (ADR-0001).
     *
     * NOTE: detection runs *before* the ExtractionContext exists (its result IS the
     * `detected` set the context carries), so it takes the raw source path + Symbol
     * Table rather than the context.
     */
    public function detect(string $sourcePath, SymbolTable $symbols): FrameworkSet;
}
```

## Extractors

```php
interface EndpointExtractor
{
    /** The framework this extractor handles. */
    public function framework(): Framework;

    /** @return list<Endpoint>  Endpoints for the Run (empty if none found). */
    public function extract(ExtractionContext $context): array;
}

interface ModelExtractor
{
    public function framework(): Framework;

    /** @return list<Model> */
    public function extract(ExtractionContext $context): array;
}
```

### ExtractionContext (input shape)

```php
/**
 * Everything an extractor needs, all already built — extractors resolve against the
 * whole-program indexes, they do not re-parse or execute.
 *
 * @property SymbolTable    $symbols   Whole-program Symbol Table (ADR-0004).
 * @property TypeInference  $types     Type index / inference (ADR-0004).
 * @property CallResolver   $calls     For resolving handlers to Symbols.
 * @property SourceTree     $source    File tree access (incl. composer.json, routes/).
 * @property FrameworkSet   $detected  What the detector found.
 */
```

`Endpoint` and `Model` are the domain shapes from `../domain/domain-model.md`
(handlers/relationship targets linked to Symbols via the resolver, so links carry a
Resolution Kind like every other resolved reference).

## Selection (registry)

- Extractors are registered per framework. For a Run, the pipeline runs every
  registered extractor whose `framework()` is in `detected`.
- **No supported framework detected** → zero Endpoints/Models plus a recorded note
  ("no supported framework detected for endpoints/models"), surfaced in the report's
  Known Gaps. Never imply the repo has none by silence (ADR-0007).
- Multiple frameworks detected → run all matching extractors; results union.

## Implementations

- **`LaravelEndpointExtractor`** — reads `routes/*.php` (`Route::` calls, resource/
  controller routes, groups/prefixes/middleware) and links handlers to controller
  Symbols.
- **`LaravelModelExtractor`** — finds Eloquent model Symbols; extracts `$fillable`/
  `$casts`/`$table` and relationship methods (`hasMany`/`belongsTo`/…) with targets.
- Test doubles supply canned `Endpoint`/`Model` lists for pipeline tests.

## Invariants

- Static only — extractors read the AST/indexes and data files; never execute the
  target (ADR-0001).
- Adding a framework = a new `Framework` case + new extractor(s) + registration.
  Ingestion, resolution, diagrams, and the report are untouched (ADR-0007).

## Related

- ADR-0001, ADR-0004, ADR-0007; `endpoint-mapping.md`, `model-mapping.md`,
  `resolution-engine.md`
