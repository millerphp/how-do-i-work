# ADR 0006 — Analysis runs as queued background jobs

**Status:** Accepted

## Context

Complete static resolution over a whole repository (ADR-0004) is heavy: fetch source,
parse every file, build the Symbol Table and Type Index, resolve the Call Graph,
extract endpoints/models, compute metrics, generate diagrams, and compile the report.
Doing this inside the HTTP request that submits a Repository would block the User and
risk timeouts.

## Decision

An Analysis Run executes **asynchronously as queued background jobs** (Laravel queue).
Submitting a Repository (or a Rerun) enqueues the work and returns immediately with a
Run in `queued`. The Run advances through its statuses
(`queued` → `reading` → `mapping` → `diagramming` → `complete`/`failed`) as the
job(s) progress. The dashboard **polls** the Run's status and renders results when it
reaches `complete` (Inertia polling), or shows the `error` on `failed`.

Each job carries the owning `user_id` (ADR-0002) so results are attributed correctly.

## Consequences

- **Enables:** long, expensive analyses without blocking requests; natural retry and
  failure handling; the pipeline stages map onto job steps/status transitions.
- **Constrains:** requires a running queue worker in every environment (and in tests,
  jobs are run synchronously / faked); the UI must handle in-progress states with
  skeletons and polling rather than assuming data is present.

## Supersedes / Superseded by

Resolves OQ-4. Builds on ADR-0002 (per-User scoping) and ADR-0004 (why it's heavy).
