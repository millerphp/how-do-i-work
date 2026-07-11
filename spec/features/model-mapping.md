# Feature: Model Mapping

**Group:** Map · **Status:** Draft · **Governs:** discovering data Models, their
attributes, and their relationships.

## Summary

This extractor discovers the Repository's data **Models** and how they relate — the
domain shape a new engineer needs to understand the data. Initial scope is **Laravel
Eloquent conventions**, behind a per-framework extractor seam so more data layers can
be added later without reworking the pipeline (ADR-0007).

## Behavior

1. **Identify Models** — find class Symbols that are Models (e.g. extend Eloquent's
   base model), statically.
2. **Extract attributes** — surface declared attributes we can read statically:
   `$fillable`, `$casts`, `$table`, and (where feasible) properties documented via
   PHPDoc `@property`. Note that schema/columns from migrations may be out of scope
   initially.
3. **Extract relationships** — detect relationship methods (`hasMany`, `belongsTo`,
   `belongsToMany`, `hasOne`, `morph*`) and record `name`, `type`, and the related
   Model.
4. **Persist** — write `Model`s (each linked to its backing `Symbol`) with attributes
   and relationships, for the ER-style diagram and the report.

## Inputs / Outputs

- **In:** the Run's `Symbol`s.
- **Out:** `Model`s with attributes and relationships.

## Domain Entities

- **Writes:** `Model`.
- **Reads:** `Symbol`.

## Edge Cases & Known Gaps

- **Non-Eloquent / non-Laravel data layers** — not extracted initially (ADR-0007).
- **Dynamic/magic attributes** — attributes resolved at runtime (magic accessors, DB
  schema) are not statically visible (ADR-0001); we extract declared hints only.
- **Relationship target resolution** — where the related class can't be resolved
  statically, record the relationship with an unresolved target and note it.

## Testing (Pest)

- Unit: a fixture Eloquent model yields the expected attributes from `$fillable`/`$casts`.
- Unit: `hasMany`/`belongsTo` methods yield relationships with correct type and target.
- Unit: a non-model class is not misdetected as a Model.

## Related

- ADR-0001, ADR-0007
- Interface: `/spec/interfaces/framework-extraction.md` (`ModelExtractor` seam)
- `static-code-analysis.md`, `diagram-generation.md`, `onboarding-report.md`
