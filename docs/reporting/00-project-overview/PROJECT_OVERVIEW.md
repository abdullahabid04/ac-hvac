# Project Overview, Capabilities, Glossary & Current Status

**Last Verified:** 2026-12-08 (`main` @ `c064338`)

---

## 1. What the Application Does

The **Centralized IoT HVAC / AC Management Platform** is a multi-tenant web application and IoT device backend designed for institutions (e.g., universities, offices, multi-building campuses) to monitor and control air-conditioning units through per-AC ESP32/ESP8266 IR-bridge devices.

### Core Capabilities

| Capability | Status | Authoritative Entry Points |
|---|---|---|
| Multi-tenant organization management & session auth | **Complete and verified** | `AuthController`, `EnsureOrganizationMembership`, `SettingsController` |
| Hierarchical location explorer (`Site → Building → Floor → nested Space`) | **Implemented, not fully verified** | `LocationsController`, `resources/views/locations.blade.php` |
| AC asset registry, global IR profile catalogue & 1:1 ESP32 assignment | **Complete and verified** (minor validation gaps) | `AcController`, `DeviceAssignmentService`, `AcCapabilityValidator` |
| Real-time AC Inventory (grid/table, cascading filters, inline rocker/dial, auto-refresh) | **Partially complete** (JS/partial bugs) | `AcController@index`, `resources/views/acs/index.blade.php`, `partials/results.blade.php` |
| Dedicated AC Control Panel (`/air-conditioners/{ac}/control`) | **Broken** (Alpine property mismatch) | `AcController@control`, `resources/views/acs/control.blade.php`, `resources/js/app.js` |
| Dual IoT Device API (`POST /api/v1/heartbeat` + legacy `/api/v1/device/*`) | **Partially complete** (protocol split & auth risk) | `Api\DeviceController`, `AuthenticateDevice`, `DeviceEventIngestionService` |
| Hierarchical physical-remote policy (`Inherit / Enabled / Disabled`) | **Complete and verified** | `RemotePolicyResolver`, `SettingsController@updatePolicy` |
| Usage & Analytics (ON duration, daily series, setpoint analytics, no kWh) | **Partially complete** (setpoint JSON bug, perf bottleneck) | `AnalyticsController`, `UsageAggregationService`, `OnDurationCalculator` |
| PDF (DomPDF) & CSV Report Generation | **Complete and verified** (legacy 7 report types only) | `ReportController`, `ReportService`, `resources/views/reports/pdf.blade.php` |
| Activity Logs, Audit Logs & In-App Notifications | **Complete and verified** (some missing audit hooks) | `ActivityService`, `AuditService`, `NotificationService`, `NotificationController` |
| Manager JSON API (`/api/v1/*`) | **Partially complete** (missing `recordDesiredState`) | `Api\AuthController`, `Api\ManagerController` |
| Global Polling Interval Settings | **Partially complete** (cross-tenant global mutation) | `PollingSettingsController`, `GlobalPollingSetting` |
| Local-Only Development Device Simulator | **Implemented, not fully verified** | `SimulatorController`, `SimulatorService`, `routes/console.php` |
| **Bulk Operations, AC Groups, Workflows, Schedules, Retries & Monitoring** | **Broken / Partially complete** (10 critical blockers, 0 tests) | `app/Http/Controllers/{Operations,AcGroup,ActionDefinition,BulkAction,Workflow,Schedule,ExecutionRun}Controller.php`, `ExecutionService`, `ScheduleService` |

---

## 2. Non-Negotiable Domain Invariants

All historical handoffs (`project-reference/documentation/02-Software-Requirements-Specification.md`, `docs/implementation/DISCOVERY_REPORT.md`, `FINAL_REPORT.md`) and the codebase agree on these domain truths. Future work **must not violate them**:

1. **Multi-tenant isolation:** Every tenant-owned resource must be strictly scoped to the authenticated user's organization on the server side. (`BelongsToOrganization` provides an opt-in local scope `forOrganization()`, **not** a global scope.)
2. **One ESP32 device per AC at a time:** Enforced in `DeviceAssignmentService::assign()` via `device_assignments.is_current` (note: not yet enforced via a DB partial unique constraint).
3. **Desired state ≠ Reported state:**
   - Dashboard / Bulk Operations write `ac_units.desired_power_state` and `ac_units.desired_temperature_setpoint_c` (via `AcCommandService::recordDesiredState()`).
   - Device reports write `ac_state_snapshots` and `ac_state_history` (via `AcStateProjectionService`).
   - Neither may overwrite the other.
4. **Device connectivity ≠ AC physical power state:** Online does not mean ON; offline or missing reports must **never** be interpreted as AC OFF. Offline devices preserve their last confirmed physical state (`DeviceHealthService::detectOfflineDevices()`).
5. **Unknown / Stale ≠ OFF:** `PowerState` explicitly separates `known_on`, `known_off`, `unknown`, and `stale`. Unknown/stale intervals are tracked in `ac_daily_usage.unknown_seconds`, never as confirmed OFF.
6. **IR transmission success ≠ physical confirmation:** `DeviceEventIngestionService::processTransmissionResult()` records `StateQuality::Inferred`, never `StateQuality::Reported`.
7. **Temperature is setpoint, not room temperature:** UI and reports must explicitly label temperatures as target setpoints.
8. **ON duration ≠ kWh / electricity consumption:** No energy or cost estimates may be inferred from operating time.
9. **Software cannot block a handheld remote's direct IR beam:** Physical remote policy (`Inherit` / `Enabled` / `Disabled`, nearest explicit wins, provisional default `Disabled`) governs synchronization/reporting only.
10. **Shared-hosting compatibility:** Production deployment (`https://hvac.cosmosalgos.com`) relies on Laravel's cron-triggered scheduler (`php artisan schedule:run` every minute), not long-lived queue daemons or MQTT brokers.

---

## 3. Project Glossary

| Term | Meaning in This Codebase |
|---|---|
| **AC Unit (`AcUnit`)** | A physical air conditioner asset belonging to an `Organization` and placed in a `Space`, linked to an `AcModel` and `IrProfileVersion`. |
| **Device (`Device`)** | An ESP32/ESP8266 IoT IR-bridge controller identified by `device_uid` and `serial_number` (`HVAC-ESP32-YYYY-NNNNNN`). |
| **Desired State** | Operator-requested target power (`on`/`off`) and setpoint (`int`) stored on `ac_units.desired_power_state` / `desired_temperature_setpoint_c` and in `ac_commands.desired_state`. |
| **Reported State (`AcStateSnapshot`)** | Latest device-reported or command-inferred state (`power_state`, `temperature_setpoint_c`, `quality`, `observed_at`). One row per `ac_unit_id`. |
| **Unified Heartbeat** | `POST /api/v1/heartbeat` (`Api\DeviceController@unifiedHeartbeat`): device sends `{s, t}` (current state) and receives `{s, t, i}` (desired state + polling interval). |
| **Legacy Device API** | `/api/v1/device/*` endpoints (`heartbeat`, `config`, `commands/pending`, `commands/{id}/ack`, `transmission-result`, `state`, `remote-events`, `events`, `policy/ack`). |
| **Polling Interval (`GlobalPollingSetting`)** | Global singleton (`heartbeat_interval_seconds`, 30–600s, default 30s) controlling device heartbeat cadence and connectivity thresholds (`Online` ≤ 1×, `Checking` ≤ 2×, `Offline` > 2×). |
| **IR Profile Version (`IrProfileVersion`)** | Versioned capability specification (min/max/step temp, supported modes/actions, validation status) for an `AcModel`. Only `validated` versions permit control. |
| **Remote Policy (`RemotePolicy`)** | Hierarchical setting (`inherit`, `enabled`, `disabled`) resolved from `ac → space chain → floor → building → site → organization → default (disabled)`. |
| **AC Group (`AcGroup`)** | Tenant-owned named collection of AC units across any locations; resolved dynamically at execution start. |
| **Action Definition (`ActionDefinition`)** | Reusable catalogue entry for `turn_on`, `turn_off`, or `set_temperature`. |
| **Workflow (`Workflow` / `WorkflowStep`)** | Ordered sequence of action steps (with independent target selectors) and delay steps, governed by `FailurePolicy` and `StepCompletion`. |
| **Schedule (`Schedule` / `ScheduleOccurrence`)** | Timezone-aware one-time or recurring (`daily`/`weekly`/`monthly`) trigger for a bulk action or workflow, with misfire and overlap policies. |
| **Execution Run (`ExecutionRun`)** | One invocation of a bulk action or workflow; contains immutable `config_snapshot` and `target_snapshot`, aggregate counters, and per-AC `ExecutionItem` rows. |
| **Execution Item (`ExecutionItem`)** | Independent per-AC tracking record within an `ExecutionRun`, linked to `AcCommand` and `ExecutionAttempt` rows. |

---

## 4. Current Project Status Snapshot (2026-12-08)

- **Git State:** Branch `main` (`origin/main`), clean working tree at commit `c064338` (`Bulk actions feature added`). Note: `README.md` contains an unresolved merge conflict, and compiled Blade views under `storage/framework/views/` were committed in `c064338`.
- **Database:** 18 migrations defining 41 tables (all 18 applied cleanly in local test DB `ac_hvac_test`).
- **Automated Tests:** 8 feature test files, **34 tests, 81 assertions — all 34 passing** against isolated MySQL test DB `ac_hvac_test`. **0 unit tests**, **0 tests** for Bulk Operations / Scheduling / Automation, **0 tests** for Manager API or Locations.
- **Readiness Verdict:**
  - **Core Manager Portal (v1):** Mostly functional and tested, but has verified regressions in the standalone AC Control Panel (`acs/control.blade.php`), AC Inventory AJAX/modal interactions, Manager API command desired-state persistence, analytics setpoint JSON parsing, and per-heartbeat usage rebuild performance.
  - **Bulk Operations, Scheduling & Automation (v2):** Extensive scaffolding (5 migrations, 12 models, 8 enums, 7 controllers, 5 policies, 7 services, 12 Blade views), **but NOT production-ready** due to 10 critical defects (including a multi-AC idempotency key collision that breaks every multi-target bulk run, complete disconnect from `POST /api/v1/heartbeat`, missing queue execution on shared hosting, broken auto/manual retry safeguards, live-step workflow reads, and zero test coverage).
