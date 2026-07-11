# Interface Specs

Contracts for anything crossing a boundary: the injected pipeline seams (DIP), the
output formats, and the frontend/backend HTTP surface. Define interfaces before their
implementations.

| Spec | Contract | Consumed by |
| --- | --- | --- |
| `source-fetcher.md` | `SourceFetcher` — fetch source at a ref, pin the commit, never execute | Ingestion |
| `php-ast-parser.md` | `PhpAstParser` — parse source to AST, never execute | Static analysis |
| `resolution-engine.md` | `SymbolTable` / `TypeInference` / `CallResolver` — whole-program static resolution (ADR-0004) | Static analysis, call graph, endpoints, models |
| `framework-extraction.md` | `FrameworkDetector` + `EndpointExtractor` / `ModelExtractor` — pluggable per-framework extraction (ADR-0007) | Endpoint mapping, model mapping |
| `diagram-format.md` | The stored Mermaid Diagram shape + per-type mapping (ADR-0003) | Diagram generation, viewer, report |
| `report-format.md` | The Onboarding Report Markdown structure (ADR-0003) | Report export |
| `analysis-api.md` | Routes + Inertia prop shapes between Vue and the backend | Dashboard, library, ingestion, comparison, report |

The three pipeline seams are injected (Dependency Inversion) so implementations are
swappable and tests never touch the network or a real parser. All three carry the
**never-execute** invariant (ADR-0001).
