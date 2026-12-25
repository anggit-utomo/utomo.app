# 02: App shell, mobile drawer, toast & shared helpers

**What to build:** The authenticated app shell uses real top-level routes (`Dashboard`, `Databases`, `Activity`, `Members`) with no left sidebar, adds a responsive slide-over drawer for mobile viewports, mounts a global toast notification container for transient feedback, and provides shared helpers for copy-to-checkmark buttons, timestamp formatting, audit outcome badges, and consistent HTTP error parsing.

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

- [ ] Top navigation bar links to real routes: `Dashboard`, `Databases`, `Activity`, and `Members`, highlighting the active route.
- [ ] On mobile viewports (`< 768px`), a menu button opens a slide-over drawer containing all navigation links, the plan badge, and Logout, with touch targets at least `44px` tall.
- [ ] The contextual database header slot continues to show logical name, generation (`tabular-nums`), and status badge when viewing a database or Studio.
- [ ] A global toast container (`vue-sonner`) is mounted once in the app shell for transient action feedback.
- [ ] A reusable copy control flips its icon to a checkmark inline without firing a toast.
- [ ] Shared helpers format relative + full ISO timestamps, map audit outcomes (`succeeded`, `denied`, `failed`) to semantic status badges, and map HTTP error codes (`401`, `403`, `404`, `409`, `419`, `422`, `429`, `503`) to clear user-facing messages.
