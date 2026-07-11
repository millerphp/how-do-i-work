# Feature: Authentication

**Group:** Account · **Status:** Draft · **Governs:** login, registration, logout,
and per-User data scoping.

## Summary

A visitor must authenticate before using **how do i work**. Authentication is handled
by Laravel Fortify (ADR-0002), session-based, fronted by Inertia + Vue pages. Every
Repository and Analysis Run is owned by the authenticated User; a User only ever sees
their own data.

## Behavior

1. **Registration** — a visitor registers with name, email, and password. On success
   they are authenticated and land on the Repository Library. Registration is open
   self-service (OQ-10).
2. **Login** — an existing User logs in with email + password and lands on their
   Repository Library. Failed attempts are throttled by Fortify defaults.
3. **Logout** — an authenticated User can log out, ending the session.
4. **Guarding** — all application routes except the auth pages require an
   authenticated User. Unauthenticated requests are redirected to login.
5. **Scoping** — every query for Repositories, Analysis Runs, Diagrams, Reports, and
   Run Comparisons is constrained to `auth()->id()`. A User requesting another User's
   resource receives a 403 (authorization policy), never a silent empty result.

## Inputs / Outputs

- **In:** registration form (name, email, password), login form (email, password).
- **Out:** an authenticated session; redirect to the Repository Library.

## Domain Entities

- **Writes:** `User`.
- **Reads:** `User` (on login).

## Glossary Terms

User, Repository Library.

## Edge Cases & Known Gaps

- Duplicate email on registration → validation error, no User created.
- Password reset / email verification: use Fortify's features if enabled; specify
  here if/when turned on. Not required for the first build.
- Two Users submitting the same GitHub URL each get their own Repository entry
  (scoping is per-User); cross-User sharing is out of scope.

## Testing (Pest)

- Feature: guests are redirected from protected routes to login.
- Feature: a User can register, log in, and log out.
- Feature: a User cannot read or act on another User's Repository/Run (403).
- Use the `User` factory; follow the `fortify-development` skill for auth flows.

## Related

- ADR-0002 (authentication via Fortify, per-User scoping)
- `repository-library.md`
