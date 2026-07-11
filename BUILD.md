# BUILD.md — Execution Plan

> **This file is the execution source of truth** — the *order* to build in and the
> *definition of done*. `/spec` is the **behavioral** source of truth (*what* to
> build). When they disagree: the spec wins on behavior; `BUILD.md` wins on sequencing
> and the done-bar. See `CLAUDE.md` for the spec-driven process.

Work **milestone by milestone (M0 → M12)**. Do not skip ahead — every step must leave
the tree compiling, formatted, type-clean, and green. Tick a checkbox only when its
**Definition of Done** holds.

---

## Definition of Done (applies to every step)

A step is done only when all of these pass locally:

- `vendor/bin/pint --format agent` — no style changes needed (PHP formatted).
- `vendor/bin/phpstan analyse` — Larastan clean (see `phpstan.neon`).
- `php artisan test --compact` — all Pest tests green, **including new/updated tests
  for the code the step introduces** (test enforcement is non-negotiable — CLAUDE.md).
- For any frontend change: `npm run build` succeeds and `eslint` is clean.

Per-milestone extras are listed under each milestone.

### Testing conventions

- Most tests are **feature tests**; extractors and the resolution engine get focused
  **unit tests** against fixture ASTs / fixture source trees.
- **No network, no execution in tests.** Bind the fake `SourceFetcher` and feed
  fixtures; queued jobs run synchronously (`Queue::fake()` / sync driver). This
  mirrors ADR-0001 — we never run target code, and tests never clone real repos.
- Vue surfaces get **Pest v4 browser tests** (smoke: renders with no JS console
  errors; key interactions work).

### Backend during the build

- Dev/manual runs may clone **real public repositories** (OQ-9) via the git
  `SourceFetcher` and process them on the queue worker.
- CI/automated tests use the fake fetcher + committed fixtures only.

---

## Milestones

### M0 — Foundations `[ ]`

Baseline app is healthy and the quality gates run.

- [ ] Confirm the app boots (Inertia + Vue) and the DoD toolchain runs green on a clean checkout.
- [ ] Add a scratch smoke test so `php artisan test` has a green baseline.
- [ ] Document the local run command(s) (`composer run dev` / `npm run dev`) — do not add deps.

**DoD:** all gates green on `main` with zero app features yet.

---

### M1 — Authentication `[ ]`
**Specs:** `features/authentication.md` · **ADR-0002**

- [ ] Enable Fortify login / registration (open self-service, OQ-10) / logout.
- [ ] Inertia + Vue auth pages (activate the `fortify-development` + `inertia-vue-development` skills).
- [ ] Guard all app routes; redirect guests to login.
- [ ] Establish the owner-scoping convention (authorization policy base) all later resources use.

**DoD (+):** feature tests — guests redirected; register/login/logout work; a User cannot reach another User's resource (403).

---

### M2 — Domain persistence `[ ]`
**Specs:** `domain/domain-model.md` · **GLOSSARY.md**

- [ ] Migrations + Eloquent models for: `Repository`, `AnalysisRun`, `SourceFile`,
      `Symbol`, `CallEdge`, `Endpoint`, `Model` (analyzed-model record), `Metric`,
      `Diagram`, `OnboardingReport`. (`RunComparison` is computed — no table unless we choose to persist.)
- [ ] Fields/enums per the domain model (Run `status`; `CallEdge.resolution`, `call_site`).
- [ ] Ownership: everything traces to a `user_id`; policies enforce owner-only.
- [ ] Factories (+ useful states) for every model; seeders where helpful.
- [ ] Use glossary terms verbatim in class/field names.

**DoD (+):** unit/feature tests for relationships, scoping, and factory states.

---

### M3 — Repository Library & ingestion skeleton `[ ]`
**Specs:** `features/repository-ingestion.md`, `features/repository-library.md`,
`interfaces/source-fetcher.md` · **ADR-0006** · OQ-3/7/9

- [ ] `SourceFetcher` interface; `GitSourceFetcher` (shallow clone, source only, no deps/exec) + `FakeSourceFetcher`.
- [ ] Submit action: validate GitHub URL, upsert `Repository` (unique per user+url), create a `queued` `AnalysisRun`.
- [ ] Queue job that fetches source, pins `commit_sha`, and advances the Run to `reading`; `failed` + `error` on failure.
- [ ] Commit cache (OQ-7): reuse a complete Run at the same `commit_sha`.
- [ ] Repository Library page: list the User's repos by recency with latest-Run summary + empty state.

**DoD (+):** feature tests with the fake fetcher — submit creates repo+queued run; resubmit reuses repo; failure path; cache reuse; library lists only the User's repos.

---

### M4 — Parsing & Symbol extraction `[ ]`
**Specs:** `features/static-code-analysis.md`, `interfaces/php-ast-parser.md` ·
**ADR-0005**, **ADR-0001**

- [ ] `PhpAstParser` interface bound to `nikic/php-parser` (add dependency — approved via ADR-0005).
- [ ] Enumerate `.php` Source Files (no size cap, OQ-8); record path/size/lines.
- [ ] Extract `Symbol`s (class/interface/trait/enum/method/function/property) with namespace, FQN, visibility, ownership, and `extends`/`implements`/`uses_traits`.
- [ ] Build the whole-program **Symbol Table** + **type index** (parse all files before resolving).
- [ ] Parse errors → recorded gaps, never fatal.

**DoD (+):** unit tests over fixture files — Symbols/relationships correct; unparseable fixture records a gap and continues.

---

### M5 — Resolution engine & Call Graph `[ ]`
**Specs:** `features/call-graph.md`, `interfaces/resolution-engine.md` ·
**ADR-0004** (under **ADR-0001**)

- [ ] `SymbolTable` / `TypeInference` / `CallResolver` per the interface.
- [ ] Resolve call sites to `CallEdge`s tagged `direct` / `inferred` / `polymorphic` / `external` / `unresolved`.
- [ ] Interface/abstract receivers fan out to all in-source implementers (polymorphic).
- [ ] Enumerate every `unresolved` call with its call site — never fabricate an edge.
- [ ] Advance the Run to `mapping`.

**DoD (+):** unit tests for each resolution kind (direct, inferred via injected type, polymorphic fan-out, unresolved records site, external, self-recursion).

---

### M6 — Framework extraction (endpoints & models) `[ ]`
**Specs:** `features/endpoint-mapping.md`, `features/model-mapping.md`,
`interfaces/framework-extraction.md` · **ADR-0007**

- [ ] `FrameworkDetector` (composer.json + conventions, static only) + registry.
- [ ] `LaravelEndpointExtractor` — routes/groups/prefixes/middleware; handlers linked to Symbols.
- [ ] `LaravelModelExtractor` — Eloquent attributes + relationships with targets.
- [ ] "No supported framework" → empty results + recorded note (not silence).

**DoD (+):** unit tests — route/group composition, closure handler, Eloquent attrs/relationships, non-model class not misdetected, unsupported-framework note.

---

### M7 — Metrics `[ ]`
**Specs:** `features/metrics-summary.md`

- [ ] Compute the fixed Metric set (counts, LOC, endpoints, models, call-edge resolution-kind breakdown incl. `calls_unresolved`).
- [ ] Named metric-key constants/enum (no magic strings).

**DoD (+):** unit tests — each metric equals the known fixture count; kind breakdown sums to `call_edges`.

---

### M8 — Diagram generation `[ ]`
**Specs:** `features/diagram-generation.md`, `interfaces/diagram-format.md` · **ADR-0003**

- [ ] Generate Mermaid `Diagram`s: `class`, `call-graph`, `model`, `route-map`.
- [ ] Escaping so output always parses; empty-map placeholder valid.
- [ ] Legibility caps for large graphs → `truncated` + `omittedNote` (no silent truncation).
- [ ] Advance the Run to `diagramming` → `complete`.

**DoD (+):** unit tests — valid Mermaid per type; escaping; cap records omission.

---

### M9 — Onboarding report `[ ]`
**Specs:** `features/onboarding-report.md`, `interfaces/report-format.md` ·
**ADR-0001/0003**

- [ ] Compile the Markdown report with the fixed section order; embed diagrams as ```mermaid fences.
- [ ] Mandatory **Known Gaps** (parse gaps + enumerated `unresolved` calls); deterministic ordering.
- [ ] Download route returns the `.md`.

**DoD (+):** feature tests — report has each section + headline metrics; download returns the markdown; diagrams embedded as mermaid fences.

---

### M10 — Run comparison `[ ]`
**Specs:** `features/run-comparison.md` · OQ-11

- [ ] Rerun creates a new Run, preserving prior Runs.
- [ ] Compute the diff (symbols/endpoints/models added/removed/changed + metric deltas), matching Symbols by FQN.
- [ ] User-selectable pair — **any two complete Runs** of the repo; default latest vs previous.

**DoD (+):** feature test — rerun preserves history; unit tests — expected diff sets + metric deltas; identical maps → empty diff.

---

### M11 — Analysis dashboard (Vue) `[ ]`
**Specs:** `features/analysis-dashboard.md`, `features/diagram-viewer.md`,
`interfaces/analysis-api.md` · **ADR-0002/0003/0006**

- [ ] Routes + Inertia props per `analysis-api.md` (Wayfinder for links/actions).
- [ ] Submit / rerun forms; live Run status via polling while in progress (stop when terminal).
- [ ] Browse the Code Map: symbols (search/paginate), endpoints, models, metrics.
- [ ] **Diagram Viewer** — client-side Mermaid render, type switch, pan/zoom, copy source, graceful render-failure fallback.
- [ ] Comparison view with the two-Run picker; report download link.
- [ ] Deferred props + skeletons for heavy sections.

**DoD (+):** Pest v4 browser tests — submit → status → completed Run renders overview + diagrams with no JS console errors; dashboard exposes only the User's data.

---

### M12 — End-to-end hardening & parity `[ ]`

- [ ] Drive the full pipeline on a real public repo via the queue worker; verify each stage.
- [ ] Error/empty/in-progress states across the UI; failed-Run recovery (rerun).
- [ ] Performance pass on whole-program resolution for a large repo (it's heavy by design — ADR-0004/0006).
- [ ] Confirm Known Gaps surfacing is honest end-to-end (unresolved calls, unsupported framework, parse gaps).

**DoD (+):** an end-to-end feature/browser test over a committed fixture repo covering ingest → report; all gates green.

---

## Milestone tracker

- [ ] **M0** Foundations
- [ ] **M1** Authentication
- [ ] **M2** Domain persistence
- [ ] **M3** Repository Library & ingestion skeleton
- [ ] **M4** Parsing & Symbol extraction
- [ ] **M5** Resolution engine & Call Graph
- [ ] **M6** Framework extraction
- [ ] **M7** Metrics
- [ ] **M8** Diagram generation
- [ ] **M9** Onboarding report
- [ ] **M10** Run comparison
- [ ] **M11** Analysis dashboard
- [ ] **M12** End-to-end hardening & parity
