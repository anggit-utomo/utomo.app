# 07 — `AppLayout.vue` (Clean Top Menu), `/databases/{id}/studio` & `CodeMirror 6`

**Labels:** `ready-for-agent`  
**Depends on:** `02`, `03`, `04`, `05`, `06`

## Goal
Build the clean Vega top-menu shell and unified Database Studio UI with `CodeMirror 6`.

## Scope
- Install `CodeMirror 6` (`codemirror`, `@codemirror/lang-sql`, `@codemirror/state`, `@codemirror/view`) in `package.json`.
- Create `app/ui/resources/js/Layouts/AppLayout.vue`:
  - **Clean top menu (no sidebar)** with `max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8`.
  - Left: `utomo.app` brand + `Dashboard`, `Databases`, `Activity`.
  - Context (on Studio pages): database name + status badge + `gen`.
  - Right: plan badge (`Free` / `Pro · Founding 50`) + `Logout`.
  - Strictly preserve `app/ui/resources/css/vega.css` tokens (`--vega-ground`, `--vega-surface`, `--vega-border`, `--vega-ink`, `--vega-muted`, `--vega-radius: 10px`, `--vega-weight: 400`, high-contrast `:focus-visible`).
- Refactor `Dashboard.vue` to use `AppLayout.vue` and add `Open Studio` button on `ready` databases.
- Add Studio Inertia route & API endpoints (`/databases/{id}/studio` + explorer/schema/data/sql/insights endpoints) with CSRF & auth middleware.
- Build `Studio.vue` with 5 tabs (`Explorer`, `Schema`, `Data`, `SQL` using `CodeMirror 6`, `Insights`) including explicit `read_only` / `read_write` toggle + confirmation modal for write mode and `RESTRICT` / dependency preview dialog.

## Acceptance Criteria
- `npm run build` succeeds with zero TypeScript/Vite errors.
- `php vendor/bin/marko discovery:cache` and `tests/Feature/ContainerBindingsTest.php` pass cleanly.
- Clean visual consistency with Vega tokens (`vega.css`) and WCAG 2.2 AA contrast.
