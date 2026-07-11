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

A step is done only when all of these pass locally (use the project's own scripts):

- `composer lint` — apply Pint formatting (verify with `composer lint:check`); nothing outstanding.
- `composer types:check` — PHPStan/Larastan clean, 0 errors (see `phpstan.neon`).
- `php artisan test --compact` — all Pest tests green, **including new/updated tests
  for the code the step introduces** (test enforcement is non-negotiable — CLAUDE.md).
- For any frontend change: `npm run lint:check`, `npm run format:check`,
  `npm run types:check`, and `npm run build` all pass.
- Full gate, mirrors CI: `composer ci:check` (runs the JS checks + `composer test`).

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

### M0 — Foundations `[x]`

Baseline app is healthy and the quality gates run.

- [x] Confirm the app boots (Inertia + Vue) and the DoD toolchain runs green on a clean checkout.
- [x] Green baseline test suite present (starter-kit `tests/`, 39 passing).
- [x] Local run command documented: `composer run dev` (see `composer.json` scripts) — no deps added.

**DoD:** all gates green on `main` with zero app features yet. ✅ Pint clean · PHPStan 0 errors · Pest 39/39 · `npm run build` OK · migrations ran (PHP 8.5, SQLite).

---

### M1 — Authentication `[x]`
**Specs:** `features/authentication.md` · **ADR-0002**

- [x] Fortify login / registration (open self-service, OQ-10) / logout — pre-scaffolded by the starter kit.
- [x] Inertia + Vue auth pages — present under `resources/js/pages/auth/`.
- [x] Guard all app routes; redirect guests to login — audited; only `home` + passkey discovery are public.
- [x] Owner-scoping convention: `App\Concerns\BelongsToUser` (`user()` + `ownedBy` scope) + abstract `App\Policies\OwnedResourcePolicy` (owner-only, 403 for non-owners). M2 models `use` the trait; policies `extend` the base (auto-discovered).

**DoD (+):** feature tests — guests redirected (`DashboardTest`); register/login/logout (`Auth/*`); owner allowed / non-owner 403 + scope filtering (`OwnerScopingTest`). ✅ Pint clean · PHPStan 0 · Pest 43/43.

> **M2 note:** remove the `app/Concerns/BelongsToUser.php` entry from `phpstan.neon`
> `excludePaths` once an M2 model `use`s the trait (kills the `trait.unused` false positive).

---

### M2 — Domain persistence `[x]`
**Specs:** `domain/domain-model.md` · **GLOSSARY.md**

- [x] Migrations + models for all 10 entities (domain "Model" → PHP `AnalyzedModel`, table `analyzed_models`). `RunComparison` computed — no table.
- [x] Fields/enums per domain model — 5 PHP enums in `app/Enums/` (SQLite string-cast): `AnalysisRunStatus`, `SymbolKind`, `ResolutionKind`, `DiagramType`, `Visibility`. Lists as `json`. `CallEdge.resolution` + `call_site_path/line`; Symbol self-FK `parent_symbol_id`.
- [x] Ownership: `Repository` `use`s `BelongsToUser` + `RepositoryPolicy`; `AnalysisRunPolicy` resolves through the repository; deeper entities guarded via their owned Run. Temporary `phpstan.neon` trait exclusion removed.
- [x] Factories with states for every model (`AnalysisRun::complete/failed`, `CallEdge::unresolved`, per-kind Symbol, …).
- [x] Glossary terms verbatim (domain "Model" kept in docblocks; `AnalyzedModel` only as the PHP identifier).

**DoD (+):** `DomainModelTest` (persistence, enum/json round-trips, relationships, cascade, unique) + `DomainOwnershipTest`. ✅ Pint clean · PHPStan 0 · Pest 70/70 · `migrate:fresh` applies in FK order.

> **Watch-item:** `AnalyzedModel.attributes` column shadows Eloquent's internal `$attributes`; external reads resolve via the magic accessor (cast to array). Verify when M6/M9 code reads it.

---

### M3 — Repository Library & ingestion skeleton `[x]`
**Specs:** `features/repository-ingestion.md`, `features/repository-library.md`,
`interfaces/source-fetcher.md` · **ADR-0006** · OQ-3/7/9

- [x] `SourceFetcher` (`App\Contracts`) + `FetchedSource` VO + `SourceFetchException`; `GitSourceFetcher` (shallow single-branch clone, array-form Process = no shell injection, host locked to github.com, no deps/exec — ADR-0001) + `FakeSourceFetcher` (tests). Bound in `AppServiceProvider`.
- [x] `StoreRepositoryRequest` (GitHub URL regex + optional ref) + `RepositoryController` upserts `Repository` per `(user_id, url)`, bumps `last_accessed_at`, creates `queued` Run, dispatches job.
- [x] `ProcessAnalysisRun` (ShouldQueue, carries `userId`): → `reading`, fetch, pin `commit_sha`; `SourceFetchException` → `failed` + error. Checkout at `storage/app/private/source-fetches/{uuid}` for M4.
- [x] Commit cache (OQ-7) implemented (see watch-item).
- [x] `Library.vue`: recency-ordered list w/ status badges + empty state + submit form (Wayfinder). Post-login home repointed to `library`.

**DoD (+):** feature tests w/ fake fetcher — submit→queued run+dispatch; job pins SHA→reading; throw→failed; resubmit reuses repo; cache reuse; per-user isolation + empty state. ✅ Pint · PHPStan 0 · Pest 81/81 · build OK.

> **Watch-items:**
> - ~~Cache short-circuit produces an empty complete Run~~ — **RESOLVED in M9**: the short-circuit was removed; same-commit resubmits recompute deterministically (never an empty complete Run).
> - **Browser tests: decided OUT** — M11 uses Inertia feature tests only, no Playwright plugin.

---

### M4 — Parsing & Symbol extraction `[x]`
**Specs:** `features/static-code-analysis.md`, `interfaces/php-ast-parser.md` ·
**ADR-0005**, **ADR-0001**

- [x] `PhpAstParser` (`App\Contracts`) + `NikicPhpAstParser` (nikic/php-parser ^5.8, user-approved). Parse-only, NameResolver→FQN, syntax errors → `ParseGap`s (never fatal). Bound in `AppServiceProvider`.
- [x] `StaticAnalyzer` enumerates `.php` via Symfony Finder (no size cap; VCS/symlinks skipped), records `SourceFile` (rel path/size/lines).
- [x] `SymbolExtractor` → all 7 kinds incl. constructor-promoted properties; namespace/FQN/visibility/parent + `extends`/`implements`/`uses_traits`. Persisted parent-first so `parent_symbol_id` wires up.
- [x] Whole-program `SymbolTable` (FQN lookup, transitive `implementorsOf`, `memberOf` through traits/parents/interfaces w/ cycle guard) + `TypeIndex` (declared + PHPDoc types) — built in one parse pass, held in memory in `StaticAnalysisResult`.
- [x] Parse gaps recorded (in-memory; M9 surfaces as Known Gaps).

**DoD (+):** unit tests (`PhpAstParserTest`, `SymbolExtractionTest`, `SymbolTableTest`) + `StaticAnalysisTest` (persistence, gap-doesn't-abort, job→`mapping`). ✅ Pint · PHPStan 0 · Pest 96/96.

> **M5 handoff:** `StaticAnalyzer::analyze()` returns `StaticAnalysisResult{symbolTable, typeIndex, gaps}`; each `ExtractedSymbol` carries its AST `Node`, so M5 resolves & M6 extracts from method bodies **without reparsing**. Notes: interface-extends recorded under `implements[]`; anonymous classes skipped (no FQN); gaps not persisted (one job pass carries them to M9).

---

### M5 — Resolution engine & Call Graph `[x]`
**Specs:** `features/call-graph.md`, `interfaces/resolution-engine.md` ·
**ADR-0004** (under **ADR-0001**)

- [x] `TypeInference` (`$this`/params/props/PHPDoc/`new`/`self`/`static`/`parent`/return types + local assignment flow) + `CallResolver`, built over the per-Run `SymbolTable`/`TypeIndex` (two-pass: index, then resolve — not container-injected).
- [x] `CallGraphBuilder` + `CallSiteVisitor` resolve call sites → `CallEdge`s tagged `direct`/`inferred`/`polymorphic`/`external`/`unresolved`; caller/callee mapped to persisted Symbol ids; nullsafe + namespaced-function fallback handled.
- [x] Interface/abstract receivers fan out to all in-source implementers (`polymorphic`).
- [x] Every `unresolved` call (dynamic name/class, `call_user_func`) records its call site with null callee — no fabricated edges. Self-recursion → self-edge.
- [x] Job runs the stage on the same in-memory `$analysis` (no reparse); Run rests at `mapping`.

**DoD (+):** `CallResolverTest` (8 cases: direct/inferred/polymorphic-fanout/unresolved/external/self-recursion/new-vs-assigned/free-fn) + `CallGraphTest` (persistence, id mapping, job integration). ✅ Pint · PHPStan 0 · Pest 111/111.

> **Coverage honesty (ADR-0004):** resolution is as dense as the source's types allow — typed/PHPDoc'd code resolves richly; untyped receivers degrade to a fully-enumerated `unresolved`/`external` residue (never dropped). Assignment flow is best-effort last-write (no branch merging).

---

### M6 — Framework extraction (endpoints & models) `[x]`
**Specs:** `features/endpoint-mapping.md`, `features/model-mapping.md`,
`interfaces/framework-extraction.md` · **ADR-0007**

- [x] `Framework` enum + `FrameworkSet`/`ExtractionContext` VOs; `LaravelFrameworkDetector` (composer.json/`artisan`/`Illuminate\` base — read-only) + `FrameworkExtractor` registry.
- [x] `LaravelEndpointExtractor` — verb/match/any, resource/apiResource (only/except), groups/prefix/middleware, controller groups; array/string/invokable/method-only handlers linked to Symbols; closures → null handler. Route-file ASTs retained by extending `StaticAnalyzer`/`StaticAnalysisResult` (no reparse).
- [x] `LaravelModelExtractor` — Eloquent detection via extends-chain (abstract bases skipped); attributes from `$fillable`/`$casts`/`@property`; relationships (`hasMany`/`belongsTo`/`belongsToMany`/`hasOne`/`morph*`) with targets.
- [x] "No supported framework" → `StaticAnalysisResult::$notes` (surfaced in M9 Known Gaps).
- [x] Wired into the job after the Call Graph, on the same `$analysis`; Run rests at `mapping`. **M2 watch-item resolved:** `AnalyzedModel.attributes` write/read round-trip asserted.

**DoD (+):** 11 tests across `FrameworkExtraction`/`LaravelEndpointExtraction`/`LaravelModelExtraction` incl. job integration. ✅ Pint · PHPStan 0 · Pest 131/131. Spec updated: `FrameworkDetector::detect(sourcePath, SymbolTable)`. Note: target `$table` read but not persisted (no column).

---

### M7 — Metrics `[x]`
**Specs:** `features/metrics-summary.md`

- [x] `MetricsCalculator::calculate($run)` computes the 16-key set (source_files, loc, per-kind symbol counts, methods/functions, endpoints, models, call_edges + `calls_direct/inferred/polymorphic/external/unresolved`) purely from persisted rows. Idempotent (delete+insert in a transaction).
- [x] `MetricKey` enum = single source of truth (no magic strings); `forSymbolKind`/`forResolutionKind` mappings so the breakdown sums to `call_edges`. Empty run → all zeros.
- [x] Wired into the job's `mapping` stage (orchestrator, not the agent).

**DoD (+):** `MetricsCalculatorTest` (5) — counts, breakdown sums, empty→zeros, idempotent re-run. ✅ Pint · PHPStan 0 · Pest 144/144. Built in Wave 2 parallel with M8.

---

### M8 — Diagram generation `[x]`
**Specs:** `features/diagram-generation.md`, `interfaces/diagram-format.md` · **ADR-0003**

- [x] `DiagramGenerator::generate($run)` + 4 sub-generators: `class` (classDiagram), `call-graph` (flowchart), `model` (erDiagram), `route-map` (flowchart). Reads persisted rows; idempotent (`updateOrCreate` by type).
- [x] `Mermaid` label-escaping + `MermaidNodeIds` (node ids are `n1,n2…`, never raw FQNs) so output always parses; empty map → valid placeholder.
- [x] Call-graph caps at 150 edges → `truncated=true` + `omitted_note`; `unresolved`/`external` routed to distinct terminal nodes (never dropped). New migration added `truncated`/`omitted_note` to `diagrams`.
- [x] Run advances `mapping → diagramming` (orchestrator wired the stage). **`complete` is set by M9** (report).

**DoD (+):** `DiagramGenerationTest` (8) — valid Mermaid per type, escaping, cap→omission note, empty→placeholder. ✅ Pint · PHPStan 0 · Pest 144/144. Built in Wave 2 parallel with M7.

> **Pipeline status flow now:** `queued → reading → mapping → diagramming` (job integration test asserts 16 metrics + 4 diagrams persisted end-to-end). M9 adds the report and the final `complete`.

---

### M9 — Onboarding report `[x]`
**Specs:** `features/onboarding-report.md`, `interfaces/report-format.md` ·
**ADR-0001/0003**

- [x] `ReportGenerator::generate($run, $analysis)` compiles Markdown in the fixed section order (Overview, At a glance, Architecture, Endpoints, Models, Call Graph, Known Gaps); diagrams embed verbatim from persisted `Diagram.source` as ```mermaid fences (single source of truth). Idempotent (`hasOne` updateOrCreate); deterministic ordering.
- [x] Mandatory **Known Gaps** — parse gaps + framework notes (from in-memory `$analysis`) + enumerated `unresolved` calls (file:line + caller) + ADR-0001 limits statement; each subsection says "None." explicitly when empty.
- [x] `GET runs/{run}/report` (`runs.report`) → owner-scoped (`AnalysisRunPolicy`, 403 non-owner, 404 no-report) `.md` download.
- [x] Wired into the job: after diagrams → report → **`status = complete` + `finished_at`**. Pipeline now reaches `complete`. **M3 cache watch-item resolved** (empty-complete short-circuit removed; deterministic recompute).

**DoD (+):** `OnboardingReportTest` (9) — sections, metrics, mermaid fences, Known Gaps entries, empty-run, idempotency, owner download `.md`, non-owner 403, 404. Updated 4 job tests to expect final `complete`. ✅ Pint · PHPStan 0 · Pest 153/153.

---

### M10 — Run comparison `[x]`  (diff engine in Wave 1; comparison UI + rerun landed in M11)
**Specs:** `features/run-comparison.md` · OQ-11

- [x] `RunComparator::compare(base, head): RunComparison` (computed DTO, no table) — `RunComparison` + generic `RunComparisonChangeSet`/`RunComparisonChange` VOs.
- [x] Diff: symbols (by FQN), endpoints (by method+uri; handler compared by FQN), models (by backing-class FQN), metric deltas (signed head−base). Different-Repository pair throws.
- [x] Matching by natural keys (per-Run ids aren't stable); renames read as remove+add (documented).
- [ ] **Deferred to M11:** rerun action already exists (M3 submit creates Runs); the pair-selection UI + complete-only guard + presentation are dashboard work.

**DoD (+):** `RunComparatorTest` (9) — added/removed/changed per dimension, metric deltas, identical→empty, different-repo throws. ✅ Pint · PHPStan 0 · Pest 131/131 (combined w/ M6).

> **Note:** built in Wave 1 parallel with M6 (disjoint files). Ticked `[~]` not `[x]` — the diff *engine* is complete; the UI wiring lands in M11.

---

### M11 — Analysis dashboard (Vue) `[x]`
**Specs:** `features/analysis-dashboard.md`, `features/diagram-viewer.md`,
`interfaces/analysis-api.md` · **ADR-0002/0003/0006**

- [x] `RunController@show`/`@comparison` + routes `runs.show`, `runs.comparison`, `repositories.runs.store` (rerun); props per `analysis-api.md`; Wayfinder regenerated. Submit now redirects to `runs.show`; Library rows link to the run.
- [x] Rerun form; live status via `usePoll(2500, {only:['run']})` while non-terminal, stops on `complete`/`failed` (one reload on complete to fetch deferred props); failed run shows error + rerun.
- [x] Browse the Code Map: symbols (search + paginate, in-place `router.reload`), endpoints, models, metrics.
- [x] **`DiagramViewer.vue`** — `mermaid.render()` client-side (`securityLevel: strict`, theme-aware), type switch, zoom/pan/fit, copy source, try/catch → raw-source fallback (never blank).
- [x] Comparison view (`Comparison.vue`) — any-two-complete-Runs picker + metric deltas + added/removed/changed per dimension; report `.md` download button.
- [x] Heavy props (`run.symbols`, `run.diagrams`) = Inertia deferred props (registered only when complete) with `<Skeleton>` fallbacks. Dep added: **`mermaid`** (approved) — only new dep.

**DoD (+):** `RunDashboardTest` (6) + `RunComparisonUiTest` (5), Inertia feature-test assertions (no browser plugin). ✅ Pint · PHPStan 0 · Pest 164/164 · JS lint/format/types · `npm run build` · `composer ci:check` all green.

---

### M12 — End-to-end hardening & parity `[ ]`

- [ ] Drive the full pipeline on a real public repo via the queue worker; verify each stage.
- [ ] Error/empty/in-progress states across the UI; failed-Run recovery (rerun).
- [ ] Performance pass on whole-program resolution for a large repo (it's heavy by design — ADR-0004/0006).
- [ ] Confirm Known Gaps surfacing is honest end-to-end (unresolved calls, unsupported framework, parse gaps).

**DoD (+):** an end-to-end feature/browser test over a committed fixture repo covering ingest → report; all gates green.

---

## Milestone tracker

- [x] **M0** Foundations
- [x] **M1** Authentication
- [x] **M2** Domain persistence
- [x] **M3** Repository Library & ingestion skeleton
- [x] **M4** Parsing & Symbol extraction
- [x] **M5** Resolution engine & Call Graph
- [x] **M6** Framework extraction
- [x] **M7** Metrics
- [x] **M8** Diagram generation
- [x] **M9** Onboarding report
- [x] **M10** Run comparison
- [x] **M11** Analysis dashboard
- [ ] **M12** End-to-end hardening & parity
