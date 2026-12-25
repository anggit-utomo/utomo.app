# 06 — Staged Founding 20 Rollout Runbook (`5 → +5 → +10`)

**Labels:** `ready-for-agent`  
**Depends on:** `05`

## Goal
Define operational rollout waves, pause-gate criteria, feedback intake, and Go/Defer/Revise acceptance for Founding 20.

## Acceptance Criteria
- `docs/runbooks/founding-20-rollout.md` documents Wave 1 (`5`), Wave 2 (`+5 = 10`), and Wave 3 (`+10 = 20`) with explicit health/headroom checks between waves.
- Defines exact triggers to flip `CAPACITY_ADMISSION_PAUSED=true`.
- Tracks 120 subscription-month max cash burden and feedback intake independently of speculative future MRR.
