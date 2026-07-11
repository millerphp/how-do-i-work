# Feature: Metrics Summary

**Group:** Map · **Status:** Draft · **Governs:** computing summary Metrics over the
Code Map.

## Summary

Once the Code Map is extracted, this stage computes headline **Metrics** — the
counts and sizes that give a new engineer an at-a-glance sense of scale, shown on the
Library and dashboard and used as the top of the Onboarding Report and Run Comparison.

## Behavior

1. **Compute** — derive metrics from the Run's Code Map, at minimum:
   - `source_files`, `loc` (total lines across Source Files)
   - `classes`, `interfaces`, `traits`, `enums`
   - `methods`, `functions`
   - `endpoints`
   - `models`
   - `call_edges` total, broken down by resolution kind: `calls_direct`,
     `calls_inferred`, `calls_polymorphic`, `calls_external`, and `calls_unresolved`
     (the enumerated runtime-only residue — our honesty counter, per ADR-0004)
2. **Persist** — store each as a `Metric` (`key`, `value`) against the Run.
3. **Expose** — Metrics are read by the Library, the dashboard, the report, and Run
   Comparison (as deltas).

## Inputs / Outputs

- **In:** the Run's `Source File`s, `Symbol`s, `Endpoint`s, `Model`s, `Call Edge`s.
- **Out:** `Metric`s for the Run.

## Domain Entities

- **Writes:** `Metric`.
- **Reads:** `Source File`, `Symbol`, `Endpoint`, `Model`, `Call Edge`.

## Edge Cases & Known Gaps

- Metric keys are a fixed, named set (no magic strings scattered in code — define an
  enum/constant list). Adding a metric = adding to that set and updating this spec.
- Empty repository → all counts zero (not an error).

## Testing (Pest)

- Unit: given a small fixture Code Map, each metric equals the known expected count.
- Unit: the resolution-kind breakdown sums to `call_edges`, and `calls_unresolved`
  reflects the Call Graph's enumerated runtime-only residue.

## Related

- `static-code-analysis.md`, `call-graph.md`, `endpoint-mapping.md`, `model-mapping.md`,
  `run-comparison.md`
