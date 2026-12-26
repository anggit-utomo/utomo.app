# utomo.app — Local MVP Test Script (UAT / Manual QA)

Manual test script for verifying all MVP modules locally after commit `0883268`.

- **App URL:** `http://127.0.0.1:8080`
- **Mailpit URL (email verification & invites):** `http://127.0.0.1:8025`
- **Environment:** Local Docker stack (`utomo_app`, `utomo_worker`, `utomo_control_plane_pg`, `utomo_tenant_plane_pg`, `utomo_redis`, `utomo_rustfs`, `utomo_mailpit`)
- **Date Tested:** `2026-12-26`
- **Tester:** `Anggit Ari Utomo`

**Status legend:** `[ ] Pending` · `[P] Pass` · `[F] Fail` · `[B] Blocked` · `[N/A] Deferred / Backlog`

---

## Summary Tracker

| Module | Total Cases | Pass | Fail | Blocked | Notes |
| --- | :---: | :---: | :---: | :---: | --- |
| 1. Identity & Auth | 8 | | | | |
| 2. Navigation Shell & Global Chrome | 4 | | | | |
| 3. Onboarding & Dashboard | 5 | | | | |
| 4. Database Lifecycle & Connection | 10 | | | | |
| 5. Database Studio | 6 | | | | |
| 6. Activity & Audit | 4 | | | | |
| 7. Workspace Members & Invitations | 6 | | | | |
| 8. Cross-Cutting UX, Copy & Error Audit | 4 | | | | |

---

## Module 1 — Identity & Auth

| ID | Feature / Screen | Steps to Test | Expectation | Reality | Status | Remarks / Bug |
| --- | --- | --- | --- | --- | :---: | --- |
| 1.1a | Register — Happy path (`/register`) | Fill email, password (`12+` chars), matching **Confirm password**, submit. | Account & workspace created; redirects to `/verify-email` or dashboard; verification email appears in Mailpit (`:8025`). | Register complete, redirect to Dashboard, verification email appears | `[x]` | |
| 1.1b | Register — Validation & UI controls | Submit empty fields, short password (`<12` chars), mismatched confirm password. Toggle eye icons on both password fields. | Clear inline validation errors shown; eye toggle switches show/hide password properly; loading state (`…`) appears while submitting. | missmatch confirmed password, toggle works, validation error showm, loading state appears while submitting | `[x]` | the hint password info is too big, i think we can do smaller the text. the 12 chars info |
| 1.1c | Register — Duplicate email & OAuth | Register with an already-used email. Inspect GitHub / Google buttons. | Returns friendly inline error (`422`), no crash. OAuth buttons are visibly disabled with `Coming Soon` label. | error `Unable to register with the provided email`, return 422, no crash, oauth button disabled with coming soon label | `[x]` | |
| 1.2a | Login — Happy path (`/login`) | Sign in with valid registered email and password. | Redirects to `/` (Dashboard) with active session. Inline icon renders cleanly after card title. | login succeeded, redirect to '/' (dashboard) | `[x]` | |
| 1.2b | Login — Wrong credentials & rate limit | Submit wrong password once, then spam invalid attempts if testing `429`. | Shows friendly inline error without leaking internal details; rate limit (`429`) shows clear message. | i spam it manually by click submit, show only 422, i think need script for test this. | `[x]` | |
| 1.3a | Email Verification — Verify link (`/verify-email`) | Open verification email in Mailpit (`:8025`) and click the link (both logged in and logged out). | Marks email verified; when logged out, shows clear info prompting sign-in; compact card without excessive whitespace. | can receive the verification email | `[x]` | we need to create mute text in the complete step. |
| 1.3b | Email Verification — Resend email | On `/verify-email`, click **Resend email**. | Success alert (`variant="success"`) appears and new email arrives in Mailpit. | can resend email verification and got the email | `[x]` | when i have 1 tab active where i already login and in dashboard page with status email not verified, then i click verify email link in the email. i redirect to success verify email and when i click sign in i go to `/login` page. while in the old active tab i just refresh and the email verified with checklist. i think we need to change the route navigation and check if already login or not. |
| 1.4 | Logout | Click **Logout** from the top navigation bar. | Session cleared, redirects cleanly to `/login`, pressing Back or opening `/` redirects to `/login` (`303`). | logout successfully. and redirect to `/login` when i visit `/` manually. | `[x]` | |
| 1.5 | Forgot / Reset Password *(Backlog)* | Inspect `/login` page. | Not in MVP yet — confirm there is **no dead link** to forgot/reset password. | | `[N/A]` | Deferred backlog |

---

## Module 2 — Navigation Shell & Global Chrome

| ID | Feature / Screen | Steps to Test | Expectation | Reality | Status | Remarks / Bug |
| --- | --- | --- | --- | --- | :---: | --- |
| 2.1 | Desktop top navbar | Log in on desktop (`>=1024px`). Click through `Dashboard`, `Databases`, `Activity`, `Members`. | Clean `56px` top nav with **no sidebar**; shows `utomo.app`, nav links, plan badge, and `Logout`. Active link has `aria-current="page"` and hairline border. | | `[x]` | |
| 2.2 | Mobile navigation drawer | Resize viewport to `<768px`. Open mobile menu drawer and tap links. | Opens Vega `Sheet` cleanly, tap targets `>=44px`, no horizontal overflow on body or header. | the sheet open cleanly | `[x]` | no transition animation, is it because the components doesn't have one? |
| 2.3 | Global toast & provisioning card | Trigger a database creation or action showing status toast / card. | Uses Vega `Sonner` toast; green success icon, compact dismiss button (`icon-sm`), smooth animation, no internal jargon. | | `[x]` | |
| 2.4 | Typography, colors & dark/reduced motion | Inspect headings, body text, monospace snippets/tables, focus rings, and borders. | `Inter Variable` + `Paper Mono Variable` load locally, single weight `500`, clean ring-shadows without double borders. | | `[x]` | |

---

## Module 3 — Onboarding & Dashboard (`/`)

| ID | Feature / Screen | Steps to Test | Expectation | Reality | Status | Remarks / Bug |
| --- | --- | --- | --- | --- | :---: | --- |
| 3.1a | First-time empty state (checklist 1→2→3) | Log in as a brand-new unverified user with 0 databases. | Checklist steps `1 → 2 → 3` render cleanly separated by hairline dividers. Only **1 primary button** on the surface (`Create database` on Step 3). | | `[x]` | |
| 3.1b | Resend verification cooldown on Dashboard | Click resend email from Step 1 of onboarding checklist. | Button shows cooldown / disabled state after sending (`resendSent`), success state uses `text-success`. | | `[ ]` | |
| 3.2 | Founding 20 slot claim | Claim the Founding 20 slot (or inspect unclaimed banner on returning user). | Explains clearly *"6 bulan Pro gratis, tanpa auto-charge"*; unclaimed returning user sees blue `Alert variant="info"`. | toast alert success, complete step 2 | `[x]` | the label still free in the navbar top right, i already refresh. even i re-login, still free. after setup wizard 1, 2, 3 done show this: `Founding 20 · Slot #1 Pending \n 6 free Pro months start on your first ready database. No auto-charge.` |
| 3.3 | Summary strip | Inspect summary cards on `/`. | Shows 3 compact cards: `Databases`, `Connected`, `Members` with `tabular-nums` and `link-underline`. **No `Recent activity` section.** | show database ready 1, coneected 0 databases with an active app connection. Members 1: Workspace collaborators | `[x]` | |
| 3.4 | Returning user dashboard | Log in as a user who already has `>=1` database. | Shows `Create database` action in header, appropriate `Alert` (`warning`/`info`) or active `Founding 20` card, and the 3-card summary strip. | aleardy create database, show this in the top 3 card: `Founding 20 · Slot #1 Pending \n 6 free Pro months start on your first ready database. No auto-charge.` | `[x]` | |

---

## Module 4 — Database Lifecycle & Connection (`/databases`, `/databases/{id}`)

| ID | Feature / Screen | Steps to Test | Expectation | Reality | Status | Remarks / Bug |
| --- | --- | --- | --- | --- | :---: | --- |
| 4.1 | Databases list, search & filter (`/databases`) | Create multiple DBs (if possible), search by name, toggle filters (`Online`, `Creating`, `Paused`, `Failed`). | Table renders directly on `#f9f9f9` ground (not wrapped in nested card); actions right-aligned; `link-underline` on DB name. | | `[x]` | |
| 4.2 | Create database dialog | Click **Create database**. Try invalid name (spaces/uppercase/symbols), then valid name. | Vega `Dialog` opens with `autofocus` on name field. Inline regex validation blocks invalid names. Zero internal jargon (`gen`, `v1`, `worker`, `queue`). | | `[x]` | |
| 4.3 | Non-blocking provisioning progress | Submit valid database creation and navigate around the app while creating. | `ProvisioningStatusCard` stays visible with DB name; `Cancel` is enabled only before execution; table status syncs automatically to `Online`. | | `[x]` | |
| 4.4 | One-time credentials ready modal | Wait for DB to finish provisioning and view the credentials modal. | Locked Vega `Dialog` with green `Online` pill (no `v1`/`v2`), `<Alert variant="warning">`, **Download `.txt`** works, hairline rows. Closing clears secret from DOM. | | `[x]` | need to fix the style, cause i have to scroll the content. width is fixed but content is not. |
| 4.5 | Detail — Connect tab (`/databases/{id}`) | Open the database detail page on **Connect** tab. | Clean 2-row navbar with `Online` badge (no duplicate badge next to H1). Subtext: *"Copy the connection string below to connect your app."* | | `[x]` | |
| 4.6 | Quickstart code snippets | Switch snippet tabs and click Copy button on one snippet. | Tab order: `Node.js / TS` (default) → `PHP` → `Python` → `Rust` → `Ruby` → `Java` → `Elixir` → `psql`. Copy icon flips to checkmark without toast. | | `[ ]` | |
| 4.7 | Connected state transition | Connect using `psql` or an app client using the generated credentials, then refresh `/databases/{id}`. | Status dot turns `bg-success` + `text-success` with *"Connected · first app seen …"*. | PostgreSQL Connection Verification (SUCCESS)
    - Client: Node.js v22.22.3 + pg ^8.13.3 + dotenv ^16.4.7
    - Endpoint: 127.0.0.1:5434 (OrbStack PID 44746 -> 192.168.107.4:5432)
    - SSL mode: disable
	- Exit code: 0

    CONNECTION_INFO:
    {
	"db": "utomo_db_d6df64ab85d1",
      "role": "utomo_role_d6df64ab85d1",
      "session_user": "utomo_role_d6df64ab85d1",
      "server_addr": "192.168.107.4",
      "server_port": 5432,
      "schema": "public",
      "backend_pid": 62491,
      "version": "PostgreSQL 16.16 on aarch64-unknown-linux-musl, compiled by gcc (Alpine 15.2.0) 15.2.0,
      64-bit",
      "server_time": "2026-12-26T15:20:00.596Z"
    }

    USER_TABLES: [] | `[x]` | but the status still showing: `Copy the connection string below to connect your app.` i already reload the icon, but still same. i create new project with node js basic to test the connection. |
| 4.8a | Detail — Settings: Rotate credentials | Open **Settings** tab and rotate credentials. | New one-time credentials modal appears without `v1`/`v2`/`generation` jargon. Old password stops working. | | `[x]` | |
| 4.8b | Detail — Settings: Suspend / Resume / Delete | Check Danger zone actions (test on a throwaway DB). | Clear destructive confirmation dialog; **no `Database activity` table** inside Settings tab. | | `[x]` | |
| 4.9 | Detail — Missing DB (`404`) | Visit `/databases/non-existent-id`. | Renders friendly Inertia `404` page with link back to `/databases`, no raw stack trace. | | `[x]` | |

---

## Module 5 — Database Studio (`/databases/{id}/studio`)

| ID | Feature / Screen | Steps to Test | Expectation | Reality | Status | Remarks / Bug |
| --- | --- | --- | --- | --- | :---: | --- |
| 5.1 | Studio header & tab switching | Open Studio from a database detail page and switch across all 5 tabs. | Calm Row 2 navbar (`← Databases \| <name> [Online]`). 5 tabs (`Explorer`, `Schema`, `Data`, `SQL`, `Insights`) sit below Row 2 on `#f9f9f9` ground. | | `[x]` | |
| 5.2 | Explorer tab (empty & populated) | Inspect a brand-new DB, click **Open SQL editor** from empty state, create a table, then click **Refresh objects**. | Empty DB shows `<Empty>` state + `Open SQL editor` button. After creating a table, `Columns` table renders directly on ground (no nested card). | | `[x]` | cannot create table from query sql |
| 5.3 | Schema tab & destructive drop preview | Select a table from the inline dropdown. Trigger drop preview on a table (especially one with a FK/view dependency). | Inline table dropdown works immediately. `AlertDialog` lists affected FK/view objects cleanly without `generation` jargon. | | `[ ]` | |
| 5.4 | Data tab (viewer & read-only guard) | Select a table with rows including `NULL` values and click **Refresh**. | Rows render on ground; `Read-only` banner is visible; `NULL` values render italic muted; truncation message is clear if capped. | | `[ ]` | |
| 5.5 | SQL Editor tab | Run `SELECT 1;`, a query returning 0 rows, and a DDL/DML statement (`CREATE TABLE`, `INSERT`). Test keyboard shortcut shown in `<Kbd>`. | Results table renders on ground. No `generation`, `SET TRANSACTION READ ONLY`, or `sha256` leakage. Empty result shows `text-success`. Shortcut runs query. | | `[ ]` | |
| 5.6 | Insights tab | Switch to **Insights** tab and click **Refresh**. | Header keeps permanent **Refresh** button; `<Skeleton>` shows while loading; section titled `Active sessions`; unavailable metrics display `Unavailable` cleanly. | | `[ ]` | |

---

## Module 6 — Activity & Audit (`/activity`)

| ID | Feature / Screen | Steps to Test | Expectation | Reality | Status | Remarks / Bug |
| --- | --- | --- | --- | --- | :---: | --- |
| 6.1 | Activity log table & pagination | Open `/activity` after doing Auth/DB/Member actions. Navigate pages if `>25` entries exist. | Table renders directly on ground with calm copy (no internal jargon); `25/page` pagination sits outside the table. | | `[x]` | |
| 6.2a | Search & outcome filter | Filter by outcome and search by keyword; also try a query with 0 matches. | Inputs have accessible `aria-label`; filtered results match accurately; 0 matches shows a clean empty state. | | `[ ]` | |
| 6.2b | Rate-limit (`429`) state | Rapidly refresh or query if testing rate limit. | Displays friendly `429` `<Alert>` message without crashing. | | `[ ]` | |
| 6.3 | Rich log detail drawer *(Backlog)* | Click an activity row. | Not in MVP yet (backlog `Sheet` drawer with actor, target ID, redacted metadata). | | `[N/A]` | Deferred backlog |

---

## Module 7 — Workspace Members & Invitations (`/members`, `/invitations/accept`)

| ID | Feature / Screen | Steps to Test | Expectation | Reality | Status | Remarks / Bug |
| --- | --- | --- | --- | --- | :---: | --- |
| 7.1 | Members list & roles | Open `/members` as Workspace Owner. | Copy uses `Owner` and `Member`; right-aligned actions; invite link banner renders as blue `<Alert variant="info">`. | | `[x]` | showing error Cannot lock rows of 'memberships' outside a transaction |
| 7.2 | Invite member dialog | Click **Invite member**. Try invalid email, then valid email. | Reuses Vega `Dialog*` + `Field*` with `autofocus`. Invalid email shows `422` inline error. Valid invite shows invite link banner & sends email in Mailpit. | | `[ ]` | |
| 7.3 | Accept invitation (`/invitations/accept`) | Open invite link from Mailpit or banner in an incognito/second browser session. | Compact `gap-4` card, inline icon after title, `text-success` feedback on accept; invited user joins workspace with `Member` role. | | `[ ]` | |
| 7.4a | Revoke invitation confirmation | On `/members`, click **Revoke** on a pending invitation. | Opens destructive `AlertDialog` (`variant="destructive"`). Cancelling keeps invite; confirming removes it. | | `[ ]` | |
| 7.4b | Remove member confirmation | On `/members`, click **Remove** on an active member. | Opens destructive `AlertDialog` (`variant="destructive"`). Confirming removes member and revokes their workspace access. | | `[ ]` | |
| 7.5 | Cross-tenant isolation sanity | Log in as an unrelated user (separate workspace). Try visiting another user's `/databases/{id}` or `/databases/{id}/studio`. | Access denied (`403`/`404`), never leaks another workspace's data or credentials. | | `[ ]` | |

---

## Module 8 — Cross-Cutting UX, Copy & Error Audit

| ID | Check | What to Look For | Expectation | Reality | Status | Remarks / Bug |
| --- | --- | --- | --- | --- | :---: | --- |
| 8.1 | No internal jargon | Scan all pages & modals visited in Modules 1–7. | Zero mentions of `gen N`, `v1`/`v2`, `Operation Intent`, `Idempotency-Key`, `3s delay`, countdowns, `queue`/`worker`, `Payer`, or `control-plane`. | | `[ ]` | |
| 8.2 | Copy & button consistency | Check button labels, loading spinners, copy buttons, success colors. | Sentence case, `verb + object`, loading uses `…`, copy buttons flip to checkmark without toast, `text-success` used consistently. | | `[ ]` | |
| 8.3 | Responsive & keyboard a11y | Check `1440px`, tablet (`~768px`), mobile (`375px`), and Tab navigation. | No clipped text or horizontal scroll; visible `:focus-visible` ring; `aria-current="page"` and `aria-label` present. | | `[ ]` | |
| 8.4 | Error & session expiry (`419`) | Expire/clear session cookie and submit a form. | Friendly message asking to refresh/sign in again; no raw HTML/JSON stack trace. | | `[ ]` | |

---

## Bug Log

| Bug ID | Module / Case ID | Severity (`Critical` / `High` / `Medium` / `Low`) | Summary | Steps to Reproduce | Screenshot / Log | Status |
| --- | --- | :---: | --- | --- | --- | :---: |
| BUG-001 | | | | | | Open |
| BUG-002 | | | | | | Open |
| BUG-003 | | | | | | Open |
