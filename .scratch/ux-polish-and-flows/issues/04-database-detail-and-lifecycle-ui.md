# 04: Database Detail & Lifecycle actions

**What to build:** Each Database Resource has a dedicated Detail page that shows copyable connection details, truthfully separates Provisioning status from Activation (noting Studio-only activity never qualifies), displays Generation metadata, exposes credential rotation and revocation, wires up existing suspend/resume/delete lifecycle endpoints (requiring exact logical name confirmation before deleting), and lists audit events scoped to that database.

**Blocked by:** 02: App shell, mobile drawer, toast & shared helpers, 03: Dashboard overview, Databases list & Create Database dialog

**Status:** ready-for-agent

- [ ] Clicking a database name on Databases navigates to its Detail page showing breadcrumb, monospace logical name, generation (`tabular-nums`), status badge, activation badge, and `Open Studio` action (enabled only when `ready`).
- [ ] Connection details card displays host, port, database name, role, SSL mode, and masked connection URI with inline copy-to-checkmark buttons, plus a note that passwords are revealed only once.
- [ ] Status card explicitly distinguishes Provisioning verification from Activation (first qualifying external PostgreSQL connection; Studio-only activity never counts).
- [ ] Credential actions trigger `Rotate credentials` (revealing the one-time credential modal) and `Revoke credentials` (confirming via AlertDialog), with loading states and visible error handling.
- [ ] Lifecycle zone exposes `Suspend database` (when `ready`), `Resume database` (when `suspended`), and `Delete database` (AlertDialog requiring typed exact logical name before enabling the solid destructive confirm button), all wired to the existing lifecycle backend endpoints.
- [ ] Recent redacted audit events scoped to that database appear on the Detail page; invalid or unauthorized database IDs show a clean not-found state with a link back to Databases.
