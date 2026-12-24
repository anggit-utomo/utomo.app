# Use `PA-D02-02` Behind a Pluggable Provisioning Driver for v1

For v1 of `utomo.app`, each tenant database is provisioned as a dedicated database with a least-privilege role inside a shared PostgreSQL cluster (`PA-D02-02`), hidden behind a `ProvisioningDriverInterface` adapter. This keeps memory and CPU overhead viable on small initial VPS candidates while preserving a clean path to container-per-tenant (`PA-D02-04`) or VM-per-tenant (`PA-D02-05`) isolation later.

## Consequences

- Shared-cluster physical streaming replication (`RA-D04-02`) and whole-cluster PITR cannot be promised per database without additional isolation boundaries.
- Every Studio query, migration, and backup operation must strictly scope to the tenant's database, role, and generation—never cluster-wide superuser privileges.
