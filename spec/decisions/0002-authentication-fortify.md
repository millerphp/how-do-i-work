# ADR 0002 — Authentication via Laravel Fortify, data scoped per User

**Status:** Accepted

## Context

Using the app requires logging in, and each User keeps a private Repository Library —
their memory of the codebases they've analyzed. We need an authentication backend and
a clear ownership rule for data. Laravel Fortify is already in the application's stack.

## Decision

- Authentication is handled by **Laravel Fortify** (session-based, cookie
  authentication), fronted by the Inertia + Vue UI.
- Every **Repository**, **Analysis Run**, and everything derived from a Run
  (Code Map, Diagrams, Report, Run Comparison) is **owned by and scoped to a User**.
  A User can only see and act on their own data, enforced by policy/authorization.
- Registration is open self-service for now (see OQ-10).

## Consequences

- **Enables:** a per-User Repository Library and history; straightforward
  authorization (owner-only) on every resource.
- **Constrains:** all analysis routes require an authenticated User; queued analysis
  jobs must carry the owning `user_id` so results are attributed correctly. Sharing a
  Repository or Report between Users is out of scope until specified.

## Supersedes / Superseded by

None.
