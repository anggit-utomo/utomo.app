# Google Stitch UI/UX Design Prompt — utomo.app

> **How to use:** Copy everything below the divider into Google Stitch. If Stitch works best screen-by-screen in your session, paste the **Global Context & Design System** once, then generate screens in small batches (`Auth` → `Dashboard + Databases` → `Database Detail + Modals` → `Studio` → `Activity + Members`).

---

## Prompt for Google Stitch

Design a complete, cohesive web application UI/UX for **utomo.app**, a developer-first managed **PostgreSQL 16 Database-as-a-Service (DBaaS)** featuring Platform Core, Database Cloud, and an integrated browser-based **Database Studio**.

The aesthetic must be **quiet, tactile, restrained, and ultra-legible** — inspired by the **Vega Design System** (think crisp white raised cards sitting on a soft neutral grey ground, hairline borders, a single black primary action per surface, and zero visual noise).

---

### 1. Visual Design System (Strict Tokens)

- **Design Philosophy:**
  - Soft grey page ground with crisp white raised surfaces separated by ultra-fine borders (`0.5px`–`1px`) and subtle `1px` drop shadows — **no heavy shadows, no gradients, no neon glows, no glassmorphism**.
  - **One black primary button per surface** to guide the developer's next action. Secondary buttons are white raised outlines (never flat grey fills in light mode).
  - **Single font weight (`500` Medium) everywhere.** Build hierarchy strictly through **size, spacing, and text contrast** (`foreground` vs `muted-foreground`) — never bold `700`/`800`.
  - **Color is strictly for status badges, alerts, and data series** — never decorative.

- **Light Mode Palette:**
  - Page ground (`background`): `#f9f9f9`
  - Raised surfaces (`card`, `popover`, top nav): `#ffffff`
  - Sunk wells (`muted`, tab tracks, code gutters): `#f0f0f0`
  - Primary text (`foreground`): `#202020`
  - Secondary text (`muted-foreground`): `#646464`
  - Primary action button: `#202020` background, `#fcfcfc` text
  - Hairline borders (`border`): `#d9d9d9`
  - Destructive accent: `#ce2c31`
  - Focus ring: `#838383`

- **Dark Mode Palette (design light first, mirror cleanly in dark):**
  - Page ground (`background`): `#080808`
  - Raised surfaces (`card`, `popover`): `#191919`
  - Sunk wells (`muted`): `#222222` (raised inside card: `#2a2a2a`)
  - Primary text (`foreground`): `#eeeeee`
  - Secondary text (`muted-foreground`): `#b4b4b4`
  - Primary action button: `#eeeeee` background, `#111111` text
  - Hairline borders (`border`): `#313131`
  - Destructive accent: `#ff9592`

- **Semantic Status Colors (Badges & Alerts only):**
  - **Success** (`ready`, `activated`, `succeeded`, `backup_verified`): soft green tint `#ecfdf5` / text `#065f46` (dark: `#052e16` / `#86efac`)
  - **Warning** (`pending`, `provisioning`, `read_write` Studio mode, `stale` metric, unverified email): soft amber tint `#fffbeb` / text `#92400e` (dark: `#451a03` / `#fcd34d`)
  - **Info** (`Founding 20` slot, informational notice): soft blue tint / blue text
  - **Destructive** (`failed`, `revoked`, `deleted`, `denied`, `429`/`503` error): soft red tint / red text
  - **Neutral** (`suspended`, `absent`, `unknown` metric): `#f0f0f0` / `#646464`

- **Typography:**
  - UI font: **Inter** (weight `500` throughout)
  - Monospace font: **Paper Mono** / `ui-monospace` / Menlo for SQL, database names, connection strings, IDs, generations, hashes, and `NULL` literals.
  - Scale:
    - Page / Auth title: `32px–40px` (`tracking -0.03em`)
    - Section title: `24px / 32px` (`tracking -0.01em`)
    - Card / Dialog title: `16px / 24px`
    - Body / buttons / inputs / table cells: `13px / 20px`
    - Captions / badges / hints / errors: `11px / 16px` (`tracking +0.02em`)
    - Code / SQL: `12px / 18px`
  - Always use `tabular-nums` for slot numbers, generations, timestamps, row counts, latencies, and limits.

- **Spacing, Radii & Layout:**
  - `4px` spacing grid (`gap-1`..`gap-8`, card padding `24px`, compact card `16px`, dialog padding `20px`).
  - Border radius: `4px` (menu items, checkboxes), `6px` (buttons, inputs), `8px` (cards, tables, dialogs, code editor), `full` (badges, switches).
  - **Never nest a bordered Table inside a bordered Card.** Tables sit directly on the soft grey page ground with their own crisp white surface and hairline border.
  - **Content width:**
    - App & Studio pages: `max-w-[1440px]` centered with `24px–32px` horizontal padding (`20px` on mobile)
    - Auth / narrow forms: `max-w-[440px]` centered
    - Reading / audit details: `max-w-[800px]` centered

- **Voice & Copy Rules:**
  - Sentence case everywhere. Short, plain, technical developer language.
  - Action buttons use **Verb + Object** (`Create database`, `Claim Founding 20 slot`, `Rotate credentials`, `Revoke credentials`, `Suspend database`, `Invite member`).
  - Loading labels use real ellipsis (`Provisioning…`, `Rotating…`, `Sending invite…`).
  - **Copy action** changes the copy icon to a checkmark inline (no toast needed).
  - **Truthful status rule:** Never show `0` or green when data is `absent`, `stale`, `denied`, or `unknown`. Always label the exact state clearly.

---

### 2. Global Navigation Shell (`AppLayout`)

- **Top navigation bar ONLY — NO left sidebar.** (`56px` height, sticky top, white background, `1px` bottom hairline `#d9d9d9`).
- **Desktop Left:**
  - Brand wordmark: `utomo.app` (clicking goes to `/`)
  - Primary nav tabs (active item has subtle `#f0f0f0` pill fill):
    - `Dashboard` (`/`)
    - `Databases` (`/databases`)
    - `Activity` (`/activity`)
    - `Members` (`/members`)
  - *(Contextual, shown only inside `/databases/{id}` or `/databases/{id}/studio`):* thin vertical divider + monospace DB name (e.g. `app-production`) + muted `gen 2` + compact status badge (`Ready`).
- **Desktop Right:**
  - Plan badge (`Free` or `Pro · Founding 20`)
  - `Logout` outline button
- **Mobile (`< 768px`):**
  - Left: hamburger menu button (opens a clean **Slide-over Sheet** with `Dashboard`, `Databases`, `Activity`, `Members`, plan badge, and `Logout`) + `utomo.app` wordmark.
  - Right: compact plan badge.
  - Minimum touch target height `44px`.

---

### 3. Screens & Exact UI Flows to Design

Please design **desktop (`1440px`)** screens for all pages below, plus **mobile (`390px`)** views for the navigation drawer, Auth, Dashboard, and Database Detail.

#### Screen 1 — Auth: Sign In (`/login`)
- Centered `440px` raised card on `#f9f9f9` ground.
- Title: `Sign in to utomo.app`
- Subtitle: `Managed PostgreSQL 16 with explicit isolation and truthful status.`
- **Inline error alert slot** at top of form (for invalid credentials, `429 Too Many Requests` with retry hint, or `419` session expired).
- Fields with explicit labels (never placeholder-only): `Email address`, `Password` (with inline field error messages beneath when invalid).
- Full-width black primary button: `Continue with Email` (loading state: `Signing in…` with spinner).
- Divider `or`, then `Continue with GitHub` and `Continue with Google` outline buttons (disabled, with `Coming Soon` neutral pill badge).
- Footer cross-link: `Don’t have an account? Create account` → `/register`.

#### Screen 2 — Auth: Register (`/register`)
- Same centered `440px` raised card aesthetic.
- Title: `Create your utomo.app account`
- Subtitle: `Start with a personal workspace and verify your email to claim Founding 20.`
- Fields: `Workspace name` (default placeholder `Personal`), `Email address`, `Password` (`At least 12 characters` helper text + inline validation errors).
- Inline alert slot for duplicate email / `429` rate limit.
- Full-width primary button: `Create account` (loading: `Creating account…`).
- Disabled OAuth buttons with `Coming Soon` badges.
- Footer cross-link: `Already have an account? Sign in` → `/login`.

#### Screen 3 — Auth: Email Verification (`/verify-email`)
- Two clean states in the centered `440px` card:
  1. **Success state:** check icon, `Email verified`, brief copy explaining `Founding 20` eligibility is now unlocked, primary button `Go to Dashboard`.
  2. **Invalid / expired link state:** warning/destructive alert, `Verification link expired or invalid`, secondary action `Resend verification email` (with cooldown/loading state) and link `Back to Dashboard`.

#### Screen 4 — Dashboard (`/`)
- Clean executive overview (NOT a massive dump of every table!).
- **Top Banners (conditional, stacked cleanly):**
  - Unverified email banner (amber `Alert`): `Email unverified. Verify your email via the link sent to your inbox before claiming a Founding 20 slot.` + quiet `Resend email` button.
  - Admission paused banner (red/amber `Alert`, when `503` Admission Gate is closed): clearly explains new provisioning is temporarily paused for node capacity protection.
- **Page Header:** Title `Dashboard`, short subtitle `Personal workspace overview`, right-aligned primary CTA `Create database` (opens the Create Database dialog).
- **Founding 20 Card:**
  - *Unclaimed state:* Title `Founding 20`, description `Claim one reserved slot (6 free Pro months starting on your first verified usable database). No automatic paid conversion.`, right-aligned button `Claim Founding 20 slot` (disabled if email unverified).
  - *Claimed state:* `Founding 20 · Slot #1` + info badge (`Reserved` or `Active`), subtitle explaining expiry/start rule (`tabular-nums`).
- **3 Compact Summary Cards (equal row, wraps nicely on mobile):**
  1. `Databases` (total count + subtle breakdown e.g. `2 ready · 1 provisioning`)
  2. `Activated` (count of databases with verified external PostgreSQL connection — explicitly noting `Studio-only activity does not count`)
  3. `Team members` (count + link `Manage` → `/members`)
- **Recent Redacted Audit Events (table sitting directly on page ground, NO outer Card):**
  - Section header `Recent activity` + right-aligned link `View all activity →` (`/activity`).
  - Compact 5-row table: `Action` (mono), `Target`, `Outcome` (colored pill badge: `succeeded`, `denied`, `failed`), `Timestamp` (human-friendly relative + full ISO on hover).
  - Empty state with brief guidance when no events exist yet.

#### Screen 5 — Databases List (`/databases`)
- **Page Header:** Title `Databases`, subtitle `Managed PostgreSQL 16 logical databases in this workspace.`, right-aligned primary button `Create database`.
- **Optional subtle filter row:** Search by logical name + Status filter dropdown (`All`, `Ready`, `Provisioning`, `Suspended`, `Failed`).
- **Databases Table (sits directly on page ground, NO outer Card):**
  - Columns: `Name` (clickable monospace link → `/databases/{id}`), `Generation` (`g1`, `g2` tabular-nums), `Status` (badge: `Ready`, `Provisioning`, `Suspended`, `Failed`), `Activation` (badge: `Activated` vs `Pending external connection`), `Actions` (`Open Studio` outline button for `ready` DBs, `Manage` → `/databases/{id}`, and compact `...` overflow menu with `Rotate credentials`, `Suspend`/`Resume`, `Revoke credentials`).
  - **Empty state** (clean centered surface inside table area): icon, `No databases provisioned yet`, concise description, primary CTA `Create your first database`.
  - **Loading state:** 4 skeleton table rows.

#### Screen 6 — Create Database Dialog (Modal)
- Triggered from `Create database` on Dashboard or `/databases`.
- Width `440px`, raised modal with subtle backdrop blur.
- Title: `Create PostgreSQL database`
- Description: `Requests are accepted asynchronously (202 Accepted) with Idempotency-Key protection.`
- Field: `Logical name` (monospace input, e.g. `app-production`, helper text for allowed lowercase letters/numbers/hyphens).
- **Inline error alert inside modal** showing exact server messages for:
  - `422` invalid or duplicate logical name
  - `429` rate limit exceeded (with retry countdown hint)
  - `503` Admission Gate denied (capacity full or `admission_paused`)
- Footer (right-aligned): `Cancel` (outline) | `Create database` (primary black, loading: `Submitting…` with spinner).
- On success: closes modal, fires success toast (`Request accepted · Provisioning started`), refreshes list.

#### Screen 7 — Database Detail (`/databases/{id}`)
- Breadcrumb: `Databases / app-production`
- **Header Row:** Monospace title `app-production`, inline `gen 2` (`tabular-nums`), status badge (`Ready`), activation badge (`Activated` or `Pending`). Right actions: primary `Open Studio` (disabled unless `ready`).
- **Two-Column Detail Grid (stacks on mobile):**
  1. **Connection Info Card:** Host, Port (`5434`), Database name, Role (`utomo_app_user`), SSL mode (`require`), and masked connection URI (`postgresql://...`) — each row has a **copy icon button** that flips to a checkmark inline. Honest note: `Passwords are revealed only once upon provisioning or rotation.`
  2. **Status & Activation Truth Card:** Clearly separates **Provisioning Status** (control-plane + data-plane verification) from **Activation** (`Qualifying external PostgreSQL connection observed` vs `Awaiting first external connection — Studio-only activity never counts`). Includes `Created at` and `Generation` metadata.
- **Credentials Card:**
  - Actions: `Rotate credentials` (outline button, loading: `Rotating…`) and `Revoke credentials` (outline red-text destructive trigger).
  - Brief note: rotation immediately invalidates old passwords, terminates active sessions, and shows the new secret exactly once.
- **Lifecycle / Danger Zone Card:**
  - `Suspend database` (if `ready`) or `Resume database` (if `suspended`) with short explanation of effect on connections.
  - `Delete database` (destructive trigger) — opens confirmation `AlertDialog` requiring user to type the exact logical name (`app-production`) before enabling the solid red `Delete database` button.
- **Recent Database Events:** filtered compact table of `Redacted Audit Events` scoped to this database.

#### Screen 8 — One-Time Credential Reveal Modal & Destructive Confirm Dialogs
- **One-Time Credential Modal:**
  - Title: `Save your new credentials`
  - Warning `Alert`: `This password is shown only once. You will not be able to view it again after closing this dialog.`
  - Monospace read-only box with password + copy button (checkmark feedback) and full connection URI + copy button.
  - Metadata row (`tabular-nums`): `Version`, `Terminated sessions`, `Revocation verified` badge.
  - Single explicit button: `I have saved these credentials`.
- **Revoke / Suspend / Delete AlertDialogs:**
  - Clear title stating resource name + concrete consequence (`This terminates active connections and disables login for generation 2.`).
  - Footer: `Cancel` (outline) | solid red `<AlertDialogAction variant="destructive">` (only place solid red buttons appear!).

#### Screen 9 — Database Studio (`/databases/{id}/studio`)
- Uses the full `1440px` width under the contextual top bar (`app-production · gen 2 · Ready`).
- **5 Separated `Authority Mode` Tabs** (pill tab track on `#f0f0f0`):
  `Explorer` · `Schema` · `Data` · `SQL` · `Insights`
- Subtle mode clarity strip: reinforces that permissions in one mode never carry into another.
- Key tab highlights to design:
  - **SQL tab:** Split layout with `CodeMirror 6`-style monospace editor (`12px / 18px`), top toolbar showing **`Read-only`** badge (neutral/positive) toggle to **`Read-write`** (shows amber warning banner: `Mutations execute directly on generation 2`), explicit **`statement_timeout: 5000ms`** and **`max rows: 100`** readouts (`tabular-nums`), and `Run query` primary button (loading: `Running…`). Below: results table with row count & truncation warning banner if truncated.
  - **Data tab:** Table grid with monospace IDs, muted `NULL` literals (distinct from `""`), and quiet amber banner when table has no unique row key (`Read-only: no verified unique row key`).
  - **Schema tab:** Table details + destructive `Drop table` action opening a dependency preview `AlertDialog` defaulting to **`RESTRICT`**.
  - **Insights tab:** 4 truthful metric cards (`Database size`, `Active connections`, `Backup status`, `Replication lag`) demonstrating **mixed real states** side-by-side (`12.4 MB` value, `Stale` amber badge, `Denied` red badge, `Absent` neutral badge) — **never fake `0`**.

#### Screen 10 — Activity / Redacted Audit Events (`/activity`)
- Header: `Activity`, subtitle `Append-only record of control-plane events. Passwords, SQL, and row data are never stored.`
- Filter bar: Action search/input, Outcome filter (`All`, `Succeeded`, `Denied`, `Failed`), Target type filter (`All`, `database_resource`, `credential`, `membership`, `founding_20`).
- Full-width Table (on page ground, NO outer Card): `Action` (mono), `Target`, `Actor`, `Outcome` (semantic pill badge), `Timestamp` (relative + tabular-nums).
- Pagination bar **below the table, outside the table surface** (`Showing 1–25 of 142 events`, `Previous` / `Next`).

#### Screen 11 — Members & Organization Invitations (`/members`)
- Header: `Members`, subtitle `Manage workspace principals and time-bound invitations.`, right-aligned primary button `Invite member`.
- **Active Members Table (on page ground):** `Email / Principal`, `Role` badge (`Owner`, `Admin`, `Member`), `Joined`, `Actions` (role change dropdown / remove trigger respecting RBAC; `Owner` clearly distinct as Payer/ownership boundary).
- **Pending Invitations Section:** Table showing `Invitee email`, `Role`, `Expires` (`tabular-nums`), `Status` (`Pending` / `Expired`), and `Revoke invite` action.
- **Invite Member Dialog:** `Email address`, `Role` select (`Admin` or `Member` — note: accepting an invitation never transfers ownership or Payer responsibility), inline error slot (`422` duplicate member / already invited), primary button `Send invitation`.

---

### 4. Feedback, Loading & Error State Coverage

Design clear, consistent visual patterns for:
1. **Toast notifications (bottom-right, `vue-sonner` style):** crisp white raised card with hairline border (`shadow-menu`), subtle icon, short title + description for `success` / `error` / `warning` / `info`.
2. **Inline Alerts (`shadcn-vue` Alert):** persistent issues (unverified email, `429 Too Many Requests`, `503 Admission Gate paused`, `419 Session expired — refresh to continue`).
3. **Loading states:**
   - Button inline spinner + ellipsis label + disabled state (never double-submits)
   - Table `Skeleton` rows during page/filter fetches
4. **Standard HTTP Error States:**
   - `401` Unauthenticated → clean redirect/banner to `/login`
   - `403` Forbidden → inline denied alert explaining required role
   - `404` Not Found → minimal centered state (`Database not found`, back to `/databases`)
   - `409` Conflict → inline alert explaining stale `Generation` or concurrent mutation
   - `419` CSRF / Session Expired → clear action banner (`Refresh page`)
   - `422` Validation → field-level red caption directly under the offending input
   - `429` Rate Limited → amber alert with `Too many requests — try again shortly`
   - `503` Admission Gate Closed → explicit capacity/pause alert (independent of Founding 20 slot)

---

### 5. Explicit Don'ts

- **Do NOT** add a left sidebar navigation.
- **Do NOT** wrap a bordered `<Table>` inside a bordered `<Card>`.
- **Do NOT** use bold (`700`+) font weights — keep weight `500` everywhere.
- **Do NOT** use gradients, glowing accents, large drop shadows, or decorative color.
- **Do NOT** use placeholder text as the only label for form inputs.
- **Do NOT** show `0` or green checkmarks for `absent`, `stale`, `denied`, or `unknown` observations.
- **Do NOT** put solid red backgrounds on page-level destructive triggers (keep solid red strictly inside confirmation `AlertDialogAction`).
