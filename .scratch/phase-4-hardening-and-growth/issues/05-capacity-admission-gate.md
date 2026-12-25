# 05 — Scaffold `app/capacity` Admission Gate (`I03`, `DL-912`)

**Labels:** `ready-for-agent`  
**Depends on:** `01`

## Goal
Implement per-node capacity accounting (`P + B + W + M + H <= U`) and operator pause gate (`admission_paused`).

## Scope
- `config/capacity.php` with provisional configurable node defaults (explicitly noting `../docs/` does not lock numeric node caps).
- `AdmissionGateInterface` + `NodeCapacityAdmissionGate` bound in `app/capacity/module.php`.
- Fail-closed rejection when headroom is exhausted, unknown, or `admission_paused` is `true` (`DL-912`).
- Wire `AdmissionGateInterface` into `ProvisioningCoordinator::acceptProvisionRequest()`.

## Acceptance Criteria
- Provisioning rejected cleanly when `P + B + W + M + H > U` or `admission_paused === true`.
- Commercial entitlement / Founding 50 never bypasses the Admission Gate.
- `ContainerBindingsTest` passes.
