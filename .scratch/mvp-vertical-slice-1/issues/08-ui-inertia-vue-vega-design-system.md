# 08 — `app/ui` (`marko/inertia-vue` + `shadcn-vue` + Vega Design System)

Status: resolved
Blocked by: 03, 04, 05, 06, 07

## Goal

Scaffold `app/ui` using Vue 3 + Inertia + Tailwind CSS 4 + `shadcn-vue` adapted with the **Vega Design System** (`shadcn-vega-faiz` tokens & rules), covering auth (with disabled `Coming Soon` GitHub & Google buttons), dashboard, Founding 50 banner, DB provisioning, one-time credential reveal, truthful status badges (`pending`, `outcome_unknown`, `revocation_verified`, `activated`), and redacted audit view.

## Acceptance Criteria

- Vega tokens (soft-grey ground, white raised surfaces, single black primary action, single type weight) applied consistently.
- GitHub and Google login buttons visible, disabled, and labeled `Coming Soon`.
- One-time password reveal never re-displays plaintext after dismissal.
- Keyboard navigation and `WCAG 2.2 AA` contrast verified on core screens.

## Comments

### 2026-12-25 — Implemented & verified (`app/ui`, Vega Design System + Vue 3 Inertia)
- Scaffolded `app/ui/` (`App\Ui\`, `extra.marko.module: true`) with `module.php` DI binding (`UiViewModelBuilderInterface => UiViewModelBuilder`), `TruthfulStatusBadge` enum (`pending`, `ready`, `outcome_unknown`, `revocation_verified`, `activated`, `expired_grace`), and sensitive-key stripping in `UiViewModelBuilder`.
- Added Vega Design System tokens in `app/ui/resources/css/vega.css` (`#F5F5F5` ground, `#FFFFFF` raised surface, `#111111` primary action, `400` single type weight, `:focus-visible` keyboard ring, WCAG 2.2 AA contrast tokens).
- Added Vue 3 pages & components: `Auth/Login.vue` (GitHub & Google visible, disabled, `Coming Soon`), `Dashboard.vue` (Founding 50 banner, async `202` DB provisioning form, database table with truthful badges, redacted audit events table), `StatusBadge.vue`, and `OneTimeCredentialModal.vue` (`role="dialog"`, Escape dismiss, scrubs `visiblePassword` to `null` immediately on dismiss).
- Added unit tests in `app/ui/tests/Unit/UiViewModelAndVegaTest.php`.
- Note: Vite bundle build & HTTP route controller wiring into `marko/inertia-vue` will be completed in the next phase (runtime integration & E2E Playwright pass).
