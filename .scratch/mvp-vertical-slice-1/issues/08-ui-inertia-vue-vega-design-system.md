# 08 — `app/ui` (`marko/inertia-vue` + `shadcn-vue` + Vega Design System)

Status: ready-for-agent
Blocked by: 03, 04, 05, 06, 07

## Goal

Scaffold `app/ui` using Vue 3 + Inertia + Tailwind CSS 4 + `shadcn-vue` adapted with the **Vega Design System** (`shadcn-vega-faiz` tokens & rules), covering auth (with disabled `Coming Soon` GitHub & Google buttons), dashboard, Founding 50 banner, DB provisioning, one-time credential reveal, truthful status badges (`pending`, `outcome_unknown`, `revocation_verified`, `activated`), and redacted audit view.

## Acceptance Criteria

- Vega tokens (soft-grey ground, white raised surfaces, single black primary action, single type weight) applied consistently.
- GitHub and Google login buttons visible, disabled, and labeled `Coming Soon`.
- One-time password reveal never re-displays plaintext after dismissal.
- Keyboard navigation and `WCAG 2.2 AA` contrast verified on core screens.
