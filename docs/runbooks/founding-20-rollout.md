# Staged Founding 20 Rollout Runbook (`5 → +5 → +10 = 20`)

Governing policy (`ADR 0010`): **Founding 20** is permanently capped at **20 eligible Tenants** (6 free Pro months, maximum **120 subscription-months total**, no automatic paid conversion).

## Rollout Waves

| Wave | New Slots | Cumulative | Gate Required Before Opening Next Wave |
| --- | --- | --- | --- |
| **Wave 1** | `5` | `5 / 20` | `docs/runbooks/evidence-gate.md` signed off; 72h clean uptime, zero isolation incidents, verified external `Activation` + Brevo SMTP. |
| **Wave 2** | `+5` | `10 / 20` | Node headroom `P + B + W + M + H <= U` confirmed with >= 30% free buffer; error rate & support load stable. |
| **Wave 3** | `+10` | `20 / 20` | Sustained stability across Waves 1–2; revocation & lifecycle drills clean. |

> Slots beyond `20` are **hard-blocked** both by `Founding50Allocator::MAX_SLOTS = 20` and PostgreSQL `CHECK ("slot_number" BETWEEN 1 AND 20)`.

## Pause Gate Triggers (`DL-912`)
Immediately set `CAPACITY_ADMISSION_PAUSED=true` in `.env.production` and restart `app` if **any** of the following occurs:
- Any suspected cross-tenant leakage, unauthorized access, or failed revocation check.
- `node-1` projected usage exceeds ~70% of usable RAM/disk budget (`ADR 0011` trigger to plan VPS #2).
- Sustained elevated 5xx rates, RoadRunner worker crashes, or Redis/Control PG outages.
- Unresolved Brevo SMTP delivery failures blocking email verification.

## Feedback Intake & Unit Economics
- Track bugs, Studio friction, and feature requests per wave (redacting customer SQL, rows, and credentials).
- Evaluate **120 free Pro subscription-months** actual cash/VPS/support burden independently of speculative future MRR (`DL-959`).
- Decide **Go / Defer / Revise** for Phase 6 (horizontal multi-node VPS + live R2 backup CLI + live OIDC) using measured headroom and real operator load.
