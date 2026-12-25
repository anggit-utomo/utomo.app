# 03: Dashboard overview, Databases list & Create Database dialog

**What to build:** The Dashboard becomes a compact workspace overview showing status banners, Founding 20 status, three summary cards, and the five latest redacted audit events. The full list of Database Resources moves to its own Databases page with search, status filtering (hiding deleted databases by default), and a modal Create Database dialog that reports validation, rate-limit, and Admission Gate errors inline. Every mutation provides honest loading states and visible error feedback.

**Blocked by:** 02: App shell, mobile drawer, toast & shared helpers

**Status:** ready-for-agent

- [ ] Dashboard displays conditional banners for unverified email (with resend action) and paused Admission Gate, the Founding 20 card, three summary cards (`Databases`, `Activated`, `Team members`), and the 5 most recent redacted audit events with a link to `Activity`.
- [ ] Databases page lists Database Resources directly on the page ground (no nested bordered table inside a bordered card) with search by name and status filter (`Active` default hiding `deleted`, plus `Deleted` and `All`).
- [ ] Clicking `Create database` opens a modal dialog focused on logical name, disables submit with a spinner while pending, displays `422`/`429`/`503` errors inline inside the dialog, and closes with a success toast on `202 Accepted`.
- [ ] `Claim Founding 20 slot`, `Rotate credentials`, and `Revoke credentials` show loading states and never fail silently on non-2xx responses (surfaces toast or inline alert).
- [ ] Empty Databases list shows an actionable empty state with a primary CTA to create the first database.
