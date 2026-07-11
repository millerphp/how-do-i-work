# Feature: Repository Library

**Group:** Account · **Status:** Draft · **Governs:** the User's remembered set of
Repositories — listing, recency, and revisiting.

## Summary

The Repository Library is the app's memory of every codebase a User has analyzed. It
is the User's home surface after login: a list of their Repositories, each showing its
latest Analysis Run at a glance, with actions to open, rerun, or add a new Repository.

## Behavior

1. **Listing** — show the authenticated User's Repositories, most-recently-accessed
   first (by `last_accessed_at`). Each row shows: repo name/URL, the ref, the latest
   Run's status and finish time, and headline Metrics (e.g. classes, endpoints).
2. **Revisiting** — submitting a URL already in the Library does **not** create a
   duplicate; it reuses the existing Repository (unique per `(user_id, url)`) and
   updates `last_accessed_at`. See `repository-ingestion.md` for what happens next.
3. **Opening** — selecting a Repository navigates to its latest complete Analysis Run
   in the analysis dashboard, with access to prior Runs.
4. **Rerun entry point** — each Repository offers "Rerun" (see `run-comparison.md`).
5. **Empty state** — a User with no Repositories sees a prompt to add their first one.

## Inputs / Outputs

- **In:** the authenticated User (implicit); optional sort/filter of the list.
- **Out:** the list of the User's Repositories with latest-Run summaries.

## Domain Entities

- **Reads:** `Repository` (scoped to User), each Repository's latest `Analysis Run`
  and its `Metric`s.
- **Writes:** `Repository.last_accessed_at` on revisit (via ingestion).

## Glossary Terms

Repository Library, Repository, Analysis Run, Rerun, Metric.

## Edge Cases & Known Gaps

- A Repository whose latest Run `failed` shows the failure and offers a rerun.
- A Repository whose latest Run is still in progress shows live status (dashboard
  polls; see `analysis-dashboard.md`).
- Deleting a Repository from the Library (and its Runs) — desirable; specify when
  built. Not required for the first build.

## Testing (Pest)

- Feature: the Library lists only the authenticated User's Repositories, ordered by recency.
- Feature: resubmitting a known URL reuses the Repository and bumps recency (no duplicate).
- Feature: empty state renders for a User with no Repositories.

## Related

- `authentication.md`, `repository-ingestion.md`, `run-comparison.md`, `analysis-dashboard.md`
