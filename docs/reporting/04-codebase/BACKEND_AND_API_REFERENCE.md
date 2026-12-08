# Backend, Services, Middleware, Policies & API Reference

**Last Verified:** 2026-12-08 (`php artisan route:list --except-vendor` = 100 routes)

---

## 1. Middleware & Policies

### Custom Middleware (`app/Http/Middleware/`)
1. **`AssignRequestId`** (Global — `bootstrap/app.php:20`): Reads `X-Request-Id` or generates UUIDv4; attaches to request attributes and response header.
2. **`EnsureOrganizationMembership`** (`organization` alias): Resolves `$user->currentOrganization()`, aborts `403` if none/inactive, binds `organization` onto `$request->attributes`.
3. **`AuthenticateDevice`** (`device.auth` alias): Extracts `X-Device-Serial` header or `device_serial_number` body, validates format via `DeviceSerialService`, authenticates active `Device` via `DeviceAuthService::authenticateBySerialNumber()`, binds `device` onto `$request->attributes`.

### Policies (`app/Policies/`)
| Policy | Enforced Rule | Usage Status |
|---|---|---|
| `AcUnitPolicy` | `view`, `update`, `control` → `$user->belongsToOrganization($ac->organization_id)` | Used in `AcController` & `Api\ManagerController` (`command()` checks `view` instead of `control`) |
| `SitePolicy`, `SpacePolicy` | `$user->belongsToOrganization($model->organization_id)` | **Unused** — `LocationsController` uses `findNode()` instead |
| `AcGroupPolicy`, `ActionDefinitionPolicy`, `WorkflowPolicy`, `SchedulePolicy`, `ExecutionRunPolicy` | `$user->belongsToOrganization($model->organization_id)` | Used in Operations controllers. **Gap:** Does not check active session `$organization->id` for multi-org users, and no RBAC role differentiation |

---

## 2. Controllers Reference (23 Controllers)

### Core Web Controllers (`app/Http/Controllers/`)
- **`AuthController`**: `showLogin`, `login` (5/min throttle), `logout`.
- **`DashboardController`**: `index` — KPI cards, daily usage chart, location breakdown, recent alerts & activity.
- **`LocationsController`**: `index`, `store`, `update`, `destroy` for `site|building|floor|space`.
- **`AcController`**: `index` (supports `?partial=1`), `store`, `show`, `update`, `assignDevice`, `updateRemotePolicy`, `control`, `command` (calls `create()` + `recordDesiredState()`), `commandStatus`.
- **`AnalyticsController`**: `index` — period-filtered ON duration & setpoint analytics.
- **`ActivityController`**: `index` — filterable activity log.
- **`ReportController`**: `index`, `store` (sync PDF/CSV), `download`, `destroy`.
- **`NotificationController`**: `index`, `markRead`, `markAllRead`.
- **`SettingsController`**: `index`, `updateOrganization`, `updateProfile`, `updatePassword`, `updateNotificationPreferences`, `updatePolicy`.
- **`PollingSettingsController`**: `edit`, `update` (mutates global singleton `GlobalPollingSetting` without role guard or audit log).
- **`SimulatorController`** (local-only): `index`, `action`.

### Bulk Operations & Automation Controllers (`app/Http/Controllers/`)
- **`OperationsController`**: `index` (operations hub KPIs, recent runs, upcoming schedules).
- **`AcGroupController`**: `index`, `store`, `show`, `update`, `destroy`, `updateStatus`, `addMembers`, `removeMember`.
- **`ActionDefinitionController`**: `index`, `store`, `update`, `destroy` (no `updateStatus`).
- **`BulkActionController`**: `create`, `store`.
- **`WorkflowController`**: `index`, `store`, `show`, `update`, `destroy`, `storeStep`, `destroyStep`, `run` (no duplicate/status/step-edit).
- **`ScheduleController`**: `index`, `store`, `show`, `update`, `destroy`, `updateStatus`, `run`.
- **`ExecutionRunController`**: `index`, `show`, `cancel`, `retryItem`.

### API Controllers (`app/Http/Controllers/Api/`)
- **`ApiController`**: Base `ok($data, $status, $meta)` and `error($code, $message, $status, $details)` envelope helpers.
- **`Api\AuthController`**: `login` (session + CSRF), `logout`.
- **`Api\ManagerController`**: `me`, `overview`, `locations`, `acs`, `ac`, `command` (**BUG:** omits `recordDesiredState()`), `commandStatus`, `analytics`, `activity`, `notifications`, `markNotificationRead`, `markAllNotificationsRead`, `reports`, `generateReport`, `downloadReport`, `settings`, `updatePolicy`.
- **`Api\DeviceController`**: `unifiedHeartbeat` (`POST /api/v1/heartbeat`), plus legacy `heartbeat`, `config`, `pendingCommands`, `acknowledge`, `transmissionResult`, `state`, `remoteEvent`, `event`, `policyAck`.

---

## 3. Services Reference (25 Services) & Jobs (2)

| Service | Primary Responsibility | Key Public Methods |
|---|---|---|
| `AcCapabilityValidator` | Validates `desired_state` against validated `IrProfileVersion` | `validateDesiredState()` |
| `AcCommandService` | Command lifecycle, idempotency, superseding queued power commands, desired-state write, expiry | `create()`, `recordDesiredState()`, `supersedeConflicting()`, `expireStaleCommands()` |
| `AcStateProjectionService` | Projects reported/inferred state into `AcStateSnapshot` + `AcStateHistory`; triggers usage rebuild | `applyConfiguration()`, `applyPowerState()` |
| `DeviceEventIngestionService` | Idempotent (`device_id + event_uid`) ingestion for 6 legacy event types | `ingest()`, `normalizeState()` |
| `DeviceHealthService` | Heartbeat tracking, reconnect alerts, offline detection (`> 2×` polling interval) | `recordHeartbeat()`, `detectOfflineDevices()` |
| `DeviceAuthService` | Active serial lookup & legacy token revocation | `authenticateBySerialNumber()`, `revoke()` |
| `DeviceSerialService` | `HVAC-ESP32-YYYY-NNNNNN` generation & validation | `generateSerialNumber()`, `validateSerialNumber()`, `findBySerialNumber()` |
| `DeviceAssignmentService` | Transactional 1:1 device-to-AC assignment | `assign()` |
| `RemotePolicyResolver` | Hierarchical policy resolution & device policy sync | `effective()`, `effectiveForScope()`, `setPolicy()`, `syncAffectedDevices()` |
| `OnDurationCalculator` | Computes ON/unknown seconds & intervals from `AcStateHistory` | `calculate()` |
| `UsageAggregationService` | Daily usage aggregation & analytics queries (**BUG:** raw JSON decode in `averageSetpoint`/`setpointSeries`; `rebuildForAc` rebuilds whole org) | `rebuildDay()`, `rebuildRange()`, `rebuildForAc()`, `totals()`, `dailySeries()`, `byAc()`, `byBuilding()`, `averageSetpoint()`, `setpointSeries()` |
| `ReportService` | Synchronous PDF (DomPDF) & CSV generation (**BUG:** raw JSON in `stateHistory`) | `request()`, `build()` |
| `ActivityService` / `AuditService` / `NotificationService` | Activity logging, audit logging (before/after + `request_id`), in-app notification fan-out | `record()`, `notify()`, `notifyAdmins()` |
| `QueueDeviceMessagePublisher` | `DeviceMessagePublisher` implementation marking commands `Published` | `publish()` |
| `SimulatorService` | Local dev simulator feeding `DeviceEventIngestionService` | `completeCommand()`, `heartbeat()`, `remoteAction()`, `unknownSignal()`, `stateReport()` |
| `AcGroupService` | Group CRUD, status, membership, `AcGroupEvent` logging | `create()`, `update()`, `setStatus()`, `delete()`, `addMembers()`, `removeMember()`, `syncMembers()` |
| `AcFilterService` | Applies 8 filter criteria (`site/building/floor/space/q/state/connectivity/status`) | `apply()` |
| `TargetResolver` / `TargetResolution` | Resolves `group`, `filter`, or `manual` targets to org-scoped `AcUnit`s | `resolve()` |
| `ExecutionService` | Bulk & workflow run engine, batching, reconciliation, retries, cancellation (1,035 lines; **multiple critical bugs** — see Bulk Ops Audit) | `startBulkRun()`, `startWorkflowRun()`, `advance()`, `cancel()`, `retryItem()` |
| `ScheduleService` / `SchedulePlanner` | Schedule CRUD, timezone-aware recurrence calc, due-schedule dispatch, misfire/overlap handling | `create()`, `update()`, `setStatus()`, `delete()`, `runDue()`, `trigger()`, `nextRunAfter()` |

**Jobs:**
- `PublishAcCommand`: `tries=3, backoff=5`, calls `DeviceMessagePublisher::publish()`.
- `SimulateCommandLifecycle`: local-only auto-responder calling `SimulatorService::completeCommand()`.

---

## 4. Complete Route Surface Summary (100 Registered Routes)

| Group | Prefix / Middleware | Endpoints |
|---|---|---|
| **Web Auth** | `web`, `guest` / `auth` | `GET /`, `GET/POST /login`, `POST /logout` |
| **Web Portal (Core)** | `web`, `auth`, `organization` | `/overview`, `/locations` (CRUD), `/air-conditioners` (CRUD, `/control`, `/commands`, `/device`, `/remote-policy`), `/commands/{command}`, `/analytics`, `/activity`, `/reports` (CRUD + `/download`), `/notifications` (`read`, `read-all`), `/settings` (`organization`, `profile`, `password`, `notifications`, `policy`, `polling`) |
| **Web Portal (Operations)** | `web`, `auth`, `organization` | `/operations`, `/operations/groups` (CRUD, `/status`, `/members`), `/operations/actions` (CRUD), `/operations/bulk` (GET/POST), `/operations/workflows` (CRUD, `/steps`, `/run`), `/operations/schedules` (CRUD, `/status`, `/run`), `/operations/runs` (index, show, `/cancel`, `/items/{item}/retry`) |
| **Web Local Dev** | `web`, `auth`, `organization` (`local` env only) | `GET /dev/simulator`, `POST /dev/simulator/action` |
| **Manager JSON API** | `/api/v1`, `web` (session+CSRF), `auth`, `organization` | `POST /auth/login` (`throttle:10,1`), `POST /auth/logout`, `GET /me`, `/overview`, `/locations`, `/acs`, `/acs/{ac}`, `POST /acs/{ac}/commands` (`throttle:30,1`), `GET /commands/{command}`, `/analytics`, `/activity`, `/notifications` (`read`, `read-all`), `/reports` (index, store, download), `/settings`, `PUT /policies` |
| **IoT Device API** | `/api/v1`, `device.auth`, `throttle:120,1` | `POST /heartbeat` (unified), `POST /device/heartbeat`, `GET /device/config`, `GET /device/commands/pending`, `POST /device/commands/{command}/ack`, `POST /device/commands/{command}/transmission-result`, `POST /device/state`, `POST /device/remote-events`, `POST /device/events`, `POST /device/policy/ack` |
