# 05 — `pnpm` + Vite + Vue 3 + Tailwind CSS 4 Asset Build

Status: ready-for-agent
Blocked by: 04

## Goal

Configure `pnpm` at `utomo.app/` root with `package.json`, `vite.config.ts`, Vue 3, Inertia client, Tailwind CSS 4, and Vega Design System (`app/ui/resources/`).

## Acceptance Criteria

- `pnpm install && pnpm build` compiles clean production assets into `public/build/` with zero errors.
- No `node_modules/` or build cache committed unexpectedly (check `.gitignore`).
- Inertia renders `Auth/Login` and `Dashboard` with Vega CSS tokens applied.
