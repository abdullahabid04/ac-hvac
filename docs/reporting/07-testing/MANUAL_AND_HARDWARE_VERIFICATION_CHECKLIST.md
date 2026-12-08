# Page Inventory, UI Verification Matrix, Manual QA & Hardware Checklists

**Audit Date:** 2026-12-08  
**Verification Standard:** A successful Vite build (`npm run build`) or Blade view existence does **NOT** constitute browser/UI verification. Each screen's exact verification level is recorded separately below.

---

## 1. Complete Screen & UI Verification Matrix

| Screen | Route | Controller@Method | View | Code Inspected | Automated HTTP Test | Browser UI Verified | Confirmed UI Issues / Notes |
|---|---|---|---|---|---|---|---|
| Login | `GET /login` | `AuthController@showLogin` | `auth/login.blade.php` | Yes | Yes (`AuthTest`) | No | Unconditional demo credentials pre-filled (`ISS-019`) |
| Overview Dashboard | `GET /overview` | `DashboardController@index` | `dashboard.blade.php` | Yes | **No** | No | In-memory filtering over all org ACs/devices |
| Locations Explorer | `GET /locations` | `LocationsController@index` | `locations.blade.php` | Yes | **No** | No | Nested `<a>` inside `<summary>`; modals lack ARIA/Escape |
| AC Inventory | `GET /air-conditioners` | `AcController@index` | `acs/index.blade.php`, `partials/results.blade.php` | Yes | Partial (`AcTest`) | No | `addOpen` undefined (`ISS-021`); `partial=1` leaks into sort/pagination; stale double-count |
| AC Control Panel | `GET /air-conditioners/{ac}/control` | `AcController@control` | `acs/control.blade.php` | Yes | Partial (`AcTest`) | No | **BROKEN (`ISS-012`):** binds 5 removed Alpine properties |
| AC Details & Status (incl. `Executions` tab) | `GET /air-conditioners/{ac}` | `AcController@show` | `acs/show.blade.php` | Yes | Yes (`AcTest`, `OperationsEndToEndAndReportingTest`) | No | All 5 tabs render HTTP 200; `executions` tab verified via Feature test |
| Usage & Analytics | `GET /analytics` | `AnalyticsController@index` | `analytics.blade.php` | Yes | Smoke only (`AnalyticsTest`) | No | `averageSetpoint`/`setpointSeries` JSON bug (`ISS-015`) |
| Activity History | `GET /activity` | `ActivityController@index` | `activity.blade.php` | Yes | **No** | No | Renders activity logs |
| Reports | `GET /reports` | `ReportController@index` | `reports.blade.php`, `reports/pdf.blade.php` | Yes | Yes (`ReportsTest`, `OperationsEndToEndAndReportingTest`) | No | 14 report types (7 core + 7 Operations) in CSV & PDF |
| Notifications | `GET /notifications` | `NotificationController@index` | `notifications.blade.php` | Yes | Yes (`NotificationsTest`) | No | Tenant-scoped read/read-all verified |
| Organization Settings | `GET /settings` | `SettingsController@index` | `settings.blade.php` | Yes | Partial (`PolicyTest`, `SchedulingAndTimezoneTest`) | No | Polling form missing `grid` class; org TZ change recalculates schedules |
| Operations Hub | `GET /operations` | `OperationsController@index` | `operations/index.blade.php` | Yes | **No** | No | KPI cards, recent runs, upcoming schedules |
| AC Groups Index & Show | `GET /operations/groups`, `/{group}` | `AcGroupController@index/show` | `operations/groups/{index,show}.blade.php` | Yes | Partial (`AcGroupsAndTargetsTest`) | No | Multi-remove, archive, cross-location members, history |
| Action Catalogue | `GET /operations/actions` | `ActionDefinitionController@index` | `operations/actions/index.blade.php` | Yes | Partial (`ActionCatalogueAndWorkflowsTest`) | No | **Gap (`ISS-033`):** Missing Archive button; misleading delete confirm text |
| Bulk Action | `GET /operations/bulk` | `BulkActionController@create` | `operations/bulk.blade.php`, `_target-preview.blade.php` | Yes | Partial (`OperationsEndToEndAndReportingTest`) | No | Live AJAX preview & cascading filters wired; submit not disabled at 0 targets |
| Workflows Index & Builder | `GET /operations/workflows`, `/{workflow}` | `WorkflowController@index/show` | `operations/workflows/{index,show}.blade.php` | Yes | Partial (`ActionCatalogueAndWorkflowsTest`) | No | **Gap (`ISS-033`):** Missing Step Edit UI (`updateStep` backend exists); missing Archive button |
| Schedules Index & Show | `GET /operations/schedules`, `/{schedule}` | `ScheduleController@index/show` | `operations/schedules/{index,show,_form}.blade.php` | Yes | Partial (`SchedulingAndTimezoneTest`) | No | **Gap (`ISS-034`):** Switching `run_type` from `workflow` → `action` lacks `@change="schedulePreview(0)"` |
| Execution Runs Index & Monitor | `GET /operations/runs`, `/{run}` | `ExecutionRunController@index/show` | `operations/runs/{index,show}.blade.php` | Yes | Partial (`OperationsEndToEndAndReportingTest`) | No | **Gap (`ISS-035`):** Title uses live relation instead of snapshot; Retry shown on `Cancelled` run; 10s reload collapses `<details>` |
| Local Simulator | `GET /dev/simulator` | `SimulatorController@index` | `dev/simulator.blade.php` | Yes | **No** | No | Local env only; exercises legacy protocol only |

---

## 2. Manual Browser & UI Verification Checklist

Before staging sign-off, manually execute and record results in Chrome/Edge (Desktop 1440px + Mobile 390px):
- [ ] **Auth & Navigation:** Login, sidebar navigation across all 9 items, mobile drawer toggle, profile dropdown, logout.
- [ ] **Locations Explorer:** Create/edit/delete Site → Building → Floor → nested Space; verify delete blocked when ACs exist.
- [ ] **AC Groups:** Create group spanning 2 different sites; add multiple ACs; select multiple members via checkboxes and click "Remove selected"; toggle Active/Inactive/Archive; verify Group History timeline.
- [ ] **Action Catalogue:** Create `turn_on`, `turn_off`, `set_temperature` (22°C); verify duplicate name shows validation error; duplicate an action; disable/enable; verify disabled action is excluded from Workflow Builder dropdown.
- [ ] **Bulk Action & Live Target Preview:** Switch between Group, Filter (test cascading Site → Building → Floor → Space dropdowns), and Manual; verify live preview table updates with AC names, locations, connectivity badges, and empty-target messages; launch bulk run.
- [ ] **Workflow Builder:** Create workflow with Action + Delay + Action steps; reorder steps with ↑/↓; duplicate workflow; run workflow; verify Execution History table updates.
- [ ] **Schedules:** Create Once (verify past time today rejected), Daily, Weekly, Monthly schedules; verify timezone display; disable/enable; click "Run now"; verify Occurrences & Runs tables.
- [ ] **Run Monitor & Retries:** Open `/operations/runs/{run}`; verify KPI cards, progress bar, connectivity badge, expandable Attempt History (`<details>`), Cancel button, and Retry button on failed/expired items.
- [ ] **Reports & Per-AC History:** Generate CSV & PDF for `operations_runs` and `operations_ac_history` from `/reports`; download both; open `/air-conditioners/{ac}?tab=executions` and verify execution history rows & links.

---

## 3. Physical ESP32 & IR Hardware Verification Checklist (Currently BLOCKED)

*(Prerequisites: Rewrite `docs/Gree_AIRWISE_PRO_004.ino` for ESP32 targeting `POST /api/v1/heartbeat` with TLS CA verification, and provision a physical test AC + ESP32 IR transceiver.)*

- [ ] **Provisioning & Connectivity:** Flash ESP32 with registered serial `HVAC-ESP32-YYYY-NNNNNN`; verify HTTPS TLS handshake succeeds without `setInsecure()`.
- [ ] **Heartbeat Cycle:** Confirm `POST /api/v1/heartbeat` flips device status to `Online` within 1 polling interval (`i`), and disconnecting Wi-Fi transitions `Online → Checking → Offline` without marking AC `OFF`.
- [ ] **Single & Bulk IR Control:** Trigger ON, OFF, and Set Temperature (e.g. 24°C → 20°C) from dashboard and Bulk Action; confirm ESP32 receives `{s, t, i}`, transmits IR frame, physical AC responds, and next heartbeat confirms `ExecutionItemStatus::Confirmed`.
- [ ] **Offline Recovery & Supersession:** Disconnect ESP32, send ON then OFF while offline; reconnect ESP32; confirm only OFF (`s: false`) is delivered and executed (no obsolete ON replay).
- [ ] **Opposite State & Stale State:** While desired is ON, physically turn AC OFF with handheld remote; verify heartbeat reports `s: false`, Execution Item stays `AwaitingConfirmation` (not immediately `Failed`), and UI clearly distinguishes desired vs reported state.
- [ ] **Physical Remote Policy:** Verify handheld remote IR capture reports to backend and UI honestly communicates that software cannot physically block a direct IR beam.
