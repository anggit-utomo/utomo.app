# Use Granular Per-Domain Marko Modules Under `app/`

Application code is organized into granular, self-contained Marko modules under `app/` (each setting `extra.marko.module: true` in its `composer.json`) rather than three large pillar modules. Vertical Slice #1 creates `app/identity`, `app/tenancy`, `app/billing`, `app/audit`, `app/provisioning`, and `app/ui`; later slices add `connectivity`, `replication`, `backup`, and `studio-*` modules.

## Consequences

- Composer and module boundaries enforce clear ownership and prevent cross-domain authority leakage.
- Each module carries its own `composer.json`, `module.php`, and Pest test suite.
