# Verify External Activation Using Hybrid `log_connections` + `pg_stat_activity`

**Activation** is recorded once as **Outcome Evidence** on a **Database Resource** and its current **Generation** using a hybrid approach: PostgreSQL 16 `log_connections = on` captures short-lived authenticated external connections (never missing connect → query → disconnect), while `pg_stat_activity` provides live active-session visibility for Database Insights (`H05`). Control-plane, Studio, and health-probe roles/`application_name` values are explicitly excluded from triggering **Activation**.

## Consequences

- `log_statement` must **never** be set to `all` in production/shared nodes because raw SQL and literals are prohibited in ordinary logs and audit events.
- Credential rotation/revocation runs `ALTER ROLE` + `pg_terminate_backend()` and verifies zero surviving active sessions before reporting `revocation_verified`.
