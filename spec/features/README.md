# Feature Specs

One spec per feature, mirroring the pipeline in `CLAUDE.md`. Each spec, once written,
states: the behavior, its inputs/outputs, the domain entities it reads or writes, the
glossary terms it uses, edge cases and known gaps, and how it is tested.

| Spec file | Covers | Group |
| --- | --- | --- |
| `authentication.md` | Login, registration, and logout via Fortify; scoping all data to the User | Account |
| `repository-library.md` | The User's remembered set of Repositories — listing, recency, revisiting | Account |
| `repository-ingestion.md` | Submitting a Repository + Ref, fetching source, pinning a commit SHA, creating an Analysis Run | Ingest |
| `static-code-analysis.md` | Parsing Source Files to ASTs and extracting Symbols (classes, methods, functions, properties) | Read + Map |
| `call-graph.md` | Extracting Call Edges and assembling the Call Graph | Map |
| `endpoint-mapping.md` | Discovering Endpoints (HTTP method, URI, handler, middleware) | Map |
| `model-mapping.md` | Discovering Models, their attributes and relationships | Map |
| `metrics-summary.md` | Computing Metrics over the Code Map | Map |
| `diagram-generation.md` | Producing Mermaid Diagrams (class, call-graph, model, route-map) from the Code Map | Diagram |
| `diagram-viewer.md` | Rendering Diagrams in-browser (Vue + Mermaid): view, pan/zoom, copy Mermaid source | Diagram |
| `onboarding-report.md` | Compiling and exporting the downloadable Markdown Onboarding Report | Export |
| `run-comparison.md` | Rerunning a Repository and diffing two Analysis Runs to see what changed | Compare |
| `analysis-dashboard.md` | The Vue UI for submitting repos, watching Run status, and browsing the Code Map | UI |

Write these in dependency order (top-down): Account first, then the pipeline
(ingestion → analysis → map extractors → diagrams → report), then comparison and the
dashboard that ties it together.
