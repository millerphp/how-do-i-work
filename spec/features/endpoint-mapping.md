# Feature: Endpoint Mapping

**Group:** Map · **Status:** Draft · **Governs:** discovering HTTP Endpoints and the
Symbols that handle them.

## Summary

This extractor discovers the Repository's **Endpoints** — the HTTP surface a new
engineer most wants to see first — by statically reading route definitions. Initial
scope is **Laravel routing conventions**, behind a per-framework extractor seam so
more frameworks can be added later without reworking the pipeline (ADR-0007).

## Behavior

1. **Locate route definitions** — read route files/registrations (e.g. `routes/*.php`
   `Route::get/post/...`, resource/controller routes) from the source, statically.
2. **Extract each Endpoint** — `http_method`, `uri`, the `handler` (controller class +
   method → a `handler_symbol_id`, or a closure with none), and `middleware[]`.
3. **Link handlers** — resolve the handler to a known `Symbol` where possible so the
   dashboard can jump from an Endpoint to its controller action.
4. **Persist** — write `Endpoint`s against the Run for diagrams (route map) and the report.

## Inputs / Outputs

- **In:** the Run's source + `Symbol`s.
- **Out:** `Endpoint`s for the Run.

## Domain Entities

- **Writes:** `Endpoint`.
- **Reads:** `Symbol` (to link handlers).

## Edge Cases & Known Gaps

- **Non-Laravel frameworks** (Symfony, Slim, plain PHP) — not extracted initially;
  reported as "no endpoints detected for a supported framework" with a note (ADR-0007).
- **Dynamically registered routes** (built in loops, from config/DB) — invisible to
  static reading (ADR-0001); noted as a gap.
- **Route groups / prefixes / middleware groups** — must be composed so each
  Endpoint's final `uri` and `middleware[]` reflect inherited group settings.
- **Closure handlers** — Endpoint recorded with no `handler_symbol_id`.

## Testing (Pest)

- Unit: a fixture `routes/web.php` with `Route::get('/x', [C::class, 'show'])` yields
  one Endpoint with method GET, uri `/x`, handler linked to `C::show`.
- Unit: a route group with prefix + middleware composes the final uri and middleware.
- Unit: a closure route yields an Endpoint with no handler Symbol.

## Related

- ADR-0001, ADR-0007
- Interface: `/spec/interfaces/framework-extraction.md` (`EndpointExtractor` seam)
- `static-code-analysis.md`, `diagram-generation.md`, `onboarding-report.md`
