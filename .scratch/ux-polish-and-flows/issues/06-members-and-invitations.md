# 06: Members, Organization Invitations & Accept Invitation flow

**What to build:** Tenant owners and admins can manage workspace collaboration on a dedicated Members page—listing active members, inviting new members by email with a scoped role (`admin` or `member`), revoking pending invitations, updating member roles, and removing members—while invited principals can accept an Organization Invitation through a dedicated confirmation page. Transfer Ownership UI remains out of scope.

**Blocked by:** 02: App shell, mobile drawer, toast & shared helpers

**Status:** ready-for-agent

- [ ] Members page lists active members with clear role badges (`Owner`, `Admin`, `Member`), clearly distinguishing ownership/Payer authority from invited roles.
- [ ] Pending and expired Organization Invitations are listed with role, expiry timestamp (`tabular-nums`), status badge, and a revoke action.
- [ ] `Invite member` opens a dialog validating email and role (`admin` or `member`), clearly stating that accepting an invitation never transfers ownership or Payer responsibility, and displaying `422`/`403` errors inline.
- [ ] Authorized actors can update a member's role or remove a member with confirmation; unauthorized actions return and display explicit `403` feedback.
- [ ] All membership mutations enforce CSRF protection, security headers, and rate limiting.
- [ ] Opening an invitation link renders an Accept Invitation page that accepts the token cleanly and shows clear success or invalid/expired error states.
