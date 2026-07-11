# Interface: Report Format

**Produced by:** `onboarding-report.md` · **Status:** Draft · **Realizes:** ADR-0003.

## Purpose

Pin the structure of the Onboarding Report so it is stable across Runs (readable, and
diff-able between Runs) and renders cleanly on GitHub and other Markdown viewers.

## Structure

A single Markdown document with a fixed section order and stable heading anchors:

```
# Onboarding Report — <repo name>

<!-- metadata block -->
- Repository: <url>
- Ref: <ref>  ·  Commit: <commit_sha>
- Generated: <generated_at ISO-8601>

## At a glance            # headline Metrics (table)
## Architecture           # class Diagram (```mermaid) + short narrative
## Endpoints              # table: method | uri | handler | middleware  + route-map ```mermaid
## Models                 # per Model: attributes + relationships       + model ```mermaid
## Call Graph             # (scoped) call-graph ```mermaid + resolution-kind counts
## Known Gaps             # parse gaps + enumerated `unresolved` calls + static-analysis limits
```

## Rules

- **Fixed section order and headings** (above) — do not reorder or rename; this is
  what keeps two Runs' reports comparable.
- **Diagrams embed as fenced ` ```mermaid ` blocks** using the exact `source` from the
  Diagram Format contract (single source of truth, ADR-0003).
- **Known Gaps is mandatory and never empty-by-omission:** it states parse gaps and
  lists the enumerated `unresolved` calls (ADR-0001/0004) so the reader trusts the
  report's boundaries. If there are none, say so explicitly.
- **No silent truncation.** Large sections (e.g. hundreds of Endpoints) may summarize
  with counts, but any omission is stated in-line.
- **Deterministic** for a given Run: same Code Map → same Markdown (stable ordering,
  e.g. Symbols sorted by fully-qualified name).

## Related

- ADR-0001, ADR-0003, ADR-0004; `onboarding-report.md`, `diagram-format.md`,
  `metrics-summary.md`
