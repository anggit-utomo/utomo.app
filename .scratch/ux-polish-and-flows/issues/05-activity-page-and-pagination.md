# 05: Activity page with outcome badges, filters & pagination

**What to build:** Developers can inspect the complete append-only stream of Redacted Audit Events on a dedicated Activity page with semantic outcome badges, human-readable relative timestamps (with exact ISO on hover), query-string filters for outcome and action, and server-side pagination of 25 rows per page.

**Blocked by:** 02: App shell, mobile drawer, toast & shared helpers

**Status:** ready-for-agent

- [ ] Activity page renders Redacted Audit Events in a table directly on the page ground (no nested bordered card wrapper).
- [ ] Outcome values (`succeeded`, `denied`, `failed`) render as distinct semantic status badges, never raw unstyled strings.
- [ ] Timestamps display human-friendly relative text with the full ISO value available on hover and `tabular-nums` alignment.
- [ ] Users can filter by outcome and action via URL query parameters so filtered views are bookmarkable and reload cleanly.
- [ ] Server-side pagination displays 25 rows per page with controls placed outside and below the table surface.
- [ ] Empty and zero-filter-match states clearly explain what is missing and offer a quick way to reset filters.
