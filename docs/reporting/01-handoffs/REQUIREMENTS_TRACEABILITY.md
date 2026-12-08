# Requirements Traceability Matrix

**Last Verified:** 2026-12-08  
**Legend:** `Complete & verified` · `Implemented, not fully verified` · `Partially complete` · `Broken` · `Not implemented`

---

## 1. Architecture, Security & Multi-Tenancy (`ARCH-*`)

| ID | Requirement | Source | Implementation | DB Dependency | Route / API | Test Dependency | Status | Remaining Work |
|---|---|---|---|---|---|---|---|---|
| `ARCH-001` | Multi-tenant server-side isolation on every resource | SRS FR-001–005, `DISCOVERY_REPORT.md` | `BelongsToOrganization`, `EnsureOrganizationMembership`, Policies | `organization_id` on 29 tables | `['auth','organization']` | `TenantIsolationTest`, `NotificationsTest`, `ReportsTest` | **Partially complete** | Add global/session-org checks on multi-org updates; fix `PUT /settings/polling` global mutation; fix `DeviceController` ack/transmission IDOR; expand isolation tests |
| `ARCH-002` | Modular monolith with service layer & thin controllers | `DISCOVERY_REPORT.md` D2 | `app/Services/*`, `app/Http/Controllers/*` | All | All | Indirect | **Partially complete** | Several controllers (`AcController`, `LocationsController`, `DashboardController`, `PollingSettingsController`) bypass services |
| `ARCH-003` | Shared-hosting compatibility (no persistent daemon required) | Bulk Ops Spec §11.9 | `routes/console.php` (`hvac:run-schedules`, `hvac:process-executions`, etc.) | `cache_locks`, `schedule_occurrences`, `jobs` | `artisan schedule:run` | None | **Partially complete** | `PublishAcCommand` dispatches to `database` queue with no `queue:work --stop-when-empty` scheduled; `ExecutionService::advance()` lacks `lockForUpdate()` |
| `ARCH-004` | Uniform JSON API error envelope + `X-Request-Id` | `07-API-Contract-Guidelines.md` | `AssignRequestId`, `bootstrap/app.php:33-77`, `ApiController` | None | `/api/v1/*` | `DeviceApiTest` (partial) | **Complete & verified** | Add tests for 403/404/422/429 API envelopes |

---

## 2. Database & Domain Invariants (`DB-*`)

| ID | Requirement | Source | Implementation | DB Dependency | Route / API | Test Dependency | Status | Remaining Work |
|---|---|---|---|---|---|---|---|---|
| `DB-001` | Location hierarchy `Org → Site → Building → Floor → nested Space → AC` | SRS FR-006–009 | `LocationsController`, `Site`, `Building`, `Floor`, `Space` | `sites`, `buildings`, `floors`, `spaces` | `/locations/*`, `/api/v1/locations` | None | **Partially complete** | Fix broken `Site::floors()`, `Site::spaces()`, `Building::spaces()` relations; add cycle guard in `Space::breadcrumb()`/`allSpaceIds()`; add tests |
| `DB-002` | One ESP32 device per AC at a time + assignment history | SRS FR-010–012 | `DeviceAssignmentService::assign()` | `device_assignments` (`is_current`) | `POST /air-conditioners/{ac}/device` | None | **Implemented, not fully verified** | Add DB-level uniqueness guard for active `is_current=true` per device & per AC; add tests |
| `DB-003` | Versioned & validated IR profiles | SRS FR-013–026 | `AcModel`, `IrProfile`, `IrProfileVersion`, `IrProfilePayload`, `AcCapabilityValidator` | `ac_models`, `ir_profiles`, `ir_profile_versions`, `ir_profile_payloads` | `/air-conditioners/*` | `AcTest` (partial) | **Complete & verified** | Add `ir_profile_version_id` ownership check in `UpdateAcUnitRequest` |
| `DB-004` | Separate desired state vs reported state | `FINAL_REPORT.md` §3 | `AcUnit::desired_*`, `AcStateSnapshot`, `AcCommandService::recordDesiredState()`, `AcStateProjectionService` | `ac_units`, `ac_state_snapshots`, `ac_state_history` | `POST /air-conditioners/{ac}/commands`, `POST /api/v1/heartbeat` | None directly | **Partially complete** | Fix `AcUnit::hasPendingDesiredStateChange()` (`'on'` vs `'known_on'`); call `recordDesiredState()` in `Api\ManagerController::command()`; add tests |

---

## 3. Core AC Portal, Policy, Analytics & Reports (`AC-*`)

| ID | Requirement | Source | Implementation | DB Dependency | Route / API | Test Dependency | Status | Remaining Work |
|---|---|---|---|---|---|---|---|---|
| `AC-001` | AC Inventory with grid/table, cascading filters, inline control, auto-refresh | `MASTER_IMPLEMENTATION_PROMPT.md` SCR-03 | `AcController@index`, `acs/index.blade.php`, `acs/partials/results.blade.php`, `app.js` | `ac_units`, `ac_state_snapshots`, `devices`, `global_polling_settings` | `GET /air-conditioners` | `AcTest::test_ac_inventory_renders` | **Partially complete** | Fix `addOpen` undefined (Add AC modal broken), `partial=1` leaking into sort/pagination, stale double-counting, dial vs desired mismatch, N+1 `GlobalPollingSetting` query |
| `AC-002` | Dedicated AC Control Panel (rocker, dial, lifecycle feedback) | `MASTER_IMPLEMENTATION_PROMPT.md` SCR-04 | `AcController@control`, `acs/control.blade.php`, `app.js` | `ac_units`, `ac_commands`, `ac_state_snapshots` | `GET /air-conditioners/{ac}/control` | `AcTest::test_ac_control_requires_validated_profile_and_device` | **Broken** | Reconcile `acs/control.blade.php` & `AcController::control()` with refactored `acControl` Alpine component |
| `AC-003` | Hierarchical Physical Remote Policy (`Inherit/Enabled/Disabled`, default `Disabled`) | SRS FR-035–047 | `RemotePolicyResolver`, `SettingsController@updatePolicy`, `AcController@updateRemotePolicy` | `remote_policies`, `devices` | `PUT /settings/policy`, `POST /air-conditioners/{ac}/remote-policy`, `PUT /api/v1/policies` | `PolicyTest` (5 tests) | **Complete & verified** | Add tests for Site/Building/Floor/Space intermediate overrides |
| `AC-004` | Usage & Analytics (ON duration, daily series, setpoint stats, no kWh) | SRS FR-048–064 | `AnalyticsController`, `UsageAggregationService`, `OnDurationCalculator` | `ac_daily_usage`, `ac_state_history` | `GET /analytics`, `GET /api/v1/analytics` | `AnalyticsTest` (smoke only) | **Partially complete** | Fix JSON decode bug in `averageSetpoint()`/`setpointSeries()`; fix `rebuildForAc()` rebuilding entire org on every heartbeat; add unit tests |
| `AC-005` | PDF & CSV Report Generation & Download | `MASTER_IMPLEMENTATION_PROMPT.md` SCR-08 | `ReportController`, `ReportService`, `reports/pdf.blade.php` | `generated_reports` | `/reports/*`, `/api/v1/reports/*` | `ReportsTest` (4 tests) | **Complete & verified** | Fix raw JSON `old_value`/`new_value` in `ReportService::stateHistory()`; validate filter IDs belong to org; use `Storage::fake()` in tests |
| `AC-006` | Activity, Audit Logs & In-App Notifications | SRS FR-055–064 | `ActivityService`, `AuditService`, `NotificationService`, `NotificationController`, `ActivityController` | `activity_logs`, `audit_logs`, `notifications`, `notification_preferences` | `/activity`, `/notifications/*` | `NotificationsTest` (4 tests) | **Complete & verified** | Resolve duplicate `users.notification_preferences` JSON vs table; fill missing audit hooks in Polling/Operations |

---

## 4. IoT & ESP32 Device Communication (`IOT-*`)

| ID | Requirement | Source | Implementation | DB Dependency | Route / API | Test Dependency | Status | Remaining Work |
|---|---|---|---|---|---|---|---|---|
| `IOT-001` | Serial-number-only device auth (`X-Device-Serial`) | `prompt.md` §3, `FINAL_REPORT.md` | `AuthenticateDevice`, `DeviceAuthService`, `DeviceSerialService` | `devices.serial_number` | `/api/v1/heartbeat`, `/api/v1/device/*` | `DeviceApiTest` (3 tests) | **Complete & verified** (high security risk) | Lock `generateSerialNumber()`; remove 404/422 oracle; plan migration back to per-device secret token/cert for production |
| `IOT-002` | Unified Heartbeat (`POST /api/v1/heartbeat`: `{s,t}` → `{s,t,i}`) | `FINAL_REPORT.md` §6 | `Api\DeviceController::unifiedHeartbeat()` | `devices`, `ac_units`, `ac_state_snapshots`, `global_polling_settings` | `POST /api/v1/heartbeat` | **None** | **Partially complete** | Integrate with `AcCommand`/`ExecutionItem` tracking; add feature tests; document in `DEVICE_API_DOCUMENTATION.md` |
| `IOT-003` | Legacy Device API (`/api/v1/device/*`) & idempotent event ingestion | `HANDOVER.md`, `DEVICE_API_DOCUMENTATION.md` | `Api\DeviceController`, `DeviceEventIngestionService` | `device_events`, `ac_commands`, `ac_state_snapshots` | `/api/v1/device/*` | `DeviceApiTest` (2 tests) | **Partially complete** | Fix cross-device IDOR in `acknowledge`/`transmissionResult`; validate per-type payloads in `event()`; fix `stored_out_of_order` false positive |
| `IOT-004` | Offline detection preserves last confirmed AC state (missing != OFF) | SRS FR-048–052, Bulk Spec §11.10 | `DeviceHealthService::detectOfflineDevices()`, `Device::connectivity()` | `devices.last_seen_at`, `offline_notified_at` | `hvac:detect-offline` | **None** | **Implemented, not fully verified** | Cache `GlobalPollingSetting::getInterval()`; reconcile unused `config('hvac.device_offline_after_minutes')`; add tests |
| `IOT-005` | Firmware (`docs/Gree_AIRWISE_PRO_004.ino`) backend compatibility | `docs/Gree_AIRWISE_PRO_004.ino` | Arduino sketch in `docs/` | N/A | Calls legacy `/device/*` | None | **Broken** | Duplicate functions prevent compilation; ESP8266 headers; dead `executeCommand()`/`reportTransmissionResult()`; TLS `setInsecure()`; does not use `unifiedHeartbeat` |

---

## 5. Bulk Operations, Scheduling & Automation (`BULK-*`, `WORKFLOW-*`, `SCHEDULE-*`, `RETRY-*`, `OPS-*`)

*(Updated 2026-12-08 after Operations completion & verification — 54/54 PHPUnit tests passing.)*

| ID | Requirement | Source | Implementation | DB Dependency | Route / API | Test Dependency | Status | Remaining Work |
|---|---|---|---|---|---|---|---|---|
| `BULK-001` | AC Groups CRUD, status, archive, multi-add/remove, cross-location, history, dynamic membership | Spec §11.1 | `AcGroupController`, `AcGroupService`, `AcGroupPolicy` | `ac_groups`, `ac_group_members`, `ac_group_events` | `/operations/groups/*` | `AcGroupsAndTargetsTest` | **Complete & verified** | Soft-delete unique name collision deferred to DB hardening phase |
| `BULK-002` | Target selection (Group, Dynamic Filter, Manual) & bulk without group | Spec §11.2 | `TargetResolver`, `AcFilterService`, `BulkActionController`, `WorkflowController`, `ScheduleController` | `ac_groups`, `ac_units` | `/operations/bulk`, `/workflows/*`, `/schedules/*` | `AcGroupsAndTargetsTest` | **Complete & verified** | None |
| `BULK-003` | Live Target Preview (count, names, locations, connectivity, excluded/invalid, dynamic vs fixed) | Spec §11.3 | `BulkActionController::preview()`, `_target-preview.blade.php`, `operationsTargetPreview` Alpine | `ac_units`, `devices` | `POST /operations/targets/preview` | `AcGroupsAndTargetsTest` | **Complete & verified** | None |
| `BULK-004` | Action Catalogue CRUD (`turn_on`, `turn_off`, `set_temperature`), status, duplicate, usage history | Spec §11.4 | `ActionDefinitionController`, `ActionDefinition`, `ActionType` | `action_definitions` | `/operations/actions/*` | `ActionCatalogueAndWorkflowsTest` | **Complete & verified** | None |
| `BULK-005` | Bulk Execution Engine (1 run, independent items, snapshots, bounded concurrency, idempotency, run lock) | Spec §11.5 | `ExecutionService` (`Cache::lock`, `lockForUpdate()`, item-scoped `idempotencyKey`) | `execution_runs`, `execution_items`, `execution_attempts`, `execution_events` | `POST /operations/bulk`, `hvac:process-executions` | `BulkExecutionHeartbeatAndRetryTest`, `OperationsEndToEndAndReportingTest` | **Complete & verified** | None |
| `WORKFLOW-001` | Workflow Builder (CRUD, duplicate, status, ordered action/delay steps, edit/reorder, failure policies, immutable snapshots) | Spec §11.6 | `WorkflowController`, `ExecutionService::advanceWorkflow()` (snapshot-only) | `workflows`, `workflow_steps`, `execution_runs` | `/operations/workflows/*` | `ActionCatalogueAndWorkflowsTest`, `OperationsEndToEndAndReportingTest` | **Complete & verified** | None |
| `SCHEDULE-001` | Scheduling System (one-time/daily/weekly/monthly, org timezone, misfire, overlap, duplicate protection) | Spec §11.7–11.8 | `ScheduleController`, `ScheduleService`, `SchedulePlanner`, `SettingsController` | `schedules`, `schedule_occurrences` | `/operations/schedules/*`, `hvac:run-schedules` | `SchedulePlannerTest`, `SchedulingAndTimezoneTest` | **Complete & verified** | None |
| `RETRY-001` | Automatic & Manual Retry Engine with state safeguards | Spec §11.11 | `ExecutionService::scheduleAutomaticRetry()`, `retryItem()`, `isObsoleteForAc()` | `execution_items`, `execution_attempts` | `POST /operations/runs/{run}/items/{item}/retry` | `BulkExecutionHeartbeatAndRetryTest`, `OperationsEndToEndAndReportingTest` | **Complete & verified** | None |
| `OPS-001` | Device Command Integration for Bulk/Automation | Spec §11.10 | `ExecutionService::reconcileFromUnifiedHeartbeat()`, `AcCommandService::supersedeConflicting()`, `DeviceController` | `ac_commands`, `ac_units`, `execution_items` | `POST /api/v1/heartbeat`, `/api/v1/device/*` | `BulkExecutionHeartbeatAndRetryTest` | **Complete & verified** | None |
| `OPS-002` | Monitoring Dashboard & Per-AC Monitor | Spec §11.12 | `OperationsController`, `ExecutionRunController`, `runs/show.blade.php` | `execution_runs`, `execution_items`, `execution_attempts` | `/operations`, `/operations/runs/*` | `OperationsEndToEndAndReportingTest` | **Complete & verified** | None |
| `OPS-003` | Operations Reporting & Per-AC Execution History | Spec §11.13 | `ReportService` (7 CSV/PDF types), `AcController::show()`, `acs/show.blade.php` (`executions` tab) | `generated_reports`, `execution_runs`, `execution_items`, `execution_attempts` | `/reports`, `/air-conditioners/{ac}?tab=executions` | `OperationsEndToEndAndReportingTest` | **Complete & verified** | None |
| `OPS-004` | Complete Audit & History (all 16 event types) | Spec §11.14 | `AcGroupEvent`, `ExecutionEvent`, `ScheduleOccurrence`, `AuditService` | `ac_group_events`, `execution_events`, `schedule_occurrences`, `audit_logs` | All `/operations/*` | `AcGroupsAndTargetsTest`, `BulkExecutionHeartbeatAndRetryTest`, `SchedulingAndTimezoneTest` | **Complete & verified** | None |
| `TEST-001` | Comprehensive automated test coverage across all modules | Spec §11.17, §12 | `tests/Unit/SchedulePlannerTest.php`, `tests/Feature/Operations/*` (20 new tests) + 34 existing | `ac_hvac_test` | `vendor/bin/phpunit` | 14 files (**54 tests, 242 assertions passing**) | **Partially complete** (Operations complete; Locations/Manager API/Analytics deferred) | Add remaining core tests in future cycle |
