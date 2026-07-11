# Feature: Analysis Dashboard

**Group:** UI · **Status:** Draft · **Governs:** the Vue UI that ties the pipeline
together — submitting repos, watching Run status, and browsing a Code Map.

## Summary

The Analysis Dashboard is where a User works: add/rerun a Repository, watch an
Analysis Run progress, and explore a completed Run's Code Map — Metrics, Symbols,
Endpoints, Models, Diagrams (rendered in-browser), the Run Comparison, and the report
download. Built with Inertia + Vue.

## Behavior

1. **Submit / rerun** — a form to add a Repository (URL + ref) and a rerun action;
   both kick off ingestion and return to a Run view.
2. **Live status** — while a Run is `queued`/`reading`/`mapping`/`diagramming`, show
   progress and poll until `complete` or `failed` (Inertia polling; see Inertia v3
   docs). A `failed` Run shows its `error` and offers rerun.
3. **Browse a complete Run**:
   - **Overview** — headline Metrics.
   - **Symbols** — browse/search classes, interfaces, traits, enums, methods, functions.
   - **Endpoints** — table (method, uri, handler, middleware), linking to handler Symbols.
   - **Models** — attributes and relationships.
   - **Diagrams** — the in-browser Diagram Viewer (`diagram-viewer.md`).
   - **Changes** — the Run Comparison vs. the previous Run (`run-comparison.md`).
   - **Report** — download the Markdown Onboarding Report.
4. **History** — access prior Runs of the Repository and pick any two to compare.

## Inputs / Outputs

- **In:** the authenticated User's Repositories and their Runs (Inertia props).
- **Out:** rendered dashboard; actions that trigger ingestion/rerun/download.

## Domain Entities

- **Reads:** `Repository`, `Analysis Run`, `Metric`, `Symbol`, `Endpoint`, `Model`,
  `Diagram`, `Run Comparison`, `Onboarding Report` — all scoped to the User.
- **Writes:** none directly (delegates to ingestion/rerun features).

## Frontend Notes

- Inertia v3 + Vue; single-root components; follow `inertia-vue-development` and use
  Wayfinder for links/actions to backend routes.
- Use deferred props with a skeleton/pulsing empty state for heavy Code Map sections.
- Poll Run status only while a Run is in progress; stop when terminal.

## Edge Cases & Known Gaps

- In-progress Run → sections that need a complete Code Map show skeletons, not errors.
- Large lists (symbols, endpoints) → paginate/virtualize; search to narrow.
- All User-facing data is authorization-scoped (ADR-0002); no cross-User access.

## Testing

> Decision: **feature-tests-only** — no Pest browser/Playwright plugin.

- Feature: submitting a repo (analysis faked/queued) transitions Run status; a
  completed Run's page receives the expected Inertia props (overview, endpoints,
  models, diagrams' Mermaid source).
- Feature: the dashboard only exposes the authenticated User's data (owner-scoped).
- `npm run types:check` + `npm run build` cover the Vue compiling.

## Related

- ADR-0002, ADR-0003
- `repository-library.md`, `repository-ingestion.md`, `diagram-viewer.md`,
  `run-comparison.md`, `onboarding-report.md`
