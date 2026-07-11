# Interface: SourceFetcher

**Consumed by:** `repository-ingestion.md` · **Status:** Draft

## Purpose

Fetch a Repository's source at a ref into a local working tree and pin the exact
commit, **without executing it or installing its dependencies** (ADR-0001). Injected
(DIP) so the fetch mechanism is swappable and tests never touch the network.

## Contract

```php
interface SourceFetcher
{
    /**
     * Fetch source for $url at $ref into a local directory and resolve the commit.
     *
     * MUST NOT: run the code, boot it, or run `composer install` (ADR-0001).
     * SHOULD: shallow-fetch source only (no history) at the given ref.
     *
     * @throws SourceFetchException on invalid URL, unknown ref, or transport failure.
     */
    public function fetch(string $url, ?string $ref): FetchedSource;
}
```

### FetchedSource (return shape)

```php
/**
 * @property string $path       Absolute path to the checked-out source tree (local).
 * @property string $commitSha  The exact commit that was fetched (pins the Run).
 * @property string $ref        The ref that was requested/resolved.
 */
```

### Errors

- `SourceFetchException` — carries a human-readable reason (bad URL, ref not found,
  network/permission failure). Ingestion maps this to a `failed` Analysis Run with
  that reason in `error`.

## Implementations

- **`GitSourceFetcher`** — shallow `git clone --depth 1` at the ref (OQ-3), source
  only, no dependency install, no execution. Public repos only for now (OQ-9).
- **`FakeSourceFetcher`** — test double returning a fixture tree + fixed `commitSha`;
  no network.

## Invariants

- Never executes target code or installs its dependencies to run them (ADR-0001).
- The returned `commitSha` is exact and is what the Run and cache key (OQ-7) use.

## Related

- ADR-0001; OQ-3, OQ-7, OQ-9; `repository-ingestion.md`
