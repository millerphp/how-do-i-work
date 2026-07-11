# Feature: Diagram Viewer (in-browser)

**Group:** Diagram · **Status:** Draft · **Governs:** rendering Diagrams visually in
the browser (Vue + Mermaid).

## Summary

Diagrams must be **seen in the browser**, not just downloaded. The Diagram Viewer is a
Vue surface that takes a Diagram's Mermaid source and renders it client-side into an
interactive diagram, with the raw Mermaid available to copy (ADR-0003).

## Behavior

1. **Render** — given a `Diagram`'s Mermaid `source`, render it to a visual diagram
   client-side (Mermaid runs in the browser; no server-side image rendering).
2. **Switch types** — the User can switch between the Run's diagram types (class,
   call-graph, model, route-map).
3. **Interact** — support at least pan and zoom for large diagrams; fit-to-view reset.
4. **Copy source** — expose the raw Mermaid text for the current diagram to copy
   (parity with what the report embeds).
5. **Render failure** — if Mermaid fails to parse/render, show a clear error and fall
   back to the raw source, never a blank pane.

## Inputs / Outputs

- **In:** the selected `Diagram` (type + Mermaid source) for a Run, delivered via
  Inertia props.
- **Out:** a rendered, interactive diagram in the browser + copyable source.

## Domain Entities

- **Reads:** `Diagram`.
- **Writes:** none.

## Frontend Notes

- Vue single-root components; follow the `inertia-vue-development` skill.
- Mermaid rendering is client-side; components/assets must be self-contained and
  bundled via Vite (`npm run build` / `npm run dev`).
- Keep the render step isolated (a dedicated component/composable) so a Mermaid
  failure can't take down the surrounding dashboard.

## Edge Cases & Known Gaps

- Very large diagrams may render slowly — pair with the generation-side scoping/caps
  (`diagram-generation.md`); consider lazy rendering per tab.
- Theme (light/dark) should be respected by the rendered diagram.

## Testing

> Decision: **feature-tests-only** — no Pest browser/Playwright plugin. Client-side
> Mermaid rendering is validated by hand/at M12, not in an automated browser test.

- Feature: the correct Mermaid source (per `Diagram`) is passed to the page as an
  Inertia prop, for each diagram type.
- `npm run types:check` + `npm run build` cover the Vue component compiling.

## Related

- ADR-0003
- `diagram-generation.md`, `analysis-dashboard.md`
