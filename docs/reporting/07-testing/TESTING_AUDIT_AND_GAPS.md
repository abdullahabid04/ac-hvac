# Testing Architecture, Execution Report & Prioritized Gaps

**Audit Date:** 2026-12-08  
**Runtime:** PHP 8.2.29 · PHPUnit 11.5.57 · Laravel 12.71.0

---

## 1. Test Configuration & Safety Profile

- **`phpunit.xml`:** Defines `Unit` (`tests/Unit`) and `Feature` (`tests/Feature`) suites; sets `APP_ENV=testing`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`. SQLite `:memory:` lines are commented out.
- **`.env.testing`:** Targets isolated MySQL database `ac_hvac_test` on `127.0.0.1:3306` (completely separate from dev DB `ac_hvac` and production). Sets `HVAC_SIMULATOR_AUTO_RESPOND=false`.
- **Minor Side-Effect Caveat:** `ReportsTest` writes directly to `Storage::disk('local')` (`reports/test.csv`, `reports/secret.pdf`, generated PDFs/CSVs) without `Storage::fake('local')`. (`storage/app/` is gitignored.)

---

## 2. Live Test Execution Report (Updated 2026-12-10 after Device State Management Implementation)

**Command:** `php vendor/bin/phpunit --testdox` (executed against isolated `ac_hvac_test`)  
**Exit Code:** `0`  
**Result:** **`OK (62 tests, 362 assertions)`** in `23.414s` (Memory: `70.00 MB`)

*(Previous baselines: 56 tests / 273 assertions after Bulk Ops UX simplification; 54 tests / 242 assertions after Operations implementation; 34 tests / 81 assertions initial baseline.)*

| Suite / File | Tests | Passed | Failed | Key Coverage |
|---|---:|---:|---:|---|
| `tests/Unit/SchedulePlannerTest.php` | 6 | 6 | 0 | Once/daily/weekly/monthly arithmetic, UTC conversion, DST preservation, Feb 28 clamping, deterministic `occurrenceKey` |
| `tests/Feature/DeviceStateManagementTest.php` *(NEW)* | 6 | 6 | 0 | Connectivity `Online`/`Checking`/`Offline` exact `T`/`2T` boundaries (`30s`/`300s`/`600s`), immediate recovery, unsynced clock & monotonic heartbeat protection, atomic offline detection + 5-min cron granularity, `presentedPowerState()` matrix, offline supersession & temperature retention, AC cards/details & `checking` filter |
| `tests/Feature/Operations/AcGroupsAndTargetsTest.php` | 2 | 2 | 0 | Group CRUD, cross-location membership, multi-remove, archive, live AJAX target preview, dynamic membership vs immutable snapshot |
| `tests/Feature/Operations/ActionCatalogueAndWorkflowsTest.php` | 5 | 5 | 0 | Standalone Action Catalogue routes removed (405/404), inline JSON/form action creation & validation (duplicate name, setpoint bounds), Bulk Ops empty state/preselection/execution, inactive action workflow guard, workflow duplicate/step edit, immutable `config_snapshot` execution after delete, `stop_on_failure` |
| `tests/Feature/Operations/BulkExecutionHeartbeatAndRetryTest.php` | 3 | 3 | 0 | Multi-AC independent commands (B1), sync publish (A3), unified heartbeat delivery + opposite report stays pending + confirmation, auto/manual retries & safeguards, temp supersession |
| `tests/Feature/Operations/SchedulingAndTimezoneTest.php` | 4 | 4 | 0 | Past `once` rejected, `MisfirePolicy::Skip` + no catch-up burst, org timezone change recalculation, dynamic scheduled group targeting |
| `tests/Feature/Operations/OperationsEndToEndAndReportingTest.php` | 2 | 2 | 0 | Full E2E bulk group → heartbeat → CSV/PDF reports → per-AC history; full E2E scheduled workflow → transient failure → auto-retry → completion → reports |
| `tests/Feature/AcTest.php` | 6 | 6 | 0 | Inventory render, AC details tabs, AC create, unvalidated profile control guard, command lifecycle, invalid setpoint 422 |
| `tests/Feature/AnalyticsTest.php` | 2 | 2 | 0 | `/analytics` render, manual `AcDailyUsage` row render (smoke only) |
| `tests/Feature/AuthTest.php` | 5 | 5 | 0 | Login page, valid login redirect, invalid password, logout auth guard, guest redirect |
| `tests/Feature/DeviceApiTest.php` | 5 | 5 | 0 | `X-Device-Serial` valid/invalid/missing on `/device/heartbeat`, `/device/state`, `/device/events` idempotency |
| `tests/Feature/NotificationsTest.php` | 4 | 4 | 0 | Tenant-scoped list, mark read, mark all read, cross-org 404 |
| `tests/Feature/PolicyTest.php` | 5 | 5 | 0 | Default disabled, org override, AC override, org→space inheritance, `/settings/policy` update |
| `tests/Feature/ReportsTest.php` | 4 | 4 | 0 | PDF generation, CSV generation, download, cross-org 404 |
| `tests/Feature/TenantIsolationTest.php` | 3 | 3 | 0 | Cross-org AC show 403, scoped inventory, cross-org command 403 |
| **Total** | **62** | **62** | **0** | **Device state management, Operations module & core portal covered; Locations, Manager API & Analytics unit tests remain deferred** |

---

## 3. Independent Test Quality Findings (2026-12-08 Re-Audit)

A cold inspection of the 6 new Operations test files (`20` tests) found **2 misleading test names** and several untested branches:
1. **`ActionCatalogueAndWorkflowsTest::test_workflow_duplication_step_edit_reorder_and_immutable_snapshot_execution` (`:129-210`):** Never calls `POST /operations/workflows/{workflow}/steps/reorder`, and only edits a `delay` step (never an `action` step).
2. **`BulkExecutionHeartbeatAndRetryTest::test_command_supersession_for_set_temperature_and_obsolete_retry_protection` (`:220-237`):** Never tests `ExecutionService::isObsoleteForAc()`, `markSkippedObsolete()`, or `retryItem()` obsolete-state rejection — only tests `AcCommandService::create()` supersession.
3. **Untested Operations Paths (0 Coverage):** Cross-tenant HTTP isolation across all `/operations/*` endpoints; `ExecutionService::cancel()`; multi-tick bounded `batch_size` dispatch; `FailurePolicy::ContinueAndReport` with a failing step; `StepCompletion::Delivered`; `MisfirePolicy::WithinWindow`, `MisfirePolicy::RunOnce`, and `overlap_policy=skip`; `BulkActionController::store` with `filter`/`manual`; `ExecutionRunController::retryItem`/`cancel`; console commands `hvac:run-schedules` and `hvac:process-executions`.

See [MANUAL_AND_HARDWARE_VERIFICATION_CHECKLIST.md](MANUAL_AND_HARDWARE_VERIFICATION_CHECKLIST.md) for browser UI and physical ESP32/IR verification checklists.

---

## 4. Prioritized Testing Gap Register

| Priority | Module / Feature | Missing Test Types | Risk | Recommended Test Cases |
|---|---|---|---|---|
| **Critical** | **Bulk Operations & Execution Engine** | Feature, Integration, Unit | Multi-AC idempotency collision (`B1`), broken retries (`B4`/`B5`), workflow live-step mutation (`B6`), race conditions | Multi-AC bulk run creates distinct `AcCommand`s per AC; bounded batching; partial success; workflow step progression & snapshot immutability; `continue`/`stop_on_failure`/`continue_and_report`; auto-retry on `Failed`/`Expired`; manual retry rejects `Confirmed`/`Skipped`/`Cancelled` & obsolete state |
| **Critical** | **Unified Heartbeat & Device Integration** | API / Feature, Integration | `POST /api/v1/heartbeat` completely untested; disconnected from `ExecutionItem` (`B2`); cross-device IDOR in `ack`/`transmission-result` | Valid/invalid/missing serial on `/api/v1/heartbeat`; `{s,t}` reported state vs `{s,t,i}` desired state; desired state never overwritten by heartbeat; offline device preserves last confirmed state; opposite report stays pending; cross-device/cross-tenant `ack`/`transmission-result` blocked even with duplicate `event_id` |
| **Critical** | **Scheduling & Time Zone Engine** | Unit, Feature | Catch-up burst (`B7`), `MisfirePolicy::Skip` bug, same-day `once` bug, org TZ changes | `SchedulePlanner` unit tests (once/daily/weekly/monthly, DST, org timezone UTC conversion); misfire policies (`run_once`, `skip`, `within_window`); overlap policy; duplicate `occurrence_key` protection; dynamic group/filter target re-evaluation |
| **High** | **Cross-Tenant Security & IDOR** | Security / Feature | Opt-in `BelongsToOrganization` scope; multi-org session mismatch; global polling mutation | Cross-tenant isolation for Groups, Actions, Workflows, Schedules, ExecutionRuns, Locations, `/commands/{id}`, Manager API `/api/v1/*`, and `PUT /settings/polling` |
| **High** | **AC Groups & Target Resolution** | Feature, Unit | Cross-location membership, dynamic resolution, inactive group handling | CRUD, duplicate prevention, cross-location membership, dynamic resolution vs immutable run snapshot, empty targets, invalid/cross-tenant manual IDs rejected |
| **High** | **Manager JSON API (`/api/v1/*`)** | API / Feature | `Api\ManagerController::command()` omits `recordDesiredState()`; 0 tests | Login/logout, `/me`, `/overview`, `/acs`, `POST /acs/{ac}/commands` persists `ac_units.desired_*`, `/analytics`, `/reports`, `/policies` |
| **Medium** | **Usage Aggregation & `OnDurationCalculator`** | Unit, Feature | `averageSetpoint()`/`setpointSeries()` JSON decode bug; midnight boundaries; incomplete intervals | Unit tests for `OnDurationCalculator` (ON→OFF, missing OFF, unknown/stale gaps, midnight split); `UsageAggregationService::averageSetpoint()` & `setpointSeries()` non-null/non-empty output |
| **Medium** | **Locations Explorer & Policy Hierarchy** | Feature | Broken `Site::floors/spaces` & `Building::spaces`; intermediate policy overrides untested | Site/Building/Floor/nested Space CRUD; delete blocked when ACs exist; Site→Building→Floor→Space→AC `Inherit`/`Enabled`/`Disabled` precedence |
| **Medium** | **AC Control & Inventory Regression** | Feature / E2E | Broken `acs/control.blade.php` Alpine bindings; `partial=1` leakage; `addOpen` modal error | Control panel renders valid `window.__AC_CONTROL__` with `desired_power`/`desired_setpoint`; `?partial=1` sort/pagination strips `partial` param; `Storage::fake('local')` in `ReportsTest` |
| **Low** | **Frontend / JS & Accessibility** | E2E (Playwright) | Regression in Alpine `acControl`/`acFilters`, modal focus/Escape, mobile drawer | Browser E2E smoke tests for AC grid/table toggle, Add AC modal, rocker/setpoint updates, Operations hub |
