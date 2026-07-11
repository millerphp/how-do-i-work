# Domain Model

The core entities of **how do i work** and how they relate. Terms are defined in
[`../GLOSSARY.md`](../GLOSSARY.md) — use them verbatim.

## Entities

### User
An authenticated person using the app. Authentication is handled by Laravel Fortify
(see ADR-0002).

- `name`, `email`, `password` (standard Fortify user).
- Has many **Repositories** (their **Repository Library**).
- All Repositories, Analysis Runs, and Reports are scoped to the User who owns them.

### Repository
A GitHub-hosted PHP codebase a User has submitted for analysis. A User's set of
Repositories is their **Repository Library** — the app's memory of what they've
analyzed before.

- `user_id` — the owner.
- `url` — the GitHub repository URL.
- `default_ref` — the ref submitted by the user (branch/tag/SHA).
- `first_accessed_at`, `last_accessed_at` — for library ordering/recency.
- Unique per `(user_id, url)` — revisiting the same repo reuses the Library entry.
- Has many **Analysis Runs** (one per rerun).

### Analysis Run
One pass of the pipeline over a Repository at a pinned commit. Rerunning a Repository
creates a **new** Analysis Run so history is preserved and Runs can be compared.

- `repository_id`
- `ref` — the requested ref.
- `commit_sha` — the exact commit that was read.
- `status` — one of: `queued`, `reading`, `mapping`, `diagramming`, `complete`, `failed`.
- `started_at`, `finished_at`, `error` (nullable).
- Owns one **Code Map**, a set of **Metrics**, a set of **Diagrams**, and one **Onboarding Report**.

### Source File
A `.php` file read during an Analysis Run.

- `analysis_run_id`, `path`, `byte_size`, `line_count`.

### Symbol
Any named construct extracted from source. Modeled as one concept with a `kind`.

- `analysis_run_id`, `source_file_id`
- `kind` — `class` | `interface` | `trait` | `enum` | `method` | `function` | `property`
- `name`, `namespace`, `fully_qualified_name`
- `visibility` (nullable — `public` | `protected` | `private`)
- `parent_symbol_id` (nullable — the owning type for a Method/Property)
- Type relationships for class-like Symbols: `extends`, `implements[]`, `uses_traits[]`.

### Call Edge
A directed "caller invokes callee" relationship resolved statically (ADR-0004).

- `analysis_run_id`, `caller_symbol_id`, `callee_symbol_id` (nullable when `unresolved`/`external`)
- `resolution` — `direct` | `inferred` | `polymorphic` | `unresolved` | `external`
- `call_site` — file + line (retained especially for `unresolved`, so the residue is
  enumerated, never silently dropped).
- The full set forms the **Call Graph**.

### Endpoint
An HTTP route exposed by the Repository.

- `analysis_run_id`, `http_method`, `uri`, `handler_symbol_id` (nullable for closures), `middleware[]`.

### Model
A data model discovered in the Repository.

- `analysis_run_id`, `symbol_id` (the backing class), `attributes[]`
- Relationships to other Models: `relationships[]` (name, type, related model).

### Metric
A summary measurement over the Code Map.

- `analysis_run_id`, `key`, `value` (e.g. `classes` → 42, `methods` → 310, `loc` → 18024).

### Diagram
A visual rendering of part of the Code Map, stored as **Mermaid** source (ADR-0003).
The frontend renders it in-browser; the same source embeds in the Onboarding Report.

- `analysis_run_id`, `type` (`class` | `call-graph` | `model` | `route-map`), `source` (Mermaid markup).

### Onboarding Report
The downloadable Markdown briefing compiled from an Analysis Run.

- `analysis_run_id`, `markdown`, `generated_at`.

### Run Comparison
The computed difference between two Analysis Runs of the **same** Repository — the
"what changed since last time". Typically the latest Run vs. the previous one, but any
two complete Runs of that Repository may be compared.

- `base_run_id`, `head_run_id` (both belong to the same Repository).
- `symbol_changes` — Symbols added / removed / changed.
- `endpoint_changes`, `model_changes` — added / removed / changed.
- `metric_deltas` — per-key change in Metrics (e.g. `classes` +3, `methods` −12).

## Relationships (at a glance)

```
User 1───* Repository 1───* AnalysisRun 1───* SourceFile
                                    │ 1───* Symbol *───* Symbol   (Call Edge: caller → callee)
                                    │ 1───* Endpoint ──? Symbol    (handler)
                                    │ 1───* Model ────1 Symbol     (backing class)
                                    │ 1───* Metric
                                    │ 1───* Diagram
                                    │ 1───1 OnboardingReport
                                    │
Run Comparison  base ──┘ head ──┘   (two AnalysisRuns of one Repository)
```

> This is a working draft. Refine entity fields and relationships as the feature
> specs in `/spec/features/` are written; keep this document and the glossary in sync.
