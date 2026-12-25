---
version: 1.0.0
name: utomo.app Design System (Vega + shadcn-vue)
description: A tactile, quiet PostgreSQL DBaaS design system combining the Vega Design System with Vue 3, Tailwind CSS v4, and shadcn-vue (Reka UI).
reference: https://shadcn.faizintifada.com/DESIGN.md
colors:
  light:
    background: "#f9f9f9"
    foreground: "#202020"
    card: "#ffffff"
    card-foreground: "#202020"
    popover: "#ffffff"
    popover-foreground: "#202020"
    primary: "#202020"
    primary-foreground: "#fcfcfc"
    secondary: "#ffffff"
    secondary-foreground: "#202020"
    muted: "#f0f0f0"
    muted-foreground: "#646464"
    accent: "rgb(32 32 32 / 0.05)"
    accent-foreground: "#202020"
    destructive: "#ce2c31"
    border: "#d9d9d9"
    input: "#f0f0f0"
    ring: "#838383"
  dark:
    background: "#080808"
    foreground: "#eeeeee"
    card: "#191919"
    card-foreground: "#eeeeee"
    popover: "#191919"
    popover-foreground: "#eeeeee"
    primary: "#eeeeee"
    primary-foreground: "#111111"
    secondary: "#222222"
    secondary-foreground: "#eeeeee"
    muted: "#222222"
    muted-foreground: "#b4b4b4"
    accent: "rgb(238 238 238 / 0.06)"
    accent-foreground: "#eeeeee"
    destructive: "#ff9592"
    border: "#313131"
    input: "#222222"
    ring: "#7b7b7b"
  dark-raised:
    secondary: "#2a2a2a"
    muted: "#2a2a2a"
    input: "#2a2a2a"
  chart:
    "1": "oklch(0.809 0.105 251.813)"
    "2": "oklch(0.623 0.214 259.815)"
    "3": "oklch(0.546 0.245 262.881)"
    "4": "oklch(0.488 0.243 264.376)"
    "5": "oklch(0.424 0.199 265.638)"
typography:
  page-title:
    fontFamily: "Inter Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: 48px
    fontWeight: 500
    lineHeight: 1.08
    letterSpacing: -0.03em
  page-title-phone:
    fontFamily: "Inter Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: 36px
    fontWeight: 500
    lineHeight: 1.15
    letterSpacing: -0.03em
  section-title:
    fontFamily: "Inter Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: 24px
    fontWeight: 500
    lineHeight: 32px
    letterSpacing: -0.01em
  card-title:
    fontFamily: "Inter Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: 16px
    fontWeight: 500
    lineHeight: 24px
  body:
    fontFamily: "Inter Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: 13px
    fontWeight: 500
    lineHeight: 20px
  caption:
    fontFamily: "Inter Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: 11px
    fontWeight: 500
    lineHeight: 16px
    letterSpacing: 0.02em
  code:
    fontFamily: "Paper Mono Variable, ui-monospace, SFMono-Regular, Menlo, monospace"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 18px
rounded:
  sm: 4px
  md: 6px
  lg: 8px
  xl: 12px
  full: 9999px
spacing:
  unit: 4px
  label-to-field: 6px
  button-gap: 8px
  field-gap: 28px
  card-padding: 24px
  card-padding-sm: 16px
  dialog-padding: 20px
  column-form: 440px
  column-read: 800px
  column-app: 1440px
motion:
  hover:
    duration: 150ms
    timingFunction: "cubic-bezier(0.23, 1, 0.32, 1)"
  popup-enter:
    duration: 150ms
    timingFunction: "cubic-bezier(0.23, 1, 0.32, 1)"
  popup-exit:
    duration: 120ms
    timingFunction: "cubic-bezier(0.23, 1, 0.32, 1)"
  dialog-enter:
    duration: 240ms
    timingFunction: "cubic-bezier(0.23, 1, 0.32, 1)"
  dialog-exit:
    duration: 200ms
    timingFunction: "cubic-bezier(0.23, 1, 0.32, 1)"
---

# utomo.app Design System

Tactile, quiet UI for **utomo.app** (PostgreSQL Platform Core, Database Cloud, and Database Studio). Adapted from the [Vega Design System](https://shadcn.faizintifada.com/DESIGN.md) onto **Vue 3 + Inertia + Tailwind CSS v4 + `shadcn-vue` (Reka UI) + CodeMirror 6**.

> **Implementation status:** `app/ui/resources/css/vega.css` and `app/ui/resources/js/Components/ui/*` now port the full Vega tokens and component styles from `shadcn-vega-faiz/src` (`@custom-variant dark`, radius ladder, `13px`/`11px` type scale, `@utility` elevation recipes, `field-surface`, `link-underline`, `hit-area`, dark step-shift, `font-synthesis: none`, and `prefers-reduced-motion`). `@fontsource-variable/inter` (opsz) and `@fontsource-variable/paper-mono` are installed and bundled via Vite.

---

## 1. Visual Philosophy

- **Physical, quiet surfaces:** White raised cards sit on a soft grey ground, separated by a crisp fine ring and 1px drop shadow.
- **One black primary action per surface:** Tells the developer the next step without shouting. Secondary actions are white raised (`outline` / `secondary`), never grey-filled in light mode.
- **One font weight (`500`):** Hierarchy comes from size, spacing, and ink contrast (`foreground` vs `muted-foreground`)—never bold text, gradients, or decorative color.
- **Color is strictly for status and data series:** Never use color for emphasis or decoration.

---

## 2. Colors & Semantic Roles

Always use semantic tokens (`bg-background`, `bg-card`, `text-foreground`, `text-muted-foreground`, `border-border`)—never raw hex values or `gray-*` / `slate-*` classes. Dark mode swaps CSS variables under `.dark` on `<html>`, so neutral surfaces need no manual `dark:` overrides; status primitives (`Alert`, `Badge`) and `AlertDialogAction` pair light/dark status colors where needed to match upstream Vega.

| Role | Light | Dark | Usage |
| --- | --- | --- | --- |
| `background` | `#f9f9f9` | `#080808` | Page ground |
| `card` / `popover` | `#ffffff` | `#191919` | Raised & floating surfaces |
| `muted` | `#f0f0f0` | `#222222` | Sunk wells (tab tracks, code gutters) |
| `accent` | `rgb(32 32 32 / 0.05)` | `rgb(238 238 238 / 0.06)` | Hover fill on rows & ghost buttons |
| `foreground` | `#202020` | `#eeeeee` | Titles, values, labels |
| `muted-foreground` | `#646464` | `#b4b4b4` | Descriptions, hints, table cells (`>= 5.19:1` on light) |
| `primary` | `#202020` | `#eeeeee` | Single main action, checked controls |
| `secondary` | `#ffffff` | `#222222` | Raised white buttons (light); raised dark controls (dark) |
| `destructive` | `#ce2c31` | `#ff9592` | Error text, destructive button text, solid confirm inside `AlertDialog` |
| `border` | `#d9d9d9` | `#313131` | Hairlines (`0.5px` where supported) |
| `ring` | `#838383` | `#7b7b7b` | `2px` `:focus-visible` outline |

Inside raised surfaces (`.dark`), `secondary`, `muted`, and `input` step up to `#2a2a2a` (`dark-raised`).

### Status Colors (`Badge` & `Alert`)

| Status | Light fill / text | Dark fill / text | utomo.app Meaning |
| --- | --- | --- | --- |
| `success` | `green-50` / `green-700` | `green-950` / `green-300` | `ready`, `activated`, `backup_verified`, `restore_verified` |
| `warning` | `amber-50` / `amber-800` | `amber-950` / `amber-300` | `pending`, `provisioning`, `read_write` Studio mode, `stale` metric |
| `info` | `blue-50` / `blue-700` | `blue-950` / `blue-300` | `founding_50`, informational notices |
| `destructive` | `red-50` / `red-700` | `red-950` / `red-300` | `failed`, `revoked`, `deleted`, `denied` / error state |
| `neutral` | `muted` / `muted-foreground` | `muted` / `muted-foreground` | `suspended`, `absent`, `unknown` metric |

> **Truthful status rule:** Never render `0` or a green badge when an observation is `absent`, `stale`, `denied`, or `unknown`. Always display the explicit semantic state.

---

## 3. Typography

Single font weight everywhere: **Inter Variable `500` (`font-medium`)**. Monospace uses **Paper Mono Variable** (fallback `ui-monospace, SFMono-Regular, Menlo, monospace`).

| Style | Size / Line Height | Tracking | Class / Use |
| --- | --- | --- | --- |
| `page-title` | `48px / 1.08` (`36px` mobile) | `-0.03em` | Auth/hero titles (`text-balance`) |
| `section-title` | `24px / 32px` | `-0.01em` | Screen titles, section headings |
| `card-title` | `16px / 24px` | `0` | Card, dialog, and empty-state titles |
| `body` | `13px / 20px` | `0` | Body, buttons, fields, menus, tables (`text-sm` tuned to 13px) |
| `caption` | `11px / 16px` | `+0.02em` | Badges, hints, field errors, metadata (`text-xs` tuned to 11px) |
| `code` | `12px / 18px` | `0` | SQL Editor (`CodeMirror 6`), IDs, hashes, connection strings |

- Use `tabular-nums` for row counts, sizes, latencies, slot numbers, and generations.
- Use `text-balance` on titles and `text-pretty` on descriptions.

---

## 4. Layout & Navigation Shell (`AppLayout.vue`)

- **Clean top navigation bar — NO sidebar:**
  - Left: **`utomo.app`** brand + top links (`Dashboard`, `Databases`, `Activity`).
  - Context (on `/databases/{id}/studio`): database logical name + `StatusBadge` + `gen` (`tabular-nums`).
  - Right: plan badge (`Free` / `Pro · Founding 50`) + `Logout`.
- **Centered content containers (4px spacing grid):**
  - **App & Studio screens** (Dashboard, Databases, Activity, Database Studio): **`max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8`** (`px-5` on `<768px` gutters).
  - **Reading / audit / ADR screens:** `max-w-[800px] mx-auto`.
  - **Focused forms / auth flows:** `max-w-[440px] mx-auto`.
- **Spacing scale (4px unit):**
  - Inside controls: `gap-1`–`gap-2` (`4px–8px`)
  - Between items: `gap-3`–`gap-4` (`12px–16px`)
  - Between sections: `gap-6`–`gap-8` (`24px–32px`)
  - Card padding: `p-6` (`24px`), compact `p-4` (`16px`); dialog padding: `p-5` (`20px`).
  - Label-to-field: `6px`; field-to-field: `28px` (or `gap-5` in compact forms).
- **Section actions** sit at the right of the section title, above the data. Pagination sits below the data, outside its card.
- **Footer actions** align right with `Cancel` first and confirm last; stack full-width on phones with confirm on top.
- **Touch targets:** minimum `44px` on touch/mobile; never rely on hover alone.

---

## 5. Elevation, Shapes & Motion

### Elevation Utilities (No `shadow-lg` or double borders)

| Utility | Surface | Light | Dark |
| --- | --- | --- | --- |
| `shadow-button` | Outline / secondary buttons | `0 1px 2px 0 rgb(32 32 32 / .12), 0 0 0 1px rgb(32 32 32 / .08)` | `0 0 0 .5px color-mix(in oklab, var(--secondary) 88%, white), 0 1px 2px 0 rgb(0 0 0 / .5)` |
| `shadow-primary` | Primary button | `inset 0 1px 0 0 rgb(255 255 255 / .12), 0 1px 2px 0 rgb(32 32 32 / .16)` | `0 0 0 .5px var(--primary), 0 1px 2px 0 rgb(0 0 0 / .5)` |
| `shadow-badge` | Status badges | `0 1px 2px 0 color-mix(in srgb, currentColor 16%, transparent), 0 0 0 1px color-mix(in srgb, currentColor 14%, transparent)` | `0 0 0 .5px color-mix(in srgb, currentColor 34%, #000), 0 1px 2px 0 rgb(0 0 0 / .5)` |
| `shadow-table` | Tables (`0.5px` border) | `0 1px 2px 0 rgb(32 32 32 / .12)` | `0 1px 2px 0 rgb(0 0 0 / .5)` |
| `shadow-card` | Cards | `0 0 0 1px rgb(32 32 32 / .07), 0 1px 2px 0 rgb(32 32 32 / .12), 0 3px 4px -2px rgb(32 32 32 / .08)` | `0 0 0 .5px #3a3a3a, 0 1px 2px 0 rgb(0 0 0 / .5), 0 3px 4px -2px rgb(0 0 0 / .4)` |
| `shadow-menu` | Menus, popovers, toasts | `0 0 0 1px rgb(32 32 32 / .08), 0 1px 2px 0 rgb(32 32 32 / .12), 0 4px 8px -4px rgb(32 32 32 / .16)` | `0 0 0 .5px #484848, 0 1px 2px 0 rgb(0 0 0 / .5), 0 4px 8px -4px rgb(0 0 0 / .5)` |
| `shadow-modal` | Dialogs, sheets | `0 0 0 1px rgb(32 32 32 / .07), 0 1px 2px 0 rgb(32 32 32 / .14), 0 6px 8px -4px rgb(32 32 32 / .14)` | `0 0 0 .5px #484848, 0 1px 2px 0 rgb(0 0 0 / .5), 0 6px 8px -4px rgb(0 0 0 / .5)` |

- Dialog backdrop: `rgb(0 0 0 / 0.3)` light / `rgb(0 0 0 / 0.9)` dark with `backdrop-blur-[2px]`.
- **Never** add `border` to a surface that already uses a ring-shadow utility (avoids double edges).
- **Fields** use `field-surface`: crisp `0.5px` ring at rest, `1px` darker ring on focus/open (no competing `focus-visible:ring-2`), `destructive` edge on invalid.
- **Inline links** use `link-underline` (subtle offset underline that firms up on hover).
- **Touch targets** on small controls use `hit-area` (keeps visual size compact with an invisible `44×44px` hit area on coarse pointers).
- **Component styling parity:** `Card` supports `size="default" | "sm"` via `--card-spacing`; `Badge` and `Alert` include `success` and `info` variants (`Alert` uses hairline container rings); `Checkbox` uses an inset ring when unchecked; `AlertDialogAction` (`variant="destructive"`) uses solid `bg-red-600` with `shadow-primary`; active `TabsTrigger` uses `bg-secondary text-foreground shadow-button`.

### Shapes
- `rounded-sm` (`4px`): menu items, checkboxes
- `rounded-md` (`6px`): buttons, fields, tooltips
- `rounded-lg` (`8px`): cards, tables, menus, dialogs, CodeMirror 6 container
- `rounded-full`: badges, avatars, switches
- Nested corners: `inner_radius = outer_radius - padding`.

### Motion
- User-triggered transitions use `cubic-bezier(0.23, 1, 0.32, 1)` (`ease-out`): hover `150ms`, popup enter `150ms` / exit `120ms`, dialog enter `240ms` / exit `200ms`.
- Buttons press to `scale(0.97)`. Popups enter from `97%` scale + fade. Dialogs rise `16px` with `4px` blur.
- **Never** use `transition-all`, `ease-in`, or scale from `0`.
- Honor `prefers-reduced-motion`: collapse travel, scale, and blur into a plain fade.

---

## 6. `shadcn-vue` Component Conventions (Vue 3 / Reka UI)

Unlike the upstream React reference (`@ui-sdk/react`), **utomo.app uses `shadcn-vue` (`reka-*`)**:

1. **Forms:** Always compose `FieldGroup` + `Field` + `FieldLabel` + `Input` / `Textarea` / `Select` + `FieldError` (with `data-invalid` on `Field` and `aria-invalid` on the control). Never wrap raw inputs in `space-y-*` divs.
2. **Spacing & sizing utilities:** Use `flex` + `gap-*` (no `space-x-*` / `space-y-*`), `size-*` for squares, `truncate` shorthand, and `cn()` for conditional classes.
3. **Composition:**
   - Full `Card` structure (`CardHeader` / `CardTitle` / `CardDescription` / `CardContent` / `CardFooter`).
   - Always include `DialogTitle` / `SheetTitle` / `AlertDialogTitle` (use `sr-only` if visually hidden).
   - Always wrap `TabsTrigger` inside `TabsList`; `SelectItem` inside `SelectGroup`; `DropdownMenuItem` inside `DropdownMenuGroup`.
   - Buttons have no `isLoading` prop—compose `Spinner` + `data-icon="inline-start"` + `disabled`.
   - Use `Alert` for callouts, `Empty` for empty states, `Skeleton` for loading, `Separator` instead of `<hr>`, `Badge` for status, and `vue-sonner` (`<Toaster />` + `toast()`) for notifications.
4. **Icons:** Use the project's configured `iconLibrary` in `components.json`, pass icon components as objects, place `data-icon="inline-start|end"` inside `Button`, and do **not** add manual `size-*` classes to icons inside components.
5. **No manual `z-index`** on overlays (`Dialog`, `Sheet`, `Popover`, `DropdownMenu`).

### Button Roles
| Role | Variant | Usage |
| --- | --- | --- |
| Primary | `<Button>` | Single next step per surface |
| Secondary / Cancel | `variant="outline"` | Any other action (white raised in light mode) |
| Quiet / Toolbar | `variant="ghost"` | Toolbar actions, icon-only buttons (requires `aria-label`) |
| Destructive trigger | `variant="destructive"` | Opens confirmation flow (white surface, red text) |
| Destructive confirm | `<AlertDialogAction variant="destructive">` | Final confirm inside `AlertDialog` (only solid red button) |

---

## 7. Database Studio & CodeMirror 6 Rules

- **Authority Mode tabs (`Tabs`):** `Explorer` · `Schema` · `Data` · `SQL` · `Insights`. Each tab clearly reflects its active scope; never imply privileges carry across tabs.
- **SQL Editor (`CodeMirror 6`):**
  - Styled exclusively with semantic Vega CSS variables (`--card`, `--foreground`, `--muted`, `--muted-foreground`, `--border`, `--ring`), monospace `12px / 18px`, `rounded-lg`.
  - Default mode badge clearly displays **`Read-only`** (neutral/positive). Switching to **`Read-write`** shows a `warning` `Alert` banner reminding users that mutations execute directly on the active `Generation`.
  - Enforce visible `statement_timeout` and row-limit readouts (`tabular-nums`) and display truncation warnings truthfully.
- **Data Editor (`Table`):**
  - Monospace (`font-mono`) for IDs/keys/NULL literals (`NULL` rendered muted, distinct from empty string `""`).
  - Tables without a verified stable unique row key show a quiet `Alert` banner: **`Read-only: no verified unique row key`**.
- **Schema (`H02`):**
  - Destructive/altering actions always open a dependency preview (`AlertDialog`) defaulting to **`RESTRICT`**.
- **Insights (`H05`):**
  - Metric cards explicitly distinguish `0` from `absent`, `stale`, `denied`, and `unknown`.

---

## 8. Voice & Content Strategy

- **Sentence case** everywhere. Short, plain sentences.
- **Buttons:** verb + object (`Create database`, `Run query`, `Save changes`, `Revoke credentials`).
- **Loading labels:** real ellipsis (`Provisioning…`, `Running…`, `Saving…`).
- **Descriptions:** explain how it works; never repeat the title.
- **Confirmations:** state the concrete consequence (`This terminates active connections for gen 2.`).
- **Empty states:** say what is missing, then what to do.
- **Copy action:** turn the copy icon into a checkmark—do **not** fire a toast.

---

## 9. Do's & Don'ts

- **Do** use `shadcn-vue` components first, keeping `class` strictly for layout (`w-*`, `flex`, `gap-*`, `mt-*`).
- **Do** keep one primary button per surface and use `AlertDialog` for destructive confirms.
- **Do** verify light mode, dark mode, mobile width (`<768px`), and long database/table names.
- **Don't** add a sidebar menu (use the clean top navigation in `AppLayout.vue`).
- **Don't** use bold weights for hierarchy—use size, spacing, or `muted-foreground`.
- **Don't** add gradients, glows, `shadow-lg`, or double borders.
- **Don't** use placeholder text as the only label for an input.
- **Don't** use `transition-all`, `ease-in`, or scaling from `0`.
- **Don't** use `space-x-*` / `space-y-*` or raw hex colors in components.
