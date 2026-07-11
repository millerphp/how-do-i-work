# Interface: PhpAstParser

**Consumed by:** `static-code-analysis.md` · **Status:** Draft

## Purpose

Turn PHP source text into an AST for extraction, **purely by parsing — never by
executing, including, or `eval`-ing it** (ADR-0001). Injected (DIP) so the concrete
parser (`nikic/php-parser`, ADR-0005) is swappable and extraction can be tested
against fixture ASTs.

## Contract

```php
interface PhpAstParser
{
    /**
     * Parse one file's source into an AST.
     *
     * MUST NOT execute, include, autoload, or eval the source (ADR-0001).
     * MUST NOT throw on syntax errors — return them as parse gaps so one bad file
     * does not abort the Run.
     *
     * @param string $code Raw file contents.
     * @param string $path Repo-relative path, for diagnostics.
     */
    public function parse(string $code, string $path): ParsedFile;
}
```

### ParsedFile (return shape)

```php
/**
 * @property string        $path    Repo-relative path.
 * @property list<Node>     $ast     Top-level AST nodes (empty when unparseable).
 * @property list<ParseGap> $gaps    Syntax errors / unparseable regions (path, line, message).
 */
```

## Implementations

- **`nikic/php-parser`** (ADR-0005 — the de-facto standard). Wrapped behind this
  interface so nothing downstream depends on the concrete node types directly where
  avoidable.
- **Test doubles** feed hand-built or fixture ASTs.

## Invariants

- Parsing only — no execution, ever (ADR-0001).
- Unparseable input yields an empty `ast` + a recorded `ParseGap`, never a fatal error.
- Deterministic: same bytes → same AST + gaps (supports the OQ-7 commit cache).

## Related

- ADR-0001, ADR-0005; `static-code-analysis.md`, `resolution-engine.md`
