# Open Questions

Unknowns that need a decision or confirmation. Each has a **safe default** we proceed
with until told otherwise. Resolve items by turning them into an ADR, a feature spec,
or a glossary entry, then move them to **Resolved** below.

| # | Question | Safe default (in effect until resolved) |
| --- | --- | --- |
| _(none open)_ | All questions raised so far are resolved. Add new ones here as they arise. | |

**Resolved**

- ~~OQ-1 — Which PHP parser?~~ → **`nikic/php-parser`**, behind the `PhpAstParser` interface. See ADR-0005.
- ~~OQ-2 — Which diagram format?~~ → **Mermaid**, rendered in-browser and embedded in the report. See ADR-0003.
- ~~OQ-3 — How is a repository fetched?~~ → **Shallow `git clone`** at the pinned ref; source only, no history, no dependency install.
- ~~OQ-4 — Sync or queued analysis?~~ → **Queued background jobs** (Laravel queue); the UI polls Run status. See ADR-0006.
- ~~OQ-5 — Framework scope for endpoints/models?~~ → **Laravel-first**, behind a per-framework extractor seam so more frameworks can be added later. See ADR-0007.
- ~~OQ-6 — Call graph resolution depth?~~ → **Complete static resolution** (whole-program type inference, polymorphic fan-out); everything else enumerated as `unresolved`. Never execute (ADR-0001). See ADR-0004.
- ~~OQ-7 — Cache analyses by commit?~~ → **Yes, cache by `commit_sha`**; a Rerun at an unchanged commit re-serves the existing complete Run.
- ~~OQ-8 — Size / language limits?~~ → **No size cap.** Analyze `.php` files only.
- ~~OQ-9 — Private repositories?~~ → **Public repos only for the POC.** Per-User GitHub auth for private repos is a later enhancement.
- ~~OQ-10 — Registration model?~~ → **Open self-service** registration via Fortify.
- ~~OQ-11 — Which two Runs does a comparison use?~~ → **User-selectable — any two complete Runs of the same Repository.** Default view is latest vs. immediately previous.
- ~~Auth mechanism?~~ → **Laravel Fortify**, session-based. See ADR-0002.
