# IoT & ESP32 Device Communication Architecture

**Last Verified:** 2026-12-08 (`main` @ `c064338`)

---

## 1. Overview: Dual Parallel Device Protocols

The backend currently implements **two distinct IoT communication protocols** under `routes/api.php`, both protected by `middleware(['device.auth', 'throttle:120,1'])` (`AuthenticateDevice` — serial-number-only authentication via `X-Device-Serial` header or `device_serial_number` body field):

1. **Unified Heartbeat Protocol (`POST /api/v1/heartbeat`)** — `Api\DeviceController::unifiedHeartbeat()` (`app/Http/Controllers/Api/DeviceController.php:55-111`).
   - Introduced in commit `e1d6e2b` and documented in `FINAL_REPORT.md` (but **missing** from `docs/DEVICE_API_DOCUMENTATION.md`).
   - Stateless desired-state sync: device posts current `{s: bool, t: int}` and receives desired `{s: bool|null, t: int|null, i: int}` where `i` is `GlobalPollingSetting::getInterval()` (30–600s, default 30s).
   - **Critical Limitation:** Does **not** write a `DeviceEvent`, does **not** update `devices.last_ip`, and does **not** update `AcCommand` or `ExecutionItem` status!
2. **Legacy Event-Driven Command-Polling Protocol (`/api/v1/device/*`)** — `Api\DeviceController` (`lines 113-336`), documented in `docs/DEVICE_API_DOCUMENTATION.md`.
   - Endpoints: `POST /device/heartbeat`, `GET /device/config`, `GET /device/commands/pending`, `POST /device/commands/{command}/ack`, `POST /device/commands/{command}/transmission-result`, `POST /device/state`, `POST /device/remote-events`, `POST /device/events`, `POST /device/policy/ack`.
   - Routes through `DeviceEventIngestionService::ingest()` (`app/Services/DeviceEventIngestionService.php`), which enforces `device_id + event_uid` idempotency and drives `AcCommand` transitions (`published → received → completed/failed/expired`).

---

## 2. End-to-End Communication Lifecycle Diagram

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Organization Admin
    participant Web as AcController / ExecutionService
    participant DB as MySQL (ac_units, ac_commands, ac_state_snapshots)
    participant Queue as PublishAcCommand Job
    participant Dev as ESP32 / Simulator
    participant API as Api\DeviceController

    Admin->>Web: Request ON / OFF / Setpoint (Dashboard or Bulk Op)
    Web->>Web: AcCapabilityValidator::validateDesiredState()
    Web->>DB: AcCommandService::create() → INSERT ac_commands (status=created)
    Web->>DB: AcCommandService::supersedeConflicting() (power commands only)
    Web->>DB: AcCommandService::recordDesiredState() → UPDATE ac_units.desired_*
    Note over Web,DB: BUG: Api\ManagerController::command() omits recordDesiredState()
    Web->>Queue: Dispatch PublishAcCommand
    Queue->>DB: UPDATE ac_commands SET status=published (requires worker!)
    Web-->>Admin: 201 Created (optimistic desired state shown immediately)

    alt Protocol A: Unified Heartbeat (POST /api/v1/heartbeat)
        Dev->>API: POST /api/v1/heartbeat [X-Device-Serial] {s, t}
        API->>DB: DeviceHealthService::recordHeartbeat() (last_seen_at)
        API->>DB: AcStateProjectionService::applyConfiguration() (Reported state)
        API->>DB: Read ac_units.desired_power_state & desired_temperature_setpoint_c
        API-->>Dev: 200 OK {data: {s, t, i}}
        Dev->>Dev: Compare desired vs local; transmit IR if different
        Dev->>API: Next heartbeat reports updated {s, t}
        API->>DB: AcStateProjectionService updates ac_state_snapshots + ac_state_history
        Note over API,DB: GAP: unifiedHeartbeat never updates ac_commands or execution_items!
    else Protocol B: Legacy Command Polling (/api/v1/device/*)
        Dev->>API: GET /api/v1/device/commands/pending
        API-->>Dev: 200 OK [published/received non-expired commands]
        Dev->>API: POST /api/v1/device/commands/{id}/ack {result: accepted}
        API->>DB: UPDATE ac_commands SET status=received
        Dev->>Dev: Transmit IR command
        Dev->>API: POST /api/v1/device/commands/{id}/transmission-result {result: transmitted}
        API->>DB: UPDATE ac_commands SET status=completed; snapshot quality=inferred
        Dev->>API: POST /api/v1/device/state {power, temperature_setpoint_c}
        API->>DB: UPDATE ac_state_snapshots quality=reported
    end
```

---

## 3. Critical State Distinctions Audit (§8.1)

| Required Distinction | Preserved? | Actual Behavior & Evidence |
|---|---|---|
| **Desired power vs. reported power** | **Yes (with bugs)** | Stored separately in `ac_units.desired_power_state` vs `ac_state_snapshots.power_state`. **Bugs:** `AcUnit::hasPendingDesiredStateChange()` (`AcUnit.php:201-206`) compares `'on'/'off'` vs `'known_on'/'known_off'` (always returns `true`); `Api\ManagerController::command()` (`ManagerController.php:217`) forgets to call `recordDesiredState()`. |
| **Desired temperature vs. reported temperature** | **Yes** | Stored separately in `ac_units.desired_temperature_setpoint_c` vs `ac_state_snapshots.temperature_setpoint_c`. Heartbeat never overwrites desired values. |
| **Device connectivity vs. AC physical state** | **Yes** | `Device::connectivity()` (`Device.php:75-100`) computes `Online` (≤ 1× interval), `Checking` (≤ 2× interval), `Offline` (> 2× interval), `Unknown` (`last_seen_at IS NULL`) from `GlobalPollingSetting::getInterval()`. `PowerState` is completely separate (`known_on`, `known_off`, `unknown`, `stale`). |
| **Command acceptance vs. delivery** | **Yes (legacy only)** | `CommandStatus` separates `created → published → received → transmission_attempted → completed/failed/expired`. `unifiedHeartbeat` does not track delivery against `AcCommand` or `ExecutionItem`. |
| **Delivery vs. physical confirmation** | **Yes (with bugs)** | `DeviceEventIngestionService::processTransmissionResult()` (`:350-405`) sets `StateQuality::Inferred`, while `state.report` and `unifiedHeartbeat` set `StateQuality::Reported`. **Bug in Bulk Ops:** `ExecutionService::reconcileItem()` (`ExecutionService.php:337-350`) treats an opposite reported state as immediate `Failed` (`state_mismatch`) instead of keeping it `AwaitingConfirmation`. |
| **Offline devices preserve last confirmed AC state** | **Yes** | `DeviceHealthService::detectOfflineDevices()` (`DeviceHealthService.php:55-114`) only sets `devices.offline_notified_at` and emits alerts; it never touches `ac_state_snapshots`. |
| **Missing device reports NOT interpreted as OFF** | **Yes** | Missing reports transition snapshots to `stale` after `config('hvac.state_stale_after_minutes', 5)` (`AcStateSnapshot::isStale()`), and `OnDurationCalculator` counts unknown/stale time in `unknown_seconds`, never OFF. |
| **Conflicting desired power commands** | **Yes (power only)** | `AcCommandService::supersedeConflicting()` (`AcCommandService.php:132-149`) marks queued (`created`/`published`) commands for the same AC `expired` (`failure_code: 'superseded'`) when a new `power` command is created, and `recordDesiredState()` overwrites `ac_units.desired_power_state` (latest wins). **Gap:** Does not supersede queued `set_temperature` commands. |

---

## 4. Device Authentication & Security Audit

- **Mechanism:** `AuthenticateDevice` (`app/Http/Middleware/AuthenticateDevice.php:20-56`) extracts serial from `X-Device-Serial` header or `device_serial_number` body field, validates format (`^HVAC-ESP32-\d{4}-\d{6}$` via `DeviceSerialService`), and calls `DeviceAuthService::authenticateBySerialNumber()` (`status = 'active'`).
- **Risks:**
  1. **Predictable sequential serials:** `HVAC-ESP32-2026-000001`, `000002`, etc. No bearer token, HMAC, or mTLS.
  2. **Enumeration oracle:** Distinct error codes (`DEVICE_SERIAL_INVALID` vs `DEVICE_NOT_FOUND`) allow probing valid serials.
  3. **Cross-device command IDOR (`Api\DeviceController.php:204-250`):** `acknowledge()` and `transmissionResult()` bind `AcCommand $command` globally before checking `$command->device_id === $device->id`. A duplicate `event_id` short-circuits `DeviceEventIngestionService::ingest()` (`:45-49`) and returns `$this->commandState($command)` for another tenant's command.
  4. **Unvalidated generic event payload (`Api\DeviceController::event():316`):** Passes raw `$request->all()` into `DeviceEventIngestionService::ingest()` without per-message-type field validation.
  5. **Race condition in serial generation:** `DeviceSerialService::generateSerialNumber()` (`:32-51`) uses `MAX(serial_number)` without locking.

---

## 5. Firmware Audit (`docs/Gree_AIRWISE_PRO_004.ino`) & Simulator Compatibility

### Firmware (`docs/Gree_AIRWISE_PRO_004.ino`) — **BROKEN / INCOMPATIBLE**
1. **Will not compile:** `addSerialHeader()` (`:813`, `:843`), `getTimestamp()` (`:819`, `:850`), and `makeEventId()` (`:832`, `:865`) are defined twice.
2. **Wrong target hardware:** Includes `ESP8266WiFi.h`, `ESP8266HTTPClient.h`, `ESP8266WebServer.h` (ESP8266, not ESP32).
3. **Protocol mismatch:** Calls legacy `/device/heartbeat`, `/device/state`, `/device/commands/pending` on a hardcoded 10s loop; never calls `POST /api/v1/heartbeat` and ignores `GlobalPollingSetting`.
4. **Dead command execution loop:** `pollAndExecuteCommands()` (`:954-1014`) calls `acknowledgeCommand()` and `reportState()` with unchanged `ACStatus = false, ACTemp = 16`, never calling `executeCommand()` (`:1070`) or `reportTransmissionResult()` (`:1043`). Commands stall in `received` until expired.
5. **NTP fallback trap:** `getTimestamp()` falls back to `2026-01-01T00:00:00+00:00` when unsynced, causing `AcStateProjectionService` to reject reports as out-of-order.
6. **Security & EEPROM bugs:** `secureClient.setInsecure()` (`:873`) disables TLS verification; hardcoded SoftAP credentials (`:32-33`); overlapping EEPROM writes at offset 139 (`:200-205`).

### Local Simulator (`SimulatorController`, `SimulatorService`, `SimulateCommandLifecycle`)
- Properly restricted to `app()->environment('local')` and `config('hvac.simulator.auto_respond')`.
- Exercises only the **legacy** `DeviceEventIngestionService` pipeline, not `POST /api/v1/heartbeat`.
- Minor quirk: `SimulatorService::heartbeat()` (`:56`) sends typo key `wifi_rssi_dbmm`, worked around in `DeviceHealthService::recordHeartbeat()` (`:26`).
