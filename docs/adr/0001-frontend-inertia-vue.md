# Use `marko/inertia-vue`, `shadcn-vue` + Vega Design System, and CodeMirror 6

We use `marko/inertia-vue` (Vue 3 via Inertia + Vite) with `shadcn-vue` styled by adapting the **Vega Design System** (`shadcn-vega-faiz`, Tailwind CSS 4: soft-grey ground, white raised surfaces, single black primary action, single type weight). For Database Studio `H04` (SQL Workspace), we use **CodeMirror 6** for a lighter, modular PostgreSQL editing experience.

## Consequences

- Vega's source components target React 19, so its CSS tokens (`src/index.css`), visual rules (`DESIGN.md`), shadows, and motion values are adapted to Vue 3 `shadcn-vue` components.
- Stock `shadcn-vue` styling must be overridden with Vega tokens rather than left with defaults.
