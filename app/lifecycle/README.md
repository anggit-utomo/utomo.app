# app/lifecycle

Database lifecycle module for `utomo.app`:

- `suspend()`: disables role `LOGIN`, terminates active sessions, sets `status = 'suspended'`.
- `resume()`: re-enables role `LOGIN` strictly from `suspended` (never from `deleted`).
- `delete()`: creates durable `Operation Intent`, terminates active sessions, drops DB & role, verifies absence in `pg_database` / `pg_roles`, sets `status = 'deleted'`, and records `reclamation_verified` evidence.
