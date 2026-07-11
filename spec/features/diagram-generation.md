# Feature: Diagram Generation

**Group:** Diagram · **Status:** Draft · **Governs:** producing Mermaid Diagrams from
the Code Map.

## Summary

This stage turns the Code Map into **Diagrams**, stored as **Mermaid** source
(ADR-0003) so the same text renders both in-browser (see `diagram-viewer.md`) and in
the Markdown report. It generates one diagram per view of the map.

## Behavior

Generate the following diagram `type`s for a complete Run:

1. **`class`** — a Mermaid `classDiagram` of type Symbols and their `extends` /
   `implements` / `uses_traits` relationships.
2. **`call-graph`** — a Mermaid `graph`/flowchart of Call Edges. Because full call
   graphs can be huge, generation must support **scoping** (e.g. per-namespace or
   per-entrypoint) and/or node-count limits, recording what was omitted (ADR-0003).
3. **`model`** — a Mermaid `erDiagram` of Models, their attributes, and relationships.
4. **`route-map`** — a Mermaid diagram linking Endpoints to their handler Symbols.

For each, persist a `Diagram` (`type`, `source`). Diagrams are regenerated per Run so
they always reflect that Run's Code Map.

## Inputs / Outputs

- **In:** the Run's Code Map (`Symbol`s, `Call Edge`s, `Endpoint`s, `Model`s).
- **Out:** `Diagram`s (Mermaid source) for the Run.

## Domain Entities

- **Writes:** `Diagram`.
- **Reads:** `Symbol`, `Call Edge`, `Endpoint`, `Model`.

## Interfaces

- The Mermaid output shape (per diagram type) is a contract shared with the viewer and
  the report — define it in `/spec/interfaces/diagram-format.md` when implemented.

## Edge Cases & Known Gaps

- **Large graphs** — must be scoped/capped to stay legible; the omission must be
  visible (a note in the diagram/report), never a silent truncation.
- **Empty map** — produce a valid empty/placeholder diagram, not broken Mermaid.
- **Mermaid escaping** — Symbol names with characters special to Mermaid must be
  escaped so the generated source always parses.

## Testing (Pest)

- Unit: a fixture Code Map produces valid Mermaid for each type (assert on key nodes/edges).
- Unit: names needing escaping produce parseable Mermaid.
- Unit: a call graph over the node cap records the omission.

## Related

- ADR-0003
- `call-graph.md`, `endpoint-mapping.md`, `model-mapping.md`, `diagram-viewer.md`,
  `onboarding-report.md`
