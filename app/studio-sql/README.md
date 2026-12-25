# app/studio-sql

Bounded single-statement PostgreSQL SQL Workspace (`H04`). Defaults to `SET TRANSACTION READ ONLY`, enforces `statement_timeout` and row caps, and records `statement_sha256` with zero raw SQL or rows in audit logs.
