# 07: End-to-end verification, build check & visual QA

**What to build:** The entire redesigned UI/UX flow is verified across backend feature tests, frontend production build, and local visual checks on desktop and mobile in both light and dark modes before pushing or resuming deployment preparation.

**Blocked by:** 01: Auth UX & Email Verification flow, 03: Dashboard overview, Databases list & Create Database dialog, 04: Database Detail & Lifecycle actions, 05: Activity page with outcome badges, filters & pagination, 06: Members, Organization Invitations & Accept Invitation flow

**Status:** ready-for-agent

- [ ] Pest feature tests cover the new routes and key error paths (`403`, `404`, `422`, `429`, `503`), including auth errors, verification resend, database detail/lifecycle, activity pagination/filtering, and membership RBAC.
- [ ] The full Pest test suite passes.
- [ ] `pnpm build` completes with zero errors and zero warnings.
- [ ] Desktop (`1440px`) and mobile (`390px`) layouts are visually checked in both light and dark modes with no horizontal overflow, no nested bordered tables inside cards, and legible contrast throughout.
- [ ] The two earlier local commits remain intact and the working tree is ready to push cleanly once approved.
