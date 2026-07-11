# ADR 0003 — Diagrams are Mermaid, rendered in-browser and embedded in Markdown

**Status:** Accepted

## Context

The product must show diagrams **in the browser** (the frontend is Vue) and also
include them in the **downloadable Markdown** Onboarding Report. We want one diagram
representation that serves both surfaces without re-authoring.

## Decision

- Diagrams are generated and stored as **Mermaid** source text.
- The Vue frontend renders that source **client-side** into visual diagrams (the
  **Diagram Viewer**), so no server-side image rendering is required.
- The Onboarding Report embeds each diagram as a Mermaid code fence, which renders on
  GitHub and other Markdown viewers and degrades to readable text everywhere else.

## Consequences

- **Enables:** a single source of truth per diagram for both the in-browser viewer
  and the exported report; diagrams that stay diff-able as text.
- **Constrains:** we are bound to what Mermaid can express (class, flow/graph, ER,
  and route/graph layouts). Very large graphs (e.g. a full Call Graph) may need
  scoping/filtering to render legibly — the diagram-generation and diagram-viewer
  specs must address this.

## Supersedes / Superseded by

None. Resolves OQ-2.
