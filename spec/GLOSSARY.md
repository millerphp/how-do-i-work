# Glossary

Canonical terminology for **how do i work**. Use these terms verbatim in specs,
code, comments, variable names, and UI copy. If a term used in code is missing here,
add it before the PR merges. If code disagrees with the glossary, the code is wrong.

| Term | Definition |
| --- | --- |
| **User** | An authenticated person using the app. Authentication is handled by Laravel Fortify. All Repositories and their Analysis Runs are scoped to the User who owns them. |
| **Repository Library** | A User's remembered set of Repositories — every codebase they have analyzed, ordered by recency. The app's "memory" of prior access. |
| **Repository** | A GitHub-hosted PHP codebase submitted for analysis, identified by its URL and a **Ref**. Belongs to a User. |
| **Ref** | The specific point in a Repository's history that was analyzed — a branch, tag, or commit SHA. Every analysis pins an exact commit SHA. |
| **Analysis Run** | One complete pass of the pipeline over a Repository at a given Ref. Produces a Code Map, Diagrams, Metrics, and an Onboarding Report. Has a status (queued, reading, mapping, complete, failed). |
| **Rerun** | Starting a new Analysis Run for a Repository already in the Library. Prior Runs are kept, enabling comparison over time. |
| **Run Comparison** | The computed difference between two Analysis Runs of the same Repository — added / removed / changed Symbols, Endpoints, and Models, plus Metric deltas. Also called a **Run Diff**. |
| **Source File** | A single `.php` file read during an Analysis Run. We record its path, size, and line count. |
| **Read** | Parsing source into an AST to extract information. We **read** code; we never execute it. |
| **AST** | Abstract Syntax Tree — the parsed structural representation of a Source File that all extraction works from. |
| **Symbol** | Any named code construct extracted from source: a Class, Interface, Trait, Enum, Method, Function, or Property. |
| **Class / Interface / Trait / Enum** | PHP type declarations extracted as Symbols, including their namespace, visibility, and relationships (extends / implements / uses). |
| **Method / Function** | A callable Symbol. A Method belongs to a Class/Interface/Trait/Enum; a Function is free-standing. |
| **Symbol Table** | The repo-wide index of every Symbol (fully-qualified name, kind, inheritance, signatures) built before resolution, so a reference in one file resolves to a definition in any other. |
| **Type Index** | The index of declared and documented types (params, properties, returns, PHPDoc) used for type inference during resolution. |
| **Resolution** | Determining the concrete callee/handler/target a reference points to, statically, without executing code (ADR-0004). |
| **Resolution Kind** | How a Call Edge (or link) was resolved: `direct` (unambiguous), `inferred` (via type inference), `polymorphic` (interface/abstract fan-out to all in-source implementers), `unresolved` (genuinely runtime-only), or `external` (callee is vendor/framework code not in the source). |
| **Call Edge** | A directed relationship "caller Symbol invokes callee Symbol", resolved statically and tagged with a Resolution Kind. The set of Call Edges forms the **Call Graph**. |
| **Call Graph** | The directed graph of Call Edges across the Repository — the "what calls what". |
| **Endpoint** | An HTTP route exposed by the Repository: HTTP method, URI pattern, the controller action (or closure) that handles it, and its middleware. |
| **Model** | A data model discovered in the Repository (e.g. an Eloquent model), with its attributes and relationships to other Models. |
| **Code Map** | The full extracted structure of an Analysis Run: Symbols, Call Edges, Endpoints, and Models together. |
| **Metric** | A summary measurement over a Code Map (e.g. number of classes, number of methods, total lines of code, endpoint count). |
| **Diagram** | A visual rendering of part of the Code Map (class relationships, Call Graph, Model relationships, or route map), stored as **Mermaid** source. |
| **Mermaid** | The text-based diagram format we store and export. Renders in-browser via the client and as a code fence in Markdown (e.g. on GitHub). |
| **Diagram Viewer** | The in-browser (Vue) surface that renders a Diagram's Mermaid source visually and lets the User pan/zoom/inspect it. |
| **Onboarding Report** | The downloadable Markdown document compiled from an Analysis Run, written to orient a new engineer to the Repository. Diagrams are embedded as Mermaid code fences. |
