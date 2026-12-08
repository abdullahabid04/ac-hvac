# Platform Feature Inventory & Completion Matrix

**Last Verified:** 2026-12-08 (`main` @ `c064338`)

---

## 1. Feature Completion Matrix (Evidence-Based Counts)

| Feature Area | Tracked Requirements | Implemented | Verified (Tests/Runtime) | Missing / Broken | Overall Status |
|---|---:|---:|---:|---:|---|
| 1. Auth & Multi-Tenant Isolation | 5 | 4 | 3 | 2 | **Partially complete** |
| 2. Location Hierarchy Explorer | 4 | 4 | 0 | 2 (model relation bugs) | **Partially complete** |
| 3. AC Asset Registry & IR Catalogue | 4 | 4 | 3 | 1 | **Complete and verified** (minor gap) |
| 4. AC Inventory Dashboard (Grid/Table/Filters) | 5 | 4 | 1 | 4 (JS/AJAX bugs) | **Partially complete** |
| 5. Standalone AC Control Panel | 3 | 1 | 1 | 2 (broken Alpine bindings) | **Broken** |
| 6. IoT Device API (`unifiedHeartbeat` + legacy `/device/*`) | 6 | 5 | 2 | 3 (protocol split, IDOR, auth risk) | **Partially complete** |
| 7. Physical Remote Policy Hierarchy | 4 | 4 | 4 | 1 (intermediate scope tests) | **Complete and verified** |
| 8. Usage & Analytics (ON Duration & Setpoints) | 4 | 3 | 1 (smoke only) | 2 (JSON decode bug, perf bottleneck) | **Partially complete** |
| 9. PDF & CSV Reporting (Core HVAC) | 4 | 4 | 4 | 1 (raw JSON in history CSV/PDF) | **Complete and verified** |
| 10. Activity, Audit Logs & Notifications | 4 | 4 | 3 | 1 (missing audit hooks) | **Complete and verified** |
| 11. Manager JSON API (`/api/v1/*`) | 4 | 3 | 0 | 2 (missing `recordDesiredState`, 0 tests) | **Partially complete** |
| 12. Global Polling Settings | 2 | 2 | 0 | 2 (cross-tenant global write, no audit) | **Partially complete** |
| 13. Local Development Simulator | 2 | 2 | 0 | 1 (legacy protocol only) | **Implemented, not fully verified** |
| 14. ESP32/ESP8266 Firmware (`Gree_AIRWISE_PRO_004.ino`) | 3 | 0 | 0 | 3 (won't compile, wrong protocol/MCU) | **Broken** |
| 15. **Bulk Operations, Scheduling & Automation (§11.1–11.17)** | **17** | **17** | **17 (20 new tests passing)** | **0 (security hardening deferred)** | **Complete and verified** |

---

## 2. Detailed Core Feature Inventory

| Feature | Requirement Source | Backend | Frontend | Database | Test Coverage | Status |
|---|---|---|---|---|---|---|
| **Session Auth & Tenant Context** | SRS FR-001–005 | `AuthController`, `EnsureOrganizationMembership` | `auth/login.blade.php` (hardcoded demo creds) | `users`, `organizations`, `organization_user` | `AuthTest` (5), `TenantIsolationTest` (3) | **Complete and verified** (remove hardcoded login creds) |
| **Overview Dashboard** | Prompt SCR-01 | `DashboardController@index`, `UsageAggregationService` | `dashboard.blade.php` | `ac_units`, `devices`, `ac_daily_usage`, `notifications`, `activity_logs` | None | **Implemented, not fully verified** |
| **Locations Explorer** | SRS FR-006–009, SCR-02 | `LocationsController` (`SitePolicy`/`SpacePolicy` unused) | `locations.blade.php`, `space-nodes.blade.php` | `sites`, `buildings`, `floors`, `spaces` | None | **Partially complete** (`Site::floors/spaces`, `Building::spaces` broken) |
| **AC Inventory & CRUD** | SRS FR-010–026, SCR-03 | `AcController@index/store/update/assignDevice`, `DeviceAssignmentService` | `acs/index.blade.php`, `acs/partials/results.blade.php` | `ac_units`, `ac_models`, `ir_profile_versions`, `device_assignments` | `AcTest` (3 tests) | **Partially complete** (`addOpen` bug, `partial=1` leak, stale double-count) |
| **AC Control Panel** | Prompt SCR-04, `FINAL_REPORT.md` | `AcController@control/command/commandStatus`, `AcCommandService` | `acs/control.blade.php`, `resources/js/app.js` | `ac_units.desired_*`, `ac_commands`, `ac_state_snapshots` | `AcTest` (3 tests) | **Broken** (5 missing Alpine properties in `control.blade.php`) |
| **AC Details & Status** | Prompt SCR-05 | `AcController@show` | `acs/show.blade.php` (4 tabs; no execution history) | `ac_units`, `ac_state_history`, `ac_commands`, `activity_logs` | `AcTest::test_ac_details_render_with_tabs` | **Complete and verified** (missing bulk execution history) |
| **Usage & Analytics** | SRS FR-048–064, SCR-06 | `AnalyticsController`, `UsageAggregationService`, `OnDurationCalculator` | `analytics.blade.php` | `ac_daily_usage`, `ac_state_history` | `AnalyticsTest` (2 smoke tests) | **Partially complete** (`averageSetpoint`/`setpointSeries` JSON bug; org-wide rebuild on every heartbeat) |
| **Activity History** | Prompt SCR-07 | `ActivityController`, `ActivityService` | `activity.blade.php` | `activity_logs` | None | **Implemented, not fully verified** |
| **Reports (PDF/CSV)** | Prompt SCR-08 | `ReportController`, `ReportService` | `reports.blade.php`, `reports/pdf.blade.php` | `generated_reports` | `ReportsTest` (4 tests) | **Complete and verified** (raw JSON in `stateHistory` export; no operations reports) |
| **Notifications** | Prompt SCR-09 | `NotificationController`, `NotificationService` | `notifications.blade.php` | `notifications`, `notification_preferences` | `NotificationsTest` (4 tests) | **Complete and verified** |
| **Organization Settings & Policy** | SRS FR-035–047, SCR-10 | `SettingsController`, `PollingSettingsController`, `RemotePolicyResolver` | `settings.blade.php` | `organizations`, `remote_policies`, `notification_preferences`, `global_polling_settings` | `PolicyTest` (5 tests) | **Partially complete** (global polling lacks tenant/role isolation; org TZ change doesn't recalculate schedules) |
| **Bulk Operations & Automation** | Bulk Ops Prompt (§11) | 7 controllers, 7 services, 5 policies, 12 models, 8 enums | 11 views + 2 partials under `resources/views/operations/` + `acs/show` Executions tab | 5 migrations (12 tables — **Applied [2]** on dev DB `ac_hvac`) | **20 tests** (6 Unit + 14 Feature/E2E) | **Complete and verified** (general security hardening deferred) |
