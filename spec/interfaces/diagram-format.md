# Interface: Diagram Format

**Shared by:** `diagram-generation.md` (produces), `diagram-viewer.md` (renders),
`onboarding-report.md` (embeds) · **Status:** Draft · **Realizes:** ADR-0003.

## Purpose

One contract for a Diagram's stored form so the same Mermaid source renders in-browser
and embeds in the report without re-authoring (ADR-0003).

## Stored Diagram shape

```php
/**
 * @property 'class'|'call-graph'|'model'|'route-map' $type
 * @property string  $source     Valid Mermaid source (parses standalone).
 * @property bool    $truncated  True if nodes were omitted to stay legible.
 * @property ?string $omittedNote Human-readable note on what was omitted + why
 *                                (required when $truncated; never a silent cap).
 */
```

## Per-type Mermaid mapping

| Diagram `type` | Mermaid kind | Nodes / edges |
| --- | --- | --- |
| `class` | `classDiagram` | Type Symbols; edges for `extends` (inheritance), `implements` (realization), `uses_traits`. |
| `call-graph` | `flowchart`/`graph` | Symbols as nodes; Call Edges as arrows. Edge style/label MAY encode Resolution Kind (e.g. `polymorphic`, `unresolved`). `unresolved` residue shown as a distinct terminal node or note, not dropped. |
| `model` | `erDiagram` | Models as entities with attributes; relationships (`hasMany`/`belongsTo`/…) as ER edges. |
| `route-map` | `flowchart`/`graph` | Endpoints (method + uri) linked to their handler Symbols; closures shown as unlinked handler nodes. |

## Rules

- **Valid Mermaid always.** Output must parse; an empty map yields a valid
  placeholder diagram, not broken source.
- **Escaping.** Symbol names with Mermaid-special characters (`[]{}<>|"`, etc.) are
  escaped/quoted so generated source never breaks the parser.
- **Legibility caps** (esp. `call-graph`) come from `diagram-generation.md`; whenever
  applied, set `truncated=true` and fill `omittedNote` (ADR-0003).
- **Single source of truth.** The viewer and the report render the *same* `source`;
  they must not transform it differently.

## Related

- ADR-0003; `diagram-generation.md`, `diagram-viewer.md`, `onboarding-report.md`
