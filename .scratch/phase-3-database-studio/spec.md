# Phase 3 — Database Studio (`H01–H05` + Vega Top Menu + CodeMirror 6)

**Status:** Ready for Ticket-by-Ticket Implementation  
**ADRs:** [0008-studio-agent-connection-model.md](../../docs/adr/0008-studio-agent-connection-model.md)  
**Historical Sources:** `../docs/project_files/PaaS - PostgreSQL/{DATABASE_EXPLORER,SCHEMA_TABLE_MANAGEMENT,DATA_EDITOR,SQL_WORKSPACE,DATABASE_INSIGHTS,DATABASE_STUDIO_CLOSURE,SUBSCRIPTION_QUOTA_MANAGEMENT,F04_APPROVAL_RECORD_v0.1.0}.md`

## Source-of-Truth Notes (From `../docs/`)

- **Locked policy in `../docs/`:**
  - Separated **Authority Modes**: `Explorer` (`H01`), `Schema` (`H02`), `Data` (`H03`), `SQL` (`H04`), `Insights` (`H05`). No cross-mode privilege inheritance.
  - **Free tier excludes read replicas** (`DL-381`, `DL-535`); conditional Pro eligibility for replication metrics/features.
  - **Founding 50:** first 50 eligible, 6 free Pro months, max 300 subscription-months, no automatic paid conversion (`DL-527`, `DL-528`).
  - **Commercial vs safety separation:** no tier/quota exception overrides non-compensatory safeguards (`DL-522`, `DL-530`, `DL-532`).
  - **Redacted audit:** zero raw SQL, literals, parameters, customer rows, or credentials in `audit_events` / logs.
  - **Activation exclusion:** `utomo_studio_agent` and `application_name=utomo-studio` never trigger `Activation`.
  - **Truthful metrics:** `H05` distinguishes `0` vs `absent` / `stale` / `denied` / `unknown`.
- **Explicitly NOT locked in `../docs/` (configurable defaults in `config/studio.php`):**
  - Exact numeric `statement_timeout` and row-limit caps per tier. Defaults below are **provisional configurable beta defaults** (`free`: `5s` / `100` rows; `pro` & `founding_50`: `15s` / `1000` rows), easily tuned in `config/studio.php` without changing domain code.

## Scope & Architecture

### 5 Granular Marko Modules
1. `app/studio-explorer/` (`H01`) — Scoped metadata discovery (schemas, tables, views, columns, indexes, constraints); no global catalog enumeration.
2. `app/studio-schema/` (`H02`) — Structured DDL with dependency/impact preview, default `RESTRICT`, and deferral when dependency scope is unknown or cascading.
3. `app/studio-data/` (`H03`) — Bounded row browsing (filter/sort/pagination) + `INSERT`/`UPDATE`/`DELETE` **only** when a stable unique row key is verified; read-only otherwise.
4. `app/studio-sql/` (`H04`) — Single-statement user-authored SQL execution with `SET TRANSACTION READ ONLY` default, explicit `read_write` switch, `statement_timeout`, row limit, `statement_sha256` redacted audit.
5. `app/studio-insights/` (`H05`) — Scoped `pg_stat_activity` (`datname = <tenant_db>`), DB size, connection count, backup/replication status (Pro-eligible only per `DL-381`), truthful metric states.

### Shared Foundation & UI
- `utomo_studio_agent` connection/grant helper in `app/provisioning` (or shared contract consumed by all 5 Studio modules) implementing ADR `0008`.
- `config/studio.php` with `StudioLimits` seam (`free` vs `pro` / `founding_50`).
- `AppLayout.vue` in `app/ui`: **clean top menu (no sidebar)**, **`max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8`**, strictly using `vega.css` tokens (`--vega-ground`, `--vega-surface`, `--vega-border`, `--vega-ink`, `--vega-weight: 400`, `--vega-radius: 10px`, `:focus-visible`).
- Unified page `/databases/{id}/studio` with 5 tabs (`Explorer`, `Schema`, `Data`, `SQL` with **CodeMirror 6**, `Insights`).

## Ticket Breakdown
- `01` — Studio Agent Connection Model (`ADR 0008`), `config/studio.php`, `StudioLimits`, and lifecycle grant/revoke hooks.
- `02` — Scaffold `app/studio-explorer` (`H01`) + Pest unit/PG16 tests.
- `03` — Scaffold `app/studio-schema` (`H02`) with `RESTRICT` default & dependency preview + tests.
- `04` — Scaffold `app/studio-data` (`H03`) with verified unique row key guard + tests.
- `05` — Scaffold `app/studio-sql` (`H04`) with read-only default, single-statement guard, timeout/row caps & redacted audit + tests.
- `06` — Scaffold `app/studio-insights` (`H05`) with scoped `pg_stat_activity` & truthful metric states (`0` vs `absent`/`stale`/`denied`/`unknown`) + tests.
- `07` — `AppLayout.vue` (clean top menu, `max-w-[1440px]`, Vega tokens), `/databases/{id}/studio` Inertia routes/controllers, `CodeMirror 6` SQL Editor, and `ContainerBindingsTest` + Pest/build verification.
