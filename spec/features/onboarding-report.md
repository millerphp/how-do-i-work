# Feature: Onboarding Report (Markdown export)

**Group:** Export · **Status:** Draft · **Governs:** compiling and downloading the
Markdown Onboarding Report.

## Summary

The deliverable of the whole pipeline: a single **downloadable Markdown** document
that orients a new engineer to the Repository. It compiles the Run's Metrics, Code
Map highlights, Endpoints, Models, and Diagrams into one readable file, with diagrams
embedded as Mermaid code fences (ADR-0003) so they render on GitHub.

## Behavior

1. **Compile** — for a complete Run, generate `markdown` with sections:
   - **Overview** — repo URL, ref, `commit_sha`, generated timestamp.
   - **At a glance** — the headline Metrics.
   - **Architecture** — the class Diagram (Mermaid fence) + a short narrative.
   - **Endpoints** — a table of Endpoints (method, uri, handler, middleware) + the
     route-map Diagram.
   - **Models** — Models, attributes, relationships + the ER Diagram.
   - **Call Graph** — the (scoped) call-graph Diagram + notes on omissions/unresolved calls.
   - **Known gaps** — parse gaps and static-analysis limitations (ADR-0001) so the
     reader trusts the report's boundaries.
2. **Store** — persist as the Run's one `Onboarding Report` (`markdown`, `generated_at`).
3. **Download** — the User can download the `.md` file from the dashboard.

## Inputs / Outputs

- **In:** the Run's `Metric`s, `Symbol`s, `Endpoint`s, `Model`s, `Diagram`s.
- **Out:** one `Onboarding Report` (Markdown) per Run, downloadable.

## Domain Entities

- **Writes:** `Onboarding Report`.
- **Reads:** `Metric`, `Symbol`, `Endpoint`, `Model`, `Diagram`.

## Interfaces

- The report's section structure is a contract worth pinning in
  `/spec/interfaces/report-format.md` so it stays stable across Runs (and diff-able).

## Edge Cases & Known Gaps

- Empty repo → a valid report that states nothing was found, not a broken file.
- The embedded Mermaid must match exactly what the Diagram Viewer renders (single
  source per Diagram, ADR-0003).
- Very large sections (hundreds of endpoints) → consider summarizing with counts +
  the full list; note any truncation explicitly (no silent caps).

## Testing (Pest)

- Feature: a complete Run produces a report containing each required section and the
  headline metrics.
- Feature: downloading returns a `.md` file with the stored markdown.
- Unit: diagrams are embedded as fenced ```mermaid blocks.

## Related

- ADR-0001, ADR-0003
- `metrics-summary.md`, `diagram-generation.md`, `analysis-dashboard.md`
