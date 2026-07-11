# Feature: Repository Ingestion

**Group:** Ingest · **Status:** Draft · **Governs:** submitting a Repository + Ref,
fetching its source safely, pinning a commit, and creating an Analysis Run.

## Summary

Ingestion is the front door of the pipeline. A User submits a GitHub PHP repository
URL and an optional ref; the app records/updates the Repository in their Library,
fetches the source **without executing it** (ADR-0001), pins the exact commit SHA, and
creates a queued Analysis Run for the downstream stages to process.

## Behavior

1. **Submit** — the User provides a GitHub `url` and optional `ref` (branch/tag/SHA;
   default branch if omitted).
2. **Validate** — the URL must be a well-formed GitHub repository URL. Public
   repositories only for now (OQ-9); reject others with a clear message.
3. **Upsert Repository** — reuse the User's existing Repository for that URL or create
   one; set/refresh `default_ref` and `last_accessed_at`.
4. **Create Analysis Run** — create an `Analysis Run` in status `queued` tied to the
   Repository, recording the requested `ref`.
5. **Fetch source** — a queued job performs a **shallow `git clone` at the ref**,
   source only, no history and **no dependency install / no execution** (OQ-3). It
   resolves and stores the exact `commit_sha`.
6. **Cache check** — if a **complete** Run already exists for this Repository at the
   same `commit_sha`, reuse it instead of recomputing (OQ-7); the new Run may be
   short-circuited to reference the cached result.
7. **Advance** — on successful fetch, the Run moves to `reading` and hands off to
   `static-code-analysis.md`. On failure, the Run is marked `failed` with an `error`.

## Inputs / Outputs

- **In:** `url` (GitHub), `ref` (optional), authenticated User.
- **Out:** a `Repository` (created/updated) and an `Analysis Run` (queued → reading),
  with a checked-out source tree on the worker and a pinned `commit_sha`.

## Domain Entities

- **Writes:** `Repository`, `Analysis Run` (status, ref, commit_sha, timestamps).
- **Reads:** existing `Analysis Run`s for cache reuse.

## Interfaces

- Repository fetch is behind an injected interface (e.g. `SourceFetcher`) so the
  clone mechanism is swappable and testable without network. Define in
  `/spec/interfaces/` when implemented.

## Edge Cases & Known Gaps

- Nonexistent repo / bad ref / network failure → Run `failed` with a readable `error`;
  the Library surfaces it and offers retry.
- Private/authenticated repos → rejected for now (OQ-9).
- Non-PHP or empty repositories → allowed to proceed; downstream extractors report
  zero PHP Source Files rather than erroring (OQ-8).
- Very large repos → no hard cap yet (OQ-8); revisit if runs get slow.

## Testing (Pest)

- Feature: submitting a valid URL creates a Repository + queued Run (job dispatched).
- Feature: resubmitting a known URL reuses the Repository (no duplicate).
- Feature: an unreachable/invalid repo marks the Run `failed` with an error, using a
  fake `SourceFetcher` (no real network).
- Feature: a same-commit resubmit reuses the cached complete Run.

## Related

- ADR-0001 (read, don't execute), OQ-3/7/8/9
- `repository-library.md`, `static-code-analysis.md`, `run-comparison.md`
