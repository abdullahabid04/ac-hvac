# Prioritized Implementation Roadmap & Remaining Tasks

**Audit Date:** 2026-12-08  
**Note:** This roadmap is strictly a **planning artifact**. No tasks below have been implemented during this audit.

---

## Phase 1 — Critical Security, Data Integrity & Core Regressions (Immediate)

| Task ID | Description | Priority | Depends On | Affected Modules | Acceptance Criteria |
|---|---|---|---|---|---|
| **RM-001** | Fix cross-device/cross-tenant `AcCommand` IDOR in `Api\DeviceController::acknowledge()` & `transmissionResult()` | Critical | — | `Api\DeviceController`, `DeviceEventIngestionService` | Scoped lookup by `device_id` + `organization_id` before `ingest()`; duplicate `event_id` cannot leak other tenant's command; uniform 404; covered by feature test. |
| **RM-002** | Isolate `PollingSettingsController` / `GlobalPollingSetting` from cross-tenant writes & cache `getInterval()` | Critical | — | `PollingSettingsController`, `GlobalPollingSetting`, `Device` | Per-org or super-admin-gated setting; `AuditService` log added; `getInterval()` cached (eliminates N+1 in `Device::connectivity()`). |
| **RM-003** | Gate hardcoded demo login credentials behind `local` env & fix `README.md` merge conflict + `.gitignore` for compiled views | High | — | `auth/login.blade.php`, `README.md`, `.gitignore` | Login form empty in non-local envs; `README.md` clean; compiled views untracked. |
| **RM-004** | Fix `Api\ManagerController::command()` to persist `ac_units.desired_*` (parity with `AcController::command()`) | High | — | `Api\ManagerController`, `AcCommandService` | Issuing command via `/api/v1/acs/{ac}/commands` updates `desired_power_state`/`desired_temperature_setpoint_c` and appears in `POST /api/v1/heartbeat`. |
| **RM-005** | Fix standalone AC Control Panel (`acs/control.blade.php`) & `AcController::control()` Alpine bindings | High | — | `acs/control.blade.php`, `AcController`, `resources/js/app.js` | No undefined Alpine properties; rocker & setpoint dial work end-to-end; reported vs desired state displayed accurately. |
| **RM-006** | Fix AC Inventory regressions (`addOpen` undefined, `partial=1` sort/pagination leak, stale double-count, dial ring mismatch, `data-sending` CSS) | High | — | `acs/index.blade.php`, `acs/partials/results.blade.php`, `resources/js/app.js`, `resources/css/app.css` | Add AC modal opens cleanly; sorting/pagination after AJAX never leaks `partial=1`; summary counts accurate; dial matches `desiredSetpoint`. |
| **RM-007** | Fix `UsageAggregationService::rebuildForAc()` org-wide rebuild bottleneck & JSON decode bugs in `averageSetpoint()`, `setpointSeries()`, `ReportService::stateHistory()` | High | — | `UsageAggregationService`, `AcStateProjectionService`, `ReportService` | Heartbeat rebuilds only the single AC (or defers to cron); `averageSetpoint()`/`setpointSeries()` decode JSON and return real values; unit tests pass. |
| **RM-008** | Fix broken Eloquent relations (`Site::floors/spaces`, `Building::spaces`) & `AcUnit::hasPendingDesiredStateChange()` | High | — | `Site`, `Building`, `AcUnit` | All model relations execute valid SQL; `hasPendingDesiredStateChange()` accurately compares `'on'/'off'` vs `PowerState::KnownOn/KnownOff`. |

---

## Phase 2 — Bulk Operations, Scheduling & Automation Stabilization (COMPLETED 2026-12-08)

| Task ID | Description | Status | Verification |
|---|---|---|---|
| **RM-009** | Fix Multi-AC Idempotency Key Collision (`B1`) & add run lock in `ExecutionService::advance()` | **Completed** | `BulkExecutionHeartbeatAndRetryTest` |
| **RM-010** | Fix Shared-Hosting Queue Delivery (`B8`) (`sync_publish` + scheduled `queue:work --stop-when-empty`) | **Completed** | `BulkExecutionHeartbeatAndRetryTest` |
| **RM-011** | Integrate `POST /api/v1/heartbeat` with `ExecutionItem` Delivery & Confirmation (`B2`) + Opposite Report Handling (`B3`) | **Completed** | `BulkExecutionHeartbeatAndRetryTest`, `OperationsEndToEndAndReportingTest` |
| **RM-012** | Fix Automatic & Manual Retry Engine (`B4`, `B5`) & render `$item->attempts` in UI | **Completed** | `BulkExecutionHeartbeatAndRetryTest` |
| **RM-013** | Fix Workflow Snapshot Execution (`B6`), Failure Policy Semantics, Duplicate/Status/Edit/Reorder & Run History | **Completed** | `ActionCatalogueAndWorkflowsTest` |
| **RM-014** | Fix Scheduling Misfire Catch-Up Burst, `Skip` Policy, Same-Day `once` & Org Timezone Recalculation (`B7`) | **Completed** | `SchedulePlannerTest`, `SchedulingAndTimezoneTest` |
| **RM-015** | Complete Bulk Ops Missing UI/Backend Features (Live Target Preview, Operations CSV/PDF Reports, Per-AC History tab, Group Multi-Remove/Archive, Action Status/Duplicate, Dev Migrations Applied) | **Completed** | `AcGroupsAndTargetsTest`, `OperationsEndToEndAndReportingTest`, `php artisan migrate:status` |
| **RM-016** | Build comprehensive Bulk Operations, Workflows, Schedules, Retries & E2E test suite (§11.17) | **Partially Completed** (`20` tests passing; depth gaps moved to `RM-023`) | `54/54` PHPUnit tests passing (242 assertions) |

---

## Phase 2B — Operations Edge-Case Fixes, UI Wiring & Test Depth (Next Immediate Priority)

| Task ID | Description | Priority | Depends On | Affected Modules | Acceptance Criteria | Hardware Needed? |
|---|---|---|---|---|---|---|
| **RM-021** | Fix `ExecutionService` edge-case bugs (`ISS-036`, `ISS-037`, `ISS-038`, `ISS-039`) | High | — | `ExecutionService` | `isObsoleteForAc()` closes 1s blind spot; `retryItem()` rejects `Cancelled` runs & calls `finalizeIfResolved()`; `reconcileFromUnifiedHeartbeat()` ignores `Cancelled` runs & uses per-run `Cache::lock`; non-unified `AwaitingConfirmation` has timeout. | No |
| **RM-022** | Complete remaining Operations UI controls (`ISS-033`, `ISS-034`, `ISS-035`) & active-status validation | Medium | RM-021 | `workflows/show.blade.php`, `actions/index.blade.php`, `schedules/_form.blade.php`, `runs/show.blade.php`, `BulkActionController`, `ScheduleController` | Edit Step modal wired to `workflows.steps.update`; Archive buttons on Actions & Workflows; `run_type` triggers preview; `runs/show` title reads snapshot & hides Retry on `Cancelled`; enforce `status=active` on bulk/schedule target definitions. | No |
| **RM-023** | Close Operations test depth gaps (`B10` follow-up) & fix 2 misleading test names | High | RM-021, RM-022 | `tests/Feature/Operations/*` | Add explicit tests for `reorderSteps`, `updateStep` (action step), `isObsoleteForAc()` (auto-retry skip + manual block), `cancel()`, `MisfirePolicy::WithinWindow`/`RunOnce`, `overlap_policy=skip`, multi-tick `batch_size`, Operations cross-tenant 403/404, and console commands `hvac:run-schedules`/`hvac:process-executions`. | No |
| **RM-024** | Shared-Hosting Pre-Production Hardening (`ISS-040`, `ISS-041`, `ISS-042`) | Critical (for Prod) | — | `routes/console.php`, `UsageAggregationService`, `OnDurationCalculator`, `public/.htaccess`, `.env.example`, `ReportService` | Short `withoutOverlapping(5)` locks; bounded `stateHistory` query in `OnDurationCalculator`/`UsageAggregationService`; scheduled expired-report file pruning; HTTPS redirect & prod `.env` template; concrete Namecheap Stellar cPanel/cron/backup/rollback runbook. | No |

---

## Phase 3 — Remaining Core Tests, Security Hardening & Firmware (Deferred)
| **RM-017** | Build missing core tests (`POST /api/v1/heartbeat`, Manager API, Locations, `OnDurationCalculator`, `UsageAggregationService`, full policy hierarchy, `Storage::fake()`) | High | RM-001..008 | `tests/Feature/*`, `tests/Unit/*` | Zero untested core controllers/services; `ReportsTest` leaves no stray files in `storage/app/`. |
| **RM-018** | Security & DB Hardening (Production device auth upgrade, soft-delete unique index fix, active `device_assignments` unique guard, `UpdateAcUnitRequest` & `GenerateReportRequest` org validation, multi-org session enforcement) | High | RM-001, RM-002 | Migrations, Policies, FormRequests, `AuthenticateDevice` | Per-device secret auth designed/deployed; soft-deleted group/action/workflow names reusable; cross-tenant checks enforced against active session org. |
| **RM-019** | Firmware (`Gree_AIRWISE_PRO_004.ino`) Rewrite & `DEVICE_API_DOCUMENTATION.md` Update | Medium | RM-011 | `docs/Gree_AIRWISE_PRO_004.ino`, `docs/DEVICE_API_DOCUMENTATION.md` | Compilable ESP32 firmware using `POST /api/v1/heartbeat` with TLS verification; API docs updated to match live endpoints & thresholds. |
| **RM-020** | Accessibility, UI Polish & Dead Code Cleanup | Low | RM-005, RM-006 | `resources/views/*`, `resources/css/app.css`, `resources/js/app.js` | Modal ARIA/Escape, `40px` touch targets, remove unused `page-header`/`confirmAction`/`axios`/CSS. |
