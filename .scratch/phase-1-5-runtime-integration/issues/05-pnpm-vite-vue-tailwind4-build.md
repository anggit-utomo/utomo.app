# 05 — `pnpm` + Vite + Vue 3 + Tailwind CSS 4 Asset Build

Status: resolved
Blocked by: 04

## Goal

Configure `pnpm` at `utomo.app/` root with `package.json`, `vite.config.ts`, Vue 3, Inertia client, Tailwind CSS 4, and Vega Design System (`app/ui/resources/`).

## Acceptance Criteria

- `pnpm install && pnpm build` compiles clean production assets into `public/build/` with zero errors.
- No `node_modules/` or build cache committed unexpectedly (check `.gitignore`).
- Inertia renders `Auth/Login` and `Dashboard` with Vega CSS tokens applied.

## Comments

### 2026-12-25 — Built cleanly (`891ms`)
- Added `package.json`, `pnpm-workspace.yaml`, `vite.config.ts`, `tsconfig.json`, and `app/ui/resources/js/app.ts` (`@inertiajs/vue3` + Vue 3 + Tailwind CSS 4 + Vega CSS).
- `pnpm build` produced:
  - `public/build/.vite/manifest.json` (`0.21 kB`)
  - `public/build/assets/app-DS0lymB-.css` (`11.49 kB`)
  - `public/build/assets/app-Cj-8PlV2.js` (`300.35 kB`)
- Verified `node_modules/` and `public/build/` remain excluded via `.gitignore`.
- Note: `pnpm-lock.yaml` is committed; `esbuild` build-script approval prompt in pnpm v11 did not block `vite build` (already prebuilt binary).
