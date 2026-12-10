# HVAC Device Connectivity, AC Power-State & Power-Failure Management — Implementation Audit

**Audit Date:** 2026-12-10  
**Repository:** `d:\PROJECTS\WebApps\ac-hvac` (`main` branch, uncommitted development changes)  
**Verification Scope:** Source-code audit + automated PHPUnit suite (`62/62` tests, `362` assertions) + Vite production build (`vite v6.4.5`). Physical ESP32/IR hardware testing has **not** been executed in this session and is explicitly distinguished below.

---

## 1. Executive Summary & Implementation Status

This implementation resolves the production ambiguity where AC cards could display `Offline` and bright green `ON` simultaneously, corrects stale/misleading `Last update` timestamps (such as `16d ago`), hardens connectivity transitions and offline-detection concurrency, and documents the exact physical power-failure boundaries of the current ESP32/ESP8266 firmware.

**Overall Status:** **Implemented and Verified (Software & Simulated Tests); Hardware-Dependent Mains-Loss Sensing Documented as Hardware Limitation.**

---

## 2. Original Problem Description & Observed Production Symptoms

1. **Ambiguous `Offline` + `ON` Presentation:** In `resources/views/acs/partials/results.blade.php`, when a device was `Offline` and `ac_state_snapshots.power_state` was `known_on`, the AC card rendered `ON` in green (`bg-success-soft text-[#0d8c4e]`) — visually indistinguishable from a fresh, live physical confirmation. When `Checking`, the card rendered `Unavailable` in green rather than warning/amber styling, and the table view omitted the reported state chip altogether.
2. **Stale / Conflated `Last update` Timestamps (e.g., `16d ago`):**
   - Server-rendered Blade fallback printed `ac_state_snapshots.observed_at`, while Alpine `acControl::lastUpdatedLabel` immediately overwrote the same element with `devices.last_seen_at` without distinguishing heartbeat time from physical-state confirmation time.
   - `DeviceEventIngestionService::processHeartbeat()` passed the device-supplied `occurred_at` directly into `DeviceHealthService::recordHeartbeat()`, allowing an unsynced ESP8266/ESP32 clock (for example `docs/Gree_AIRWISE_PRO_004.ino`'s `"2026-01-01T00:00:00+00:00"` fallback when NTP has not synced) to overwrite `devices.last_seen_at` with an old timestamp.
   - `DeviceHealthService::recordHeartbeat()` had no monotonic guard, so delayed/out-of-order heartbeats could regress `last_seen_at` backwards.
   - `acControl` rendered `· next 0s` indefinitely even when a device was `Offline`, and lacked safe `NaN`/invalid-date handling.
3. **TOCTOU Race Between Heartbeat & Offline Detection:** `DeviceHealthService::detectOfflineDevices()` performed a non-atomic `exists()` check followed by `$device->update(['offline_notified_at' => now()])`, creating a window where a concurrent heartbeat could be clobbered with `offline_notified_at`.
4. **Missing `Checking` Filter & Badge Style:** `<x-connectivity-badge>` fell through to neutral grey for `Checking`, and neither `AcController::applyAcFilters()` nor `AcFilterService::apply()` supported `connectivity=checking`.

---

## 3. Final Three-Dimensional State Architecture

Three strictly independent state dimensions are maintained with no merged status column:

| Dimension | Authoritative Storage | Updated By | Never Overwritten By |
|---|---|---|---|
| **A. Device Connectivity** (`Online`, `Checking`, `Offline`, `Unknown`) | `devices.last_seen_at`, `devices.status`, `devices.offline_notified_at` + `global_polling_settings` (`heartbeat_interval_seconds`) | Valid heartbeats (`DeviceHealthService::recordHeartbeat()`) and timestamp-based evaluation (`Device::connectivity()`) | Dashboard commands, AC state reports, or offline-detection overwriting newer heartbeats |
| **B. Reported AC Power State** (`known_on`, `known_off`, `unknown`, `stale`) | `ac_state_snapshots.power_state`, `ac_state_snapshots.observed_at`, `ac_state_snapshots.quality` | Valid device state reports (`AcStateProjectionService::applyConfiguration()`) | Heartbeats without state reports, dashboard desired-state requests, command creation/delivery, or `Checking`/`Offline` transitions |
| **C. Desired AC State** (`on`/`off`, `temperature_setpoint_c`) | `ac_units.desired_power_state`, `ac_units.desired_temperature_setpoint_c`, `ac_commands.desired_state` | Administrator actions via `AcController::command()`, `Api\ManagerController::command()`, and `ExecutionService` | Device heartbeats or reported state snapshots |

---

## 4. Exact Online / Checking / Offline Transition Rules

Implemented in `App\Models\Device::connectivity(?Carbon $now = null): ConnectivityStatus` and mirrored in `resources/js/app.js` (`acControl::connectivity`):

Let `T = GlobalPollingSetting::getInterval()` (clamped to `30 <= T <= 600` seconds):

- **Administrative override:** If `devices.status` is `revoked`, `suspended`, or `unprovisioned` → **`Offline`**.
- **Never seen:** If `devices.last_seen_at` is `null` → **`Unknown`**.
- **`Online`:** `last_seen_at >= now - T` (`elapsed <= T`, inclusive of exact `T` boundary).
- **`Checking`:** `now - 2T <= last_seen_at < now - T` (`T < elapsed <= 2T`, inclusive of exact `2T` boundary).
- **`Offline`:** `last_seen_at < now - 2T` (`elapsed > 2T`).
- **Immediate Recovery:** Any valid heartbeat calls `DeviceHealthService::recordHeartbeat()`, advancing `last_seen_at` and clearing `offline_notified_at = null` inside a row-locked transaction. Connectivity returns to `Online` immediately without waiting for `hvac:detect-offline`.

---

## 5. Heartbeat Interval Calculation & Boundary Behavior

- **Storage:** `global_polling_settings` (`key = 'heartbeat_interval_seconds'`, integer seconds).
- **Clamping:** `GlobalPollingSetting::getInterval()` and `setInterval()` enforce `30`–`600` seconds (fallback `30` if missing or out of range).
- **Single-Instant Evaluation:** `Device::connectivity(?Carbon $now = null)` snapshots `$now` once per call so `T` and `2T` comparisons use the exact same timestamp.
- **Clock Skew & Delayed Heartbeats:**
  - `DeviceEventIngestionService::processHeartbeat()` uses server receipt time (`$event->server_received_at ?? now()`) for `devices.last_seen_at` while preserving the device's raw `occurred_at` in `device_events.device_occurred_at`.
  - `DeviceHealthService::recordHeartbeat()` refuses to move `last_seen_at` backwards if an older/delayed timestamp arrives.
  - Duplicate `event_id` payloads on `/api/v1/device/*` are deduplicated by `(device_id, event_uid)` in `DeviceEventIngestionService::ingest()`.

---

## 6. Power-Failure & Network-Failure Scenarios

| Scenario | Observed Signal | Backend & UI Behavior |
|---|---|---|
| **A. AC loses mains power while ESP32 remains powered** | Requires dedicated hardware mains-presence telemetry (e.g., optocoupler/CT sensor + UPS/battery-backed ESP32). **Not present in current hardware/firmware.** | Not simulated or fabricated. Preserves strict separation between connectivity, reported state, and mains availability. |
| **B. AC and ESP32 both lose power** | ESP32 stops sending heartbeats. | `elapsed > T` → `Checking` (`AC Unavailable`); `elapsed > 2T` → `Offline` (`Last known ON` / `Last known OFF` retained, never flipped to `OFF`). |
| **C. Network failure while AC and ESP32 remain powered** | ESP32 heartbeats cannot reach server. | Same timestamp-based `Checking` → `Offline` transitions; last confirmed AC state preserved. On reconnection, valid heartbeat immediately restores `Online` and processes fresh state reports. |

**Hardware Limitation:** From heartbeat absence alone, software cannot distinguish Scenario B (simultaneous AC + ESP32 power loss) from Scenario C (Wi-Fi/ISP outage) or ESP32-only power loss. Distinguishing AC mains loss requires: (1) independent power/UPS for the ESP32 and (2) an AC mains-presence or current sensor reporting a dedicated telemetry field.

---

## 7. Last-Confirmed-State Retention & Staleness Rules

Implemented authoritatively in `App\Models\AcUnit::presentedPowerState(?Carbon $now = null)`:

- `ac_state_snapshots.power_state` and `observed_at` are **never** altered by connectivity transitions.
- `is_available` is `true` **only** when `connectivity === Online`, `power_state` is `known_on` or `known_off`, and `! $snapshot->isStale()`.
- `Checking` immediately hides raw `ON`/`OFF` behind `AC Unavailable` (`is_available = false`, `is_stale = true`) while retaining the underlying `reported_power`.
- `Offline` surfaces `Last known ON` / `Last known OFF` (`tone = 'stale'`, amber styling) so stale state is never presented as a live physical confirmation.

---

## 8. AC Card Presentation & Frontend State Mapping

Implemented in `resources/views/acs/partials/results.blade.php`, `resources/views/acs/show.blade.php`, `resources/views/components/connectivity-badge.blade.php`, and `resources/js/app.js` (`acControl`):

| Connectivity | Last Reported AC State | Card Connectivity Chip | Card Reported-State Chip | Chip Styling |
|---|---|---|---|---|
| `Online` | `known_on` (fresh) | `Online` (green) | `ON` | Green (`bg-success-soft text-[#0d8c4e]`) |
| `Online` | `known_off` (fresh) | `Online` (green) | `OFF` | Neutral (`bg-[#f0f4f8] text-neutral`) |
| `Online` | `known_on` / `known_off` (stale snapshot) | `Online` (green) | `Stale ON` / `Stale OFF` | Amber (`bg-warning-soft text-[#b77405]`) |
| `Online` | `unknown` | `Online` (green) | `Unknown` | Neutral |
| `Checking` | `known_on` / `known_off` | `Checking` (amber) | `AC Unavailable` | Amber (`bg-warning-soft text-[#b77405]`) |
| `Checking` | `unknown` | `Checking` (amber) | `Unknown` | Neutral |
| `Offline` | `known_on` | `Offline` (red) | `Last known ON` | Amber (`bg-warning-soft text-[#b77405]`) |
| `Offline` | `known_off` | `Offline` (red) | `Last known OFF` | Amber (`bg-warning-soft text-[#b77405]`) |
| `Offline` | `unknown` | `Offline` (red) | `Unknown` | Neutral |

- Both **Grid view** and **Table view** bind to `acControl`'s live 1-second reactive getters (`connectivity`, `connectivityLabel`, `connectivityChipClass`, `reportedStateLabel`, `reportedStateChipClass`) with matching server-rendered initial HTML.
- No `ACTUAL: ON/OFF` label was added beside the rocker; existing Variant-7 layout, colors, spacing, rocker, and temperature dial are preserved.

---

## 9. `Last update` Timestamp Root Cause & Correction

- **Root Cause:** (1) `results.blade.php` rendered `$snapshot->observed_at` server-side while Alpine overwrote it with `device.last_seen_at`; (2) `DeviceEventIngestionService::processHeartbeat()` trusted device-supplied `occurred_at` (which falls back to `2026-01-01T00:00:00+00:00` in `docs/Gree_AIRWISE_PRO_004.ino` without NTP); (3) `nextUpdateSeconds` displayed `· next 0s` even when offline.
- **Correction:**
  - `devices.last_seen_at` is updated solely from server receipt time (`now()`) with monotonic protection.
  - `ac_state_snapshots.observed_at` is updated solely from valid state reports (never by heartbeat-only calls or command dispatch).
  - AC cards display `HB <relative>` (from `devices.last_seen_at`, with `· next Xs` **only** while `Online`) and expose a tooltip (`freshnessTooltip`) showing both `Last heartbeat: ...` and `Last confirmed AC state: ...`.
  - `acs/show.blade.php` displays two explicit lines: `Last heartbeat` and `Last confirmed state`.
  - `acControl::parseTimestampMs()` safely handles null/empty/invalid values (no `NaNd ago`) and distinguishes Unix seconds (`< 1e12`) from milliseconds (`>= 1e12`).

---

## 10. Database Columns & Relationships Involved

No new database migrations or schema changes were required. Existing tables/columns used:
- `devices`: `status`, `last_seen_at`, `offline_notified_at`, `serial_number`, `firmware_version`, `wifi_rssi_dbm`, `last_ip`
- `device_assignments`: `device_id`, `ac_unit_id`, `is_current`
- `ac_units`: `desired_power_state`, `desired_temperature_setpoint_c`
- `ac_state_snapshots`: `ac_unit_id`, `power_state`, `temperature_setpoint_c`, `source`, `observed_at`, `received_at`, `quality`
- `ac_state_history`: historical state transitions for `OnDurationCalculator`
- `ac_commands`: `status`, `desired_state`, `issued_at`, `expires_at`, `failure_code`, `failure_message`
- `device_events`: `device_id`, `event_uid`, `event_type`, `device_occurred_at`, `server_received_at`
- `global_polling_settings`: `key = 'heartbeat_interval_seconds'`, `value` (`30`–`600`)

---

## 11. Heartbeat API Behavior & Device Protocol

- **`POST /api/v1/heartbeat`** (`Api\DeviceController::unifiedHeartbeat`):
  - Preserves existing contract: validates `s` (boolean) and `t` (integer).
  - Calls `DeviceHealthService::recordHeartbeat($device, ..., now())` first (immediate `Online`).
  - Calls `AcStateProjectionService::applyConfiguration()` for reported state only (`ac_state_snapshots`).
  - Calls `ExecutionService::reconcileFromUnifiedHeartbeat()` for bulk/workflow/scheduled execution items.
  - Returns `{s: desiredPowerBool, t: desiredSetpoint, i: pollingInterval}`.
- **`POST /api/v1/device/heartbeat`** (`Api\DeviceController::heartbeat`):
  - Heartbeat-only endpoint; calls `DeviceEventIngestionService::ingest()` → `DeviceHealthService::recordHeartbeat($device, $message, server_received_at)`.
  - Never touches `ac_state_snapshots`.
- **`POST /api/v1/device/state`** (`Api\DeviceController::state`):
  - Updates `ac_state_snapshots` via `AcStateProjectionService::applyConfiguration()` without altering `desired_*`.

---

## 12. Backend Services, Controllers, Jobs & Scheduled Tasks Involved

- `App\Models\Device::connectivity(?Carbon $now = null)`
- `App\Models\AcUnit::connectivity(?Carbon $now = null)` & `presentedPowerState(?Carbon $now = null)`
- `App\Services\DeviceHealthService::recordHeartbeat()` & `detectOfflineDevices(?Carbon $now = null)`
- `App\Services\DeviceEventIngestionService::processHeartbeat()`
- `App\Services\AcStateProjectionService::applyConfiguration()`
- `App\Services\AcCommandService::create()`, `recordDesiredState()`, `supersedeConflicting()`, `expireStaleCommands()`
- `App\Services\AcFilterService::apply()` & `App\Http\Controllers\AcController::applyAcFilters()`
- `App\Http\Controllers\Api\DeviceController` & `App\Http\Controllers\Api\ManagerController`
- Scheduled commands in `routes/console.php`: `hvac:detect-offline`, `hvac:expire-commands`, `hvac:process-executions`, `hvac:run-schedules`, `hvac:rebuild-usage`, `queue:work --stop-when-empty --tries=3 --max-time=45`.

---

## 13. Concurrency, Locking, Race-Condition & Idempotency Protections

1. **Row-Locked Heartbeat Updates:** `DeviceHealthService::recordHeartbeat()` locks the `devices` row with `lockForUpdate()` inside `DB::transaction()` and enforces a monotonic guard (`$heartbeatAt->lt($existingLastSeen)` returns early).
2. **Atomic Offline Flagging:** `DeviceHealthService::detectOfflineDevices()` executes an atomic conditional `UPDATE ... WHERE status = 'active' AND offline_notified_at IS NULL AND last_seen_at < $threshold`. If a concurrent heartbeat updated `last_seen_at`, `0` rows match and no false offline notification is emitted.
3. **Event Deduplication:** `DeviceEventIngestionService::ingest()` deduplicates by `(device_id, event_uid)` with unique-constraint catch fallback.
4. **Command Idempotency & Supersession:** `AcCommandService::create()` enforces per-org `idempotency_key` and supersedes queued conflicting commands inside `DB::transaction()`.

---

## 14. Desired-State & Command-Delivery Behavior While Offline

- Both `AcController::command()` and `Api\ManagerController::command()` validate the request, create the `AcCommand` (superseding obsolete queued commands), and persist `ac_units.desired_power_state` / `desired_temperature_setpoint_c` via `AcCommandService::recordDesiredState()`.
- Reported physical state (`ac_state_snapshots`) and `observed_at` remain untouched.
- In `resources/js/app.js` (`acControl::send()`), when `! this.isOnline`, the toast explicitly informs the operator that the device is offline/checking and the request is queued for delivery on reconnection.

---

## 15. Reconnection & Latest-Command Reconciliation

- On reconnection via `POST /api/v1/heartbeat`, the server returns the latest `ac_units.desired_power_state` and `desired_temperature_setpoint_c` (latest intent wins; superseded commands are never replayed).
- If the device reports the opposite physical state from the desired state, `ac_state_snapshots` records the actual reported state, `ac_units.desired_*` remains unchanged (`hasPendingDesiredStateChange() === true`), and `ExecutionService::reconcileFromUnifiedHeartbeat()` keeps active execution items `AwaitingConfirmation` rather than falsely confirming or failing them.

---

## 16. Firmware Capabilities & Hardware Limitations

Inspected `docs/Gree_AIRWISE_PRO_004.ino`:
- **Hardware target:** ESP8266 (`ESP8266WiFi.h`, `IRremoteESP8266.h`, `IRGreeAC` on GPIO 4, `DHT22` on GPIO 5).
- **Current endpoints called:** Legacy split endpoints `/device/heartbeat`, `/device/state`, `/device/commands/pending`, `/device/commands/{id}/ack` on a 10-second loop (`cycleInterval = 10000`).
- **Critical hardware/firmware facts:**
  - `ACStatus` and `ACTemp` are in-RAM variables (`bool ACStatus = false; int ACTemp = 16;`), **not** physical AC telemetry; `executeCommand()` is currently in API-only mode (`IR operation skipped`).
  - No IR receiver decoding for handheld remotes is wired in `loop()`.
  - No AC mains-presence or current-sensing hardware telemetry is read or transmitted (`electricity_status` is declared at line 40 as `0` and never read from a sensor or sent to the API).
  - `getTimestamp()` falls back to `"2026-01-01T00:00:00+00:00"` if NTP (`time(nullptr) == 0`) has not synced — now safely neutralized on the backend by using server receipt time for `devices.last_seen_at`.

---

## 17. Temperature & Existing Control Functionality Preserved

- Temperature dial (`temp-dial-sm`), `+`/`−` buttons, `changeSetpoint()`, `canDecrease`, `canIncrease`, `dialPercent`, `desiredDialPercent`, and `AcCapabilityValidator` were **not** modified.
- Existing `AcTest::test_invalid_setpoint_is_rejected`, `AcTest::test_command_lifecycle`, and new `DeviceStateManagementTest::test_offline_commands_supersede_obsolete_intents_retain_temperature_and_never_mutate_reported_state` confirm temperature controls and desired-setpoint retention work identically.

---

## 18. Files Created & Modified

| File | Change | Responsibility |
|---|---|---|
| `app/Models/Device.php` | Modified | Deterministic `connectivity(?Carbon $now = null)` using single-instant `T` / `2T` evaluation |
| `app/Models/AcUnit.php` | Modified | Authoritative `presentedPowerState(?Carbon $now = null)` separating connectivity, availability, staleness, and timestamps |
| `app/Services/DeviceHealthService.php` | Modified | Row-locked monotonic `recordHeartbeat()` and atomic conditional `detectOfflineDevices(?Carbon $now = null)` |
| `app/Services/DeviceEventIngestionService.php` | Modified | Uses server receipt timestamp for `devices.last_seen_at` to prevent unsynced device clock poisoning |
| `app/Http/Controllers/AcController.php` | Modified | Added `connectivity=checking` filter support |
| `app/Services/AcFilterService.php` | Modified | Added `connectivity=checking` filter support |
| `app/Http/Controllers/Api/ManagerController.php` | Modified | Calls `recordDesiredState()` on `command()`; adds `presentation_label` and `is_available_for_confirmation` to `acPayload()` |
| `resources/views/components/connectivity-badge.blade.php` | Modified | Added `Checking` warning badge styling |
| `resources/views/acs/index.blade.php` | Modified | Added `Checking` option to Device filter dropdown |
| `resources/views/acs/partials/results.blade.php` | Modified | Uses `presentedPowerState()`, live Alpine bindings for connectivity & reported-state chips (grid + table), separated heartbeat/state freshness & tooltip |
| `resources/views/acs/show.blade.php` | Modified | Uses `presentedPowerState()` and displays separate `Last heartbeat` and `Last confirmed state` |
| `resources/js/app.js` | Modified | Live connectivity/staleness/presentation getters, safe timestamp parsing (`seconds` vs `ms`, `NaN`-safe), offline-only countdown suppression, offline command toast |
| `tests/Feature/DeviceStateManagementTest.php` | Created | 6 comprehensive feature/integration tests covering connectivity, boundaries, concurrency, power/network failures, offline commands, timestamps, and card rendering |

---

## 19. Tests Added & Outcomes

`tests/Feature/DeviceStateManagementTest.php` (6 tests, all passing):
1. `test_connectivity_transitions_and_exact_interval_boundaries_across_min_and_max_intervals` — Verifies `Unknown`, `30s`/`300s`/`600s` intervals, exact `T`, `T+1`, `2T`, `2T+1` boundaries, and `revoked`/`suspended`/`unprovisioned` overrides.
2. `test_valid_heartbeat_restores_online_immediately_and_protects_against_unsynced_device_clock_and_delayed_heartbeats` — Verifies immediate `Online` restoration, unsynced `2026-01-01` device clock neutralization, heartbeat-only isolation from `ac_state_snapshots`, and monotonic guard against delayed heartbeats.
3. `test_offline_detection_does_not_clobber_reconnected_device_and_handles_five_minute_cron_granularity` — Verifies `detectOfflineDevices()` preserves last confirmed `ON`, idempotency, 5-minute cron granularity, and non-clobbering after reconnection.
4. `test_presented_power_state_matrix_for_online_checking_offline_and_unknown` — Verifies all combinations of `Online`/`Checking`/`Offline` × `ON`/`OFF`/`Unknown`.
5. `test_offline_commands_supersede_obsolete_intents_retain_temperature_and_never_mutate_reported_state` — Verifies offline temperature + conflicting OFF→ON supersession, `observed_at` immutability, unified heartbeat `{s, t, i}` delivery on reconnection, and opposite-report handling.
6. `test_dashboard_cards_and_details_display_accurate_states_separated_timestamps_and_checking_filter` — Verifies Grid view, Table view, AC Details page, separated heartbeat/confirmed timestamps, and `connectivity=checking` filter.

---

## 20. Full Test-Suite & Frontend-Build Results

- **PHPUnit (`php vendor/bin/phpunit --testdox` on `ac_hvac_test`):** **`OK (62 tests, 362 assertions)`**, `0` failures, `0` skipped (`23.414s`).
- **Vite Build (`npm run build`):** Passed cleanly (`vite v6.4.5`, `66` modules transformed in `1.87s`).

---

## 21. Shared-Hosting Cron Limitations & Expected Connectivity-Detection Delay

- **Production Cron Frequency:** Namecheap Stellar shared hosting invokes `php artisan schedule:run` every **5 minutes** (`*/5 * * * *`).
- **UI & API Read Path (Zero Cron Delay):** `Device::connectivity()` and `acControl` evaluate `devices.last_seen_at` directly against the current clock on every page load, AJAX refresh, and 1-second browser tick. Therefore, **visual `Online → Checking → Offline` transitions on the dashboard occur accurately at `T` and `2T` with zero cron delay.**
- **Background Offline Notifications (`hvac:detect-offline`):** Because `hvac:detect-offline` only fires when cron executes `schedule:run`, offline alert notifications and `device_offline` activity logs can be delayed by **`0` to `300` seconds (up to 5 minutes)** after a device crosses `2T` (total notification latency: `2T` to `2T + 300s`).
- **Options for Tighter Notification Latency (Documented Only — Not Changed on Production):** Upgrading to a hosting plan/VPS supporting a 1-minute cron (`* * * * *`) reduces notification delay to `0–60s`.

---

## 22. Known Limitations, Unresolved Defects & Hardware-Dependent Requirements

1. **Physical Hardware Verification:** All tests ran against simulated HTTP requests and the isolated `ac_hvac_test` database. Real ESP32/IR hardware behavior has not been verified in this session.
2. **AC Mains-Loss Sensing (Hardware-Dependent):** Current firmware (`docs/Gree_AIRWISE_PRO_004.ino`) lacks an AC mains sensor and battery-backed ESP32 power, so simultaneous AC + ESP32 power loss cannot be distinguished from Wi-Fi/network loss by software.
3. **Browser E2E QA:** Live browser click-through of the 1-second Alpine ticker transitions across `T` and `2T` was verified via code inspection and Vite build, not Playwright E2E.
4. **Deferred Security/Debt Items:** Broad device-auth hardening (serial-only auth) and unrelated `acs/control.blade.php` cleanup remain explicitly deferred per project scope.

---

## 23. Deployment & Migration Requirements

- **Database Migrations:** None required (0 schema changes).
- **Production Deployment Steps (when authorized):** Pull code, upload locally built `public/build/` Vite assets (shared hosting has no Node/NPM), and run `php artisan view:clear && php artisan config:clear`. Do **not** alter the existing production cPanel Cron Job without separate approval.

---

## 24. Final Requirement-by-Requirement Acceptance Matrix

| Requirement | Verification Evidence | Classification |
|---|---|---|
| Three independent state dimensions (Connectivity, Reported, Desired) | `Device::connectivity()`, `AcUnit::presentedPowerState()`, `AcUnit::$fillable`, `DeviceStateManagementTest` | **Implemented and verified** *(software/simulated)* |
| Timestamp-based `Online` / `Checking` / `Offline` (`30–600s`, exact `T`/`2T` boundaries) | `Device.php`, `app.js`, `DeviceStateManagementTest::test_connectivity_transitions...` | **Implemented and verified** *(software/simulated)* |
| Immediate `Online` restoration on valid heartbeat | `DeviceHealthService::recordHeartbeat()`, `DeviceStateManagementTest` | **Implemented and verified** *(software/simulated)* |
| Concurrency-safe heartbeat & offline detection (monotonic + atomic UPDATE) | `DeviceHealthService.php`, `DeviceStateManagementTest` | **Implemented and verified** *(software/simulated)* |
| Scenario A: AC mains loss while ESP32 stays powered | Firmware audit (`docs/Gree_AIRWISE_PRO_004.ino` lacks mains sensor/UPS) | **Hardware-dependent** |
| Scenario B & C: Power loss & network failure preserve last confirmed state, never infer `OFF` | `DeviceHealthService.php`, `AcUnit.php`, `DeviceStateManagementTest` | **Implemented and verified** *(software/simulated)* |
| AC card presentation (`Checking` → `AC Unavailable`, `Offline` → `Last known ON/OFF`) | `results.blade.php`, `show.blade.php`, `app.js`, `DeviceStateManagementTest` | **Implemented and verified** *(software/simulated; browser QA pending)* |
| `Last update` timestamp root cause fixed & heartbeat vs confirmed state separated | `DeviceEventIngestionService.php`, `results.blade.php`, `show.blade.php`, `app.js`, `DeviceStateManagementTest` | **Implemented and verified** *(software/simulated)* |
| Offline controls, latest desired state wins, supersession, opposite report stays pending | `AcCommandService.php`, `ManagerController.php`, `BulkExecutionHeartbeatAndRetryTest`, `DeviceStateManagementTest` | **Implemented and verified** *(software/simulated)* |
| Temperature & existing controls preserved untouched | `AcTest`, `DeviceStateManagementTest`, `npm run build` | **Implemented and verified** |
| Shared-hosting 5-minute cron compatibility documented | Section 21 above + `routes/console.php` | **Implemented and verified** |
| Physical ESP32/IR hardware verification | Not executed (no physical hardware attached) | **Hardware-dependent** |
