# UI/UX Flow Redesign Spec — `utomo.app`

**Status:** Approved via `/grill-with-docs` (2026-12-25)  
**Design reference:** Stitch Canvas [`Utomo DBaaS Platform UI`](https://stitch.google.com/projects/3421437735250324575) (`3421437735250324575`) + repo `DESIGN.md` & `app/ui/resources/css/vega.css` (source of truth for CSS tokens).  
**Package manager:** `pnpm` (never `npm`).

---

## 1. Agreed Decisions

1. **Execution order:** Implement directly from the 5 Stitch screens already generated (`Auth — Sign In`, `Auth — Register`, `Auth — Email Verification`, `Dashboard`, `Dashboard Mobile`) plus `DESIGN.md` / `vega.css` for the remaining screens & modals.
2. **Route & Information Architecture:** Replace the monolithic `/` page and `/#...` anchor links with 6 dedicated authenticated routes plus 3 auth routes and 1 invitation acceptance route (see §2).
3. **Members scope:** Include `/members` (`listMembers`, `inviteMember`, `revokeInvitation`, `updateMemberRole`, `removeMember`) and `acceptInvitation` (`GET /invitations/accept?token=...`) as the final tracer bullet. Defer `Transfer Ownership` UI to a separate dedicated flow.
4. **Feedback model:**
   - Install `vue-sonner` (`<Toaster />` in `AppLayout.vue`) for transient action feedback (`Claim Founding 20`, `Create database`, `Rotate`, `Revoke`, `Suspend`/`Resume`/`Delete`, `Invite member`, `Resend verification`).
   - Use inline `Alert` and field-level error captions for validation (`422`), rate limits (`429`), `Admission Gate` denials (`503`), session/CSRF expiry (`419`), and persistent banners (unverified email).
   - Copy buttons flip icon to checkmark inline — **no toast**.
5. **Dialogs & destructive guardrails:**
   - `Create database` opens a modal `Dialog` (inline `422`/`429`/`503` errors inside the dialog, stays open until accepted or cancelled).
   - `Delete database` requires typing the exact `logical_name` before enabling the solid destructive `AlertDialogAction`.
   - Solid red buttons appear **only** inside confirmation `AlertDialogAction`.
6. **Email verification:** Replace raw JSON `422` on `GET /verify-email?token=...` with an Inertia page `Auth/VerifyEmail.vue` supporting both success and invalid/expired states plus resend action (`POST /email/verification/resend`).
7. **Auth error handling:** Catch `AuthenticationException` / validation errors in `AuthController::login()` and `register()`, re-rendering Inertia `Auth/Login` or `Auth/Register` with HTTP `422` and `errors` props (preserving non-secret fields; generic login message `Invalid email or password.`).
8. **Deleted databases visibility:** Hide `status = 'deleted'` resources from the default `/databases` view; expose them via the status filter (`Active` default, `Deleted`, `All`).
9. **Activity pagination:** Server-side pagination (`25` rows/page) + query string filters (`?outcome=succeeded|denied|failed&action=...`) on `/activity`.
10. **Glossary alignment:** Updated `GLOSSARY.md` (`Admission Gate` now references `Founding 20` instead of `Founding 50`).
11. **Git hygiene:** Keep unpushed local commits `76522ff` and `929ade5` local until this UX implementation is verified and ready to push together.

---

## 2. Route & Page Map

| Route | Method | Page / Action | Notes |
| --- | --- | --- | --- |
| `/login` | `GET` / `POST` | `Auth/Login.vue` | Cross-link to `/register`; inline `errors` + `429`/`419` alerts; spinner `Signing in…` |
| `/register` | `GET` / `POST` | `Auth/Register.vue` | Cross-link to `/login`; inline field errors (`tenantName`, `email`, `password`) |
| `/verify-email` | `GET` | `Auth/VerifyEmail.vue` | Shows verified success + CTA to `/` OR expired/invalid + resend button |
| `/email/verification/resend` | `POST` | JSON / redirect | Rate-limited resend via `EmailVerificationServiceInterface::sendVerificationEmail()` |
| `/` | `GET` | `Dashboard.vue` | Compact overview: banners, `Founding 20` card, 3 summary cards (`Databases`, `Activated`, `Team members`), 5 recent `Redacted Audit Events` + link to `/activity` |
| `/databases` | `GET` | `Databases/Index.vue` | Search by name, status filter (`Active` default / `All` / `Ready` / `Provisioning` / `Suspended` / `Failed` / `Deleted`), table directly on page ground, `Create database` dialog |
| `/databases` | `POST` | JSON `202` | Existing `DashboardController::provisionDatabase()`; `Idempotency-Key` header |
| `/databases/{id}` | `GET` | `Databases/Show.vue` | Connection info (copy-to-checkmark), truthful `Provisioning` vs `Activation` status, `Generation`, `Rotate`/`Revoke` credentials, `Suspend`/`Resume`/`Delete` lifecycle zone, scoped recent audit events |
| `/databases/{id}/{rotate,revoke}` | `POST` | JSON | Existing credential endpoints; UI surfaces real errors via toast/inline |
| `/databases/{id}/{suspend,resume,delete}` | `POST` | JSON | Existing `LifecycleController` endpoints; wired into `Databases/Show.vue` |
| `/databases/{id}/studio` | `GET` | `Studio.vue` | Existing Database Studio (`H01–H05`) under contextual header |
| `/activity` | `GET` | `Activity/Index.vue` | Paginated (25/page) `Redacted Audit Events` with outcome badges & query filters |
| `/members` | `GET` | `Members/Index.vue` | Active members table + pending `Organization Invitation` table + `Invite member` dialog |
| `/members/invitations` | `POST` | JSON / redirect | Calls `TenantMembershipServiceInterface::inviteMember()` |
| `/members/invitations/{id}/revoke` | `POST` | JSON / redirect | Calls `revokeInvitation()` |
| `/members/{principalId}/role` | `POST` | JSON / redirect | Calls `updateMemberRole()` |
| `/members/{principalId}/remove` | `POST` | JSON / redirect | Calls `TenantServiceInterface::removeMember()` |
| `/invitations/accept` | `GET` / `POST` | `Members/AcceptInvitation.vue` | Calls `acceptInvitation()` with clear success/error states |

---

## 3. Navigation Shell (`AppLayout.vue`)

- **Top bar only (no left sidebar):** `56px` height, sticky top, `bg-card`, `border-b border-border`, container `max-w-[1440px]`.
- **Desktop links:** `Dashboard` (`/`), `Databases` (`/databases`), `Activity` (`/activity`), `Members` (`/members`) — real Inertia `<Link>` routes, active state highlighted with `bg-muted text-foreground`.
- **Contextual slot** (on `/databases/{id}` and `/databases/{id}/studio`): divider + monospace `logical_name` + `gen N` (`tabular-nums`) + `StatusBadge`.
- **Mobile (`< 768px`):** Hamburger button opens `shadcn-vue` `Sheet` drawer containing all nav links, plan badge, and `Logout`. Touch targets `>= 44px`.
- **Global `<Toaster />`** mounted once in `AppLayout.vue`.

---

## 4. Feedback, Loading & Error Matrix

| HTTP / State | UI Treatment |
| --- | --- |
| `200`/`201`/`202` mutation | Toast (`success`) + Inertia partial reload; `Rotate` opens `OneTimeCredentialModal` |
| `401` Unauthenticated | Redirect to `/login` (or inline banner on JSON fetch) |
| `403` Forbidden | Inline destructive `Alert` / error toast explaining insufficient role |
| `404` Not Found | Clean minimal not-found state with back link (`/databases`) |
| `409` Conflict | Inline warning/destructive `Alert` explaining stale `Generation` or concurrent update |
| `419` CSRF / Session Expired | Actionable banner with `Refresh page` button |
| `422` Validation | Field-level destructive caption (`FieldError`) under offending input; dialog stays open |
| `429` Rate Limited | Amber `Alert` with retry hint (`Too many requests. Please wait a moment and try again.`) |
| `503` Admission Gate Denied | Explicit capacity/pause `Alert` (clearly independent of `Founding 20` slot) |
| Copy action | Icon flips to checkmark inline for ~2s (**no toast**) |
| Pending action | Button `disabled` + `Spinner` (`data-icon="inline-start"`) + ellipsis label (`Provisioning…`, `Rotating…`, `Signing in…`) |
| Empty state | Icon + plain sentence explaining what's missing + primary CTA |

---

## 5. Implementation Tickets (Tracer Bullets)

1. **Ticket 01 — Auth UX (`Login`, `Register`, `VerifyEmail`, resend):**
   - Add cross-links, Inertia `422` validation error handling in `AuthController`, `429`/`419` alerts, spinner loading states.
   - Build `Auth/VerifyEmail.vue` + `POST /email/verification/resend`.
2. **Ticket 02 — App Shell, Toast & Format Helpers:**
   - Install `vue-sonner` (`pnpm add vue-sonner`) and add `<Toaster />` + mobile `Sheet` nav drawer to `AppLayout.vue`.
   - Add `Dashboard`, `Databases`, `Activity`, `Members` real links.
   - Add shared formatters (`formatTimestamp`, `outcomeBadgeMeta`, API error parser mapping `401`/`403`/`404`/`409`/`419`/`422`/`429`/`503`).
3. **Ticket 03 — `Dashboard` Overview & `Databases` List + `Create Database` Dialog:**
   - Slim `Dashboard.vue` to executive overview (`Founding 20`, 3 summary cards, 5 recent audit events).
   - Build `Databases/Index.vue` with search, status filter (`Active` default hiding `deleted`), empty state, and `CreateDatabaseDialog.vue`.
   - Ensure zero silent failures on `claimFounding50`, `provisionDatabase`, `rotate`, `revoke`.
4. **Ticket 04 — `Database Detail` (`/databases/{id}`) & Lifecycle UI:**
   - Add `GET /databases/{id}` controller action + `Databases/Show.vue`.
   - Connection info card (copy-to-checkmark), `Provisioning` vs `Activation` card, `Rotate`/`Revoke` credentials, `Suspend`/`Resume`/`Delete` (`LifecycleController` wired up with typed-name confirmation on `Delete`), scoped audit events.
5. **Ticket 05 — `Activity` (`/activity`) with Pagination & Filters:**
   - Add `GET /activity` with query-string filters (`outcome`, `action`) and server-side pagination (`25`/page).
   - Build `Activity/Index.vue` with semantic outcome badges (`succeeded`, `denied`, `failed`) and relative+full timestamps.
6. **Ticket 06 — `Members` (`/members`) & `Accept Invitation`:**
   - Add `MembersController` wrapping `TenantMembershipServiceInterface` & `TenantServiceInterface::removeMember()` with CSRF, security headers, rate limiting, and RBAC checks.
   - Build `Members/Index.vue`, `InviteMemberDialog.vue`, and `Members/AcceptInvitation.vue`.
7. **Ticket 07 — Verification & Hygiene:**
   - Add/update Pest feature tests for every new route & error path (`422`, `403`, `404`, `503`).
   - Run full `./vendor/bin/pest` suite and `pnpm build` (must stay 0 errors, 0 warnings).
   - Visually check desktop (`1440px`) + mobile (`390px`), light & dark mode locally.

---

## 6. Out of Scope (This Spec)

- `Transfer Ownership` UI flow (deferred).
- OAuth/OIDC live buttons (remain `Coming Soon` per Phase 4/5 env gating).
- Production Docker build & public deployment (paused until UX verification is complete).
