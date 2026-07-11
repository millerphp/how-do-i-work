# Feature: Run Comparison (rerun & diff)

**Group:** Compare · **Status:** Draft · **Governs:** rerunning a Repository and
diffing two Analysis Runs to see what changed.

## Summary

A codebase evolves, so **how do i work** remembers prior Analysis Runs and lets a User
**rerun** a Repository and see **what changed**. A Run Comparison computes the
difference between two complete Runs of the same Repository across Symbols, Endpoints,
Models, and Metrics.

## Behavior

1. **Rerun** — from the Library or dashboard, the User reruns a Repository. This runs
   the full pipeline again (fresh fetch → pinned `commit_sha` → new Run). Prior Runs
   are preserved. If the commit is unchanged from a complete Run, reuse it (OQ-7).
2. **Select pair** — a Comparison compares a `base_run` and a `head_run` of the same
   Repository. Selection is **user-driven: the User may pick any two complete Runs**
   of that Repository (OQ-11). The default view, when the User hasn't chosen, is the
   latest complete vs. the immediately previous complete Run.
3. **Compute diff**:
   - **Symbols** — added / removed / changed (e.g. new/removed classes and methods,
     changed visibility or relationships). Match Symbols by `fully_qualified_name`.
   - **Endpoints** — added / removed / changed (method, uri, handler, middleware).
   - **Models** — added / removed / changed (attributes, relationships).
   - **Metrics** — per-key delta (e.g. `classes` +3, `methods` −12, `endpoints` +1).
4. **Present** — show the diff in the dashboard (grouped, added/removed/changed) and
   allow it to be included in a report/download.

## Inputs / Outputs

- **In:** two complete `Analysis Run`s of one Repository (base, head).
- **Out:** a `Run Comparison` (symbol/endpoint/model changes + metric deltas).

## Domain Entities

- **Writes:** `Run Comparison` (may be computed on demand rather than persisted —
  decide when implemented).
- **Reads:** two `Analysis Run`s and their Code Maps + Metrics.

## Edge Cases & Known Gaps

- Only **complete** Runs are comparable; failed/in-progress Runs are excluded from
  selection.
- A Repository with only one Run → nothing to compare; UI states this and offers no picker.
- Same-commit base/head (reused Run) → an all-zero diff, shown as "no changes".
- Renames read as remove+add (no rename detection initially) — note as a known gap.

## Testing (Pest)

- Feature: rerunning creates a new Run and preserves the prior one.
- Unit: two fixture Code Maps yield the expected added/removed/changed sets and metric deltas.
- Unit: identical maps yield an empty diff (all-zero deltas).

## Related

- OQ-7, OQ-11
- `repository-library.md`, `repository-ingestion.md`, `metrics-summary.md`,
  `analysis-dashboard.md`
