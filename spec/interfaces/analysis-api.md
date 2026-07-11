# Interface: Analysis API (routes & Inertia props)

**Consumed by:** `analysis-dashboard.md`, `repository-library.md`,
`repository-ingestion.md`, `run-comparison.md`, `onboarding-report.md` ·
**Status:** Draft

## Purpose

The HTTP surface between the Vue frontend and the backend. Inertia-rendered pages plus
a few plain actions (submit, rerun, download). All routes require an authenticated
User and are **owner-scoped** (ADR-0002): another User's resource returns 403. Use
named routes / Wayfinder from the frontend (no hard-coded URLs).

## Routes

| Method | URI (name) | Purpose | Returns |
| --- | --- | --- | --- |
| GET | `/library` (`library`) | Repository Library home | Inertia page, `repositories[]` (below) |
| POST | `/repositories` (`repositories.store`) | Submit a URL + ref (ingestion) | Redirect to the new Run |
| POST | `/repositories/{repository}/runs` (`repositories.runs.store`) | Rerun | Redirect to the new Run |
| GET | `/runs/{run}` (`runs.show`) | Dashboard for a Run (polls while in progress) | Inertia page, `run` (below) |
| GET | `/runs/{run}/report` (`runs.report`) | Download the Markdown report | `.md` file download |
| GET | `/runs/{run}/comparison` (`runs.comparison`) | Diff any two Runs of the repo via `?base=&head=` (both selectable; defaults to latest vs. previous — OQ-11). Both must be complete Runs of the same Repository | Inertia page / partial, `comparison` (below) |

## Prop shapes

```
repositories[]:  { id, url, name, defaultRef, lastAccessedAt,
                   latestRun: { id, status, finishedAt, metrics: { classes, methods, endpoints, models } } }

run:  { id, status, ref, commitSha, startedAt, finishedAt, error?,
        metrics: { … },                          // metrics-summary keys, incl. resolution-kind counts
        symbols: paginated<Symbol>,              // browsable/searchable
        endpoints: [ { httpMethod, uri, handler?: SymbolRef, middleware[] } ],
        models: [ { name, attributes[], relationships: [ { name, type, related } ] } ],
        diagrams: [ Diagram ],                    // see diagram-format.md
        report: { available: bool, generatedAt? },
        previousRunId?: id }                      // for the default comparison

comparison:  { baseRunId, headRunId,
               symbolChanges: { added[], removed[], changed[] },
               endpointChanges: { added[], removed[], changed[] },
               modelChanges: { added[], removed[], changed[] },
               metricDeltas: { <key>: <signed int> } }
```

## Rules

- **Auth + ownership** on every route (ADR-0002); use an authorization policy, return
  403 on foreign resources — never a silent empty payload.
- **Polling** (`runs.show`) only while `status` is non-terminal; the frontend stops on
  `complete`/`failed` (see Inertia v3 polling).
- **Heavy props** (`symbols`, `diagrams`) SHOULD use Inertia deferred props with a
  skeleton empty state.
- Shapes here mirror the domain model and `metrics-summary.md`; keep them in sync when
  either changes.

## Related

- ADR-0002, ADR-0006 (queued); OQ-11; `analysis-dashboard.md`, `run-comparison.md`,
  `diagram-format.md`, `report-format.md`
