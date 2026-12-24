# Use Dual PostgreSQL 16, Mailpit, RustFS, and RoadRunner for Local Development

Local development runs two separate PostgreSQL 16 instances (`control_plane_pg` and `tenant_plane_pg`), **Mailpit** (local SMTP testing; Brevo SMTP in production), **RustFS** (local S3-compatible object storage for `marko/filesystem-s3`; Cloudflare R2 in production), and persistent **RoadRunner** workers (`marko/roadrunner`).

## Consequences

- Separating `control_plane_pg` and `tenant_plane_pg` enforces the control-plane vs. data-plane trust boundary locally.
- RoadRunner carries its worker protocol on `stdout`: workers must **never** write to `stdout` (logs go via `marko/log` / `stderr` / file).
- Persistent workers must bind fresh `Principal`, `Tenant`, `Project`, and `Generation` context per request and never store tenant state or secrets in singletons.
