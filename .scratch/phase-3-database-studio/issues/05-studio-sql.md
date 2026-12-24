# 05 — Scaffold `app/studio-sql` (`H04`)

**Labels:** `ready-for-agent`  
**Depends on:** `01`

## Goal
Create `app/studio-sql` module for bounded, single-statement user-authored SQL execution with redacted auditing.

## Scope
- Default execution mode: `read_only` (`SET TRANSACTION READ ONLY`).
- Explicit `read_write` switch required for DML/DDL mutations.
- Single-statement per execution in beta (reject multi-statement inputs loudly to avoid ambiguous partial commits).
- Enforce `SET LOCAL statement_timeout` and row-cap truncation from `StudioLimits`.
- Record `Redacted Audit Event` with `statement_sha256`, `mode`, `duration_ms`, `row_count`, `outcome` — strictly **zero** raw SQL, literals, parameters, or rows.

## Acceptance Criteria
- `INSERT`/`CREATE`/`DROP` fails under `read_only` mode at PostgreSQL level (not just text regex).
- Multi-statement SQL is rejected loudly.
- Long-running query hits `statement_timeout`.
- Audit row contains `statement_sha256` and never raw SQL or row values.
- `ContainerBindingsTest` passes.
