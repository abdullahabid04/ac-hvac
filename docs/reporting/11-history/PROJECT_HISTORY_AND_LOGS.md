# Project History, Decision Log, Issue Resolution Log & Audit History

**Maintained Since:** 2026-12-08  
**Rule:** Append new dated entries chronologically. Do not erase historical records.

---

## 1. Project Changelog (Reconstructed from Git & Handoffs)

| Date | Commit / Source | Summary |
|---|---|---|
| **2026-11-07** | `f7a2145`, `7e22820`, `DISCOVERY_REPORT.md`, `HANDOVER.md` | Initial Laravel 12 platform build: 8 migrations, 10 Variant-7 Manager Portal screens, Bearer-token Device API (`/api/v1/device/*`), Manager JSON API, local simulator, 34 feature tests. |
| **2026-11-20** | `35facc1`, `prompt.md`, `DEVICE_API_DOCUMENTATION.md` | Switched Device API authentication from Bearer tokens to serial-number-only (`X-Device-Serial` / `device_serial_number`); added `serial_number` to `devices`; wrote `docs/DEVICE_API_DOCUMENTATION.md`. |
| **2026-11-21–25** | `e1d6e2b`, `e170262`, `c41d96c`, `FINAL_REPORT.md` | Added `desired_power_state` & `desired_temperature_setpoint_c` to `ac_units`; added unified `POST /api/v1/heartbeat`; rewrote `acControl` Alpine component for optimistic updates (inadvertently broke `acs/control.blade.php`). |
| **2026-11-30–12-02** | `c67e6d2`, `4850a12`, `8e1173b`, `9799683` | Added `global_polling_settings` table & `/settings/polling`; switched offline threshold to `2×` polling interval; fixed power button & polling issues; rebuilt Vite assets. |
| **2026-12-08** | `c064338` | Committed Bulk Operations, Scheduling & Automation scaffolding (5 migrations, 12 models, 8 enums, 5 policies, 7 controllers, 7 services, 12 Blade views, 2 scheduled commands; 0 tests; compiled views accidentally committed). |
| **2026-12-08** | *(Audit Only)* | Completed full architectural, database, backend, IoT, frontend, Bulk Operations, security, and testing audit; created Project Knowledge Base in `docs/reporting/` and `.agents/rules/project-knowledge.md`. |
| **2026-12-08** | *(Uncommitted Dev)* | Completed Bulk Operations, Scheduling & Automation module (`RM-009`–`RM-016`): resolved all 10 blockers (`B1`–`B10`), integrated `POST /api/v1/heartbeat` with execution tracking, added live AJAX target preview, 7 Operations CSV/PDF reports, Per-AC Executions tab, applied 5 pending migrations to local dev DB `ac_hvac`, built Vite assets, and added 20 new Unit/Feature/E2E tests (`54/54` passing, 242 assertions). |
| **2026-12-10** | *(Uncommitted Dev)* | Simplified Bulk Operations Action Selection & Creation UX: removed standalone Action Catalogue page/routes (`operations/actions/index.blade.php`, `GET/PUT/DELETE/status/duplicate` routes) and obsolete navigation links; moved action selection to the right column of `operations/bulk.blade.php` above "Before you start / Start bulk action"; added compact inline "Create action" modal with AJAX creation and automatic selection; preserved `action_definitions` storage, workflow/schedule compatibility, and capability validation; updated tests (`56/56` passing, 273 assertions) and rebuilt Vite assets. |
| **2026-12-10** | *(Uncommitted Dev)* | Implemented & audited HVAC Device Connectivity, AC Power-State & Power-Failure Management: deterministic `Device::connectivity(?Carbon)`, authoritative `AcUnit::presentedPowerState(?Carbon)` (`Checking` → `AC Unavailable`, `Offline` → `Last known ON/OFF`), row-locked monotonic `DeviceHealthService::recordHeartbeat()`, atomic `detectOfflineDevices()`, server-receipt timestamp protection in `DeviceEventIngestionService::processHeartbeat()`, `connectivity=checking` filter, separated `Last heartbeat` vs `Last confirmed state` across AC cards/details and live Alpine `acControl`, `ManagerController::command()` desired-state persistence, 6 new tests (`62/62` passing, 362 assertions), Vite build, and `docs/reporting/06-features/device-state-management/STATE_MANAGEMENT_IMPLEMENTATION_AUDIT.md`. |

---

## 2. Architecture Decision Log (ADRs)

| ADR | Date | Decision | Status | Source / Evidence |
|---|---|---|---|---|
| **ADR-001** | 2026-11-07 | Modular monolith on Laravel 12 + MySQL 8 + Blade + Tailwind v4 + Alpine.js + Chart.js | **Active** | `DISCOVERY_REPORT.md` D1–D2 |
| **ADR-002** | 2026-11-07 | Explicit opt-in tenant scoping (`BelongsToOrganization::scopeForOrganization`) + Policies instead of global Eloquent scopes | **Active** (requires stricter session-org enforcement) | `DISCOVERY_REPORT.md` D4, `BelongsToOrganization.php` |
| **ADR-003** | 2026-11-07 | Recursive `spaces` table under fixed `sites → buildings → floors`; global AC/IR catalogue | **Active** | `DISCOVERY_REPORT.md` D7 |
| **ADR-004** | 2026-11-07 | Provisional default physical-remote policy = `Disabled`, centralized in `config/hvac.php` | **Active (Provisional)** | `DISCOVERY_REPORT.md` D12, `config/hvac.php:15` |
| **ADR-005** | 2026-11-20 | Serial-number-only device authentication (`X-Device-Serial`), superseding Bearer tokens (D5) | **Active (Security Risk — Revisit for Prod)** | `prompt.md` §3, `AuthenticateDevice.php` |
| **ADR-006** | 2026-11-25 | Separate `ac_units.desired_*` from `ac_state_snapshots` (reported) with unified `POST /api/v1/heartbeat` | **Active (Incomplete Integration with Bulk Ops & Manager API)** | `FINAL_REPORT.md`, `DeviceController::unifiedHeartbeat()` |
| **ADR-007** | 2026-11-30 | Configurable polling interval (`GlobalPollingSetting`, 30–600s) driving `Online` (≤1×) / `Checking` (≤2×) / `Offline` (>2×) | **Active (Needs Tenant Isolation & Caching)** | `GlobalPollingSetting.php`, `Device::connectivity()` |
| **ADR-008** | 2026-12-08 | Shared-hosting cron-driven automation (`hvac:run-schedules`, `hvac:process-executions`) with immutable run snapshots | **Active (Partially Broken — Needs Queue & Snapshot Fixes)** | `routes/console.php`, `ExecutionService.php`, `ScheduleService.php` |

---

## 3. Issue Resolution Log

| Date | Issue | Resolution Status | Evidence |
|---|---|---|---|
| 2026-11-25 | Dashboard ON/OFF & setpoint state lost across refreshes | **Resolved (Web)** / **Open (Manager API)** | `2026_11_21_000900` migration + `AcController::command()` (`ManagerController::command()` still missing `recordDesiredState()`). |
| 2026-11-25 | Frontend controls locked indefinitely awaiting device ack | **Resolved (Inventory cards)** / **Regressed (`acs/control.blade.php`)** | `resources/js/app.js` rewritten; `acs/control.blade.php` left with stale bindings. |
| 2026-12-02 | Polling & power button UI bugs | **Resolved** (commits `4850a12`, `8e1173b`, `9799683`) | Git history; new `partial=1` leakage and `addOpen` bugs remain open. |
| 2026-12-08 | 32 open issues (`ISS-001`–`ISS-032`) identified in full audit | **Open (Audit Only — No Code Modified)** | `docs/reporting/08-quality-and-security/QUALITY_SECURITY_PERFORMANCE_DEBT.md` |

---

## 4. Audit History

| Date | Auditor | Scope | Outcome |
|---|---|---|---|
| **2026-12-08** | Antigravity (Principal Architect Audit Mode) | Full repository audit: all handoffs, 18 migrations, 37 models, 16 enums, 23 controllers, 25 services, 100 routes, all Blade/CSS/JS, firmware, Bulk Operations (§11.1–11.17), live PHPUnit run (34/34 passing), `migrate:status` | Created 18-document Knowledge Base in `docs/reporting/` + `.agents/rules/project-knowledge.md`. Zero application files modified. |
| **2026-12-08** | Antigravity (Independent Post-Operations Re-Audit) | Cold independent verification of uncommitted Operations implementation + Shared Hosting & Deployment Readiness audit + UI Verification Matrix + Manual/Hardware checklists; re-ran PHPUnit (`54/54`, `242` assertions) and `migrate:status` (`18/18` Ran) | Verified core `B1`–`B3`/`B5`/`B8`/`B9` fixes; uncovered 10 new edge-case/UI/shared-hosting findings (`ISS-033`–`ISS-042`) and 2 overstated test names; added 2 specialist docs and reconciled all reporting matrices. Zero application files modified during re-audit. |
