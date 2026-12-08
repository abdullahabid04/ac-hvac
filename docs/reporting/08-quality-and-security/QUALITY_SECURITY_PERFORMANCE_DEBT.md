# Code Quality, Security, Performance, Git & Technical Debt Audit

**Audit Date:** 2026-12-08  
**Branch:** `main` (`origin/main`) @ `c064338` (clean working tree)

---

## 1. Prioritized Issue & Technical Debt Register

### Critical Issues

| ID | Title | Category | Evidence / Affected Files | Impact | Recommended Fix |
|---|---|---|---|---|---|
| **ISS-001** | **Multi-AC Bulk Execution Idempotency Key Collision** | Bulk Ops / Correctness | `app/Services/ExecutionService.php:1018-1021`, `AcCommandService.php:33-41` | `idempotencyKey()` omits `$item->id` / `$item->ac_unit_id`. Items 2..N in every multi-AC bulk run collide and attach to AC #1's `AcCommand`. | Include `$item->id` (or `$item->ac_unit_id`) in `idempotencyKey()`. |
| **ISS-002** | **Unified Heartbeat Disconnected from Bulk Execution Tracking** | IoT / Bulk Ops | `app/Http/Controllers/Api/DeviceController.php:55-111`, `ExecutionService.php:259-353` | Devices using `POST /api/v1/heartbeat` never mark `AcCommand`/`ExecutionItem` as `Delivered` or `Confirmed`; all runs expire. | Reconcile active `ExecutionItem`s on `unifiedHeartbeat` delivery & matching reported state. |
| **ISS-003** | **Cross-Device / Cross-Tenant Command IDOR & Enumeration** | Security | `app/Http/Controllers/Api/DeviceController.php:204-250`, `DeviceEventIngestionService.php:45-67` | Route binding loads `AcCommand` globally before checking device/org ownership; duplicate `event_id` leaks `$this->commandState($command)`; 404 vs 422 oracle exposes UUIDs. | Scope `AcCommand` lookup by `device_id` + `organization_id` in controller before `ingest()`. |
| **ISS-004** | **Predictable Sequential Serial-Only Device Auth (No Secret)** | Security / IoT | `AuthenticateDevice.php:20-56`, `DeviceSerialService.php:32-51`, `DeviceAuthService.php:17-22` | Sequential `HVAC-ESP32-YYYY-NNNNNN` serials + distinct `INVALID`/`NOT_FOUND` errors allow device enumeration, heartbeat spoofing, and `/device/config` exfiltration. | Add per-device secret token / HMAC / mTLS for production; unify 401 error response; lock serial generator. |
| **ISS-005** | **Cross-Tenant Global Polling Interval Mutation** | Security | `app/Http/Controllers/PollingSettingsController.php:16-36`, `GlobalPollingSetting.php` | Any authenticated user in any organization can modify the global singleton `heartbeat_interval_seconds` affecting all tenants, with no role check or audit log. | Scope polling interval per organization (or restrict global setting to a platform super-admin) + add `AuditService` logging. |
| **ISS-006** | **Shared-Hosting Queue Worker Gap** | Architecture / Ops | `AcCommandService.php:89`, `config/queue.php:16`, `routes/console.php` | `PublishAcCommand` queues onto `database` connection, but `routes/console.php` does not schedule `queue:work --stop-when-empty`. Commands stay `Created` forever without a worker. | Either publish synchronously when `QUEUE_CONNECTION=sync`/shared-hosting or schedule `queue:work --stop-when-empty --max-time=50`. |
| **ISS-007** | **Retry Safeguard Violation (`Confirmed` Items Retryable)** | Bulk Ops / Safety | `app/Services/ExecutionService.php:907-931`, `runs/show.blade.php:114` | `retryItem()` permits retrying `Confirmed`/`Skipped`/`Cancelled` items and lacks obsolete-desired-state protection; UI hides Retry on finished runs. | Restrict `retryItem()` to `[Failed, Expired]`, check latest desired state, show Retry on finished runs, set `trigger='manual_retry'` & `actor_id`. |

### High Issues

| ID | Title | Category | Evidence / Affected Files | Impact | Recommended Fix |
|---|---|---|---|---|---|
| **ISS-008** | **Automatic Retry Never Triggers on Failed/Expired Commands** | Bulk Ops | `app/Services/ExecutionService.php:269, 288, 337, 463, 497-529` | `handleTransientFailure()` only runs on exception in `commands->create()`, never on `CommandStatus::Failed`/`Expired`. | Route eligible `Failed`/`Expired` reconciliations through backoff retry scheduler up to `max_attempts`. |
| **ISS-009** | **Opposite State Report Marks ExecutionItem `Failed`** | Bulk Ops / IoT | `app/Services/ExecutionService.php:337-350` | Violates §11.10; opposite reports must stay `AwaitingConfirmation`/pending until confirmed or expired. | Keep item `AwaitingConfirmation` on opposite report; record `last_reported`. |
| **ISS-010** | **Workflow Execution Reads Live Steps Instead of Snapshot** | Bulk Ops | `app/Services/ExecutionService.php:533-539` | Editing or deleting a workflow mid-run mutates/breaks active executions. | Execute strictly from `$run->config_snapshot['workflow']['steps']`. |
| **ISS-011** | **Schedule Misfire Catch-Up Burst & `Skip` Policy Bug** | Bulk Ops / Scheduling | `app/Services/ScheduleService.php:199-215, 314-328` | Downtime causes N consecutive catch-up runs; `MisfirePolicy::Skip` behaves like `WithinWindow`; same-day past `once` saves `next_run_at = null`. | Advance from `max($scheduledFor, now())`; skip immediately on late `MisfirePolicy::Skip`; validate full timestamp on `once`. |
| **ISS-012** | **Standalone AC Control Panel Broken (Alpine Mismatch)** | Frontend | `resources/views/acs/control.blade.php:106-211`, `AcController.php:244-255`, `resources/js/app.js:190-381` | References 5 removed Alpine properties (`pending`, `requestedSetpoint`, `phaseLabel`, `phase`, `command`); control config lacks desired state. | Align `control.blade.php` & `AcController::control()` with `acControl` Alpine component. |
| **ISS-013** | **Manager API `command()` Omits `recordDesiredState()`** | Backend / API | `app/Http/Controllers/Api/ManagerController.php:217` | Commands issued via `POST /api/v1/acs/{ac}/commands` never update `ac_units.desired_*` and are invisible to `POST /api/v1/heartbeat`. | Call `$this->commands->recordDesiredState()` (or move it inside `AcCommandService::create()`). |
| **ISS-014** | **Heartbeat Triggers Org-Wide Usage Rebuild** | Performance | `AcStateProjectionService.php:109`, `UsageAggregationService.php:54-64` | Every single heartbeat/state report rebuilds daily usage for **every AC in the entire organization** inside a DB transaction. | Rebuild only the single `$ac` (or defer to `hvac:rebuild-usage`). |
| **ISS-015** | **Broken `averageSetpoint()`, `setpointSeries()` & `stateHistory()` JSON Decode** | Backend / Analytics | `UsageAggregationService.php:222-280`, `ReportService.php:180-205` | `DB::table('ac_state_history')` returns raw JSON strings, so `is_array()` is always `false`; analytics setpoint metrics always return `null`/`[]`. | `json_decode($row->new_value, true)` before checking `is_array()`. |
| **ISS-016** | **Broken Eloquent Relations in `Site` & `Building`** | Database / Models | `app/Models/Site.php:22-30,39-47`, `app/Models/Building.php:27-30` | `Site::floors()`, `Site::spaces()`, `Building::spaces()` use `hasMany` on nonexistent `site_id`/`building_id` columns → SQL errors if called. | Fix using `hasManyThrough` or remove broken helpers. |
| **ISS-017** | **Broken `AcUnit::hasPendingDesiredStateChange()`** | Models | `app/Models/AcUnit.php:201-206` | Compares `'on'/'off'` vs `'known_on'/'known_off'`; always returns `true` when desired power is set. | Map `PowerState::KnownOn` → `'on'` and `PowerState::KnownOff` → `'off'`. |
| **ISS-018** | **Firmware (`docs/Gree_AIRWISE_PRO_004.ino`) Uncompilable & Incompatible** | IoT / Firmware | `docs/Gree_AIRWISE_PRO_004.ino:32-33,57,112,200-205,813-873,954-1070` | Duplicate functions, ESP8266 headers, dead `executeCommand()`/`reportTransmissionResult()`, TLS `setInsecure()`, EEPROM corruption, ignores `unifiedHeartbeat`. | Rewrite/clean firmware for ESP32 targeting `POST /api/v1/heartbeat` with TLS CA verification. |
| **ISS-019** | **Hardcoded Demo Credentials on Production Login Form** | Security / Frontend | `resources/views/auth/login.blade.php:90,94` | Pre-fills `admin@gift.edu.pk` and `value="password"` unconditionally in all environments. | Gate pre-fill strictly behind `app()->environment('local')`. |
| **ISS-020** | **5 Bulk Ops Migrations Pending on Local Dev DB (`ac_hvac`)** | Database / Ops | `database/migrations/2026_12_08_*.php` | `php artisan migrate:status` shows all 5 Bulk Ops migrations `Pending` on `ac_hvac`; visiting `/operations` will throw table-not-found errors until migrated. | Run `php artisan migrate` when ready for development/testing. |

### Medium Issues

| ID | Title | Evidence | Recommended Fix |
|---|---|---|---|
| **ISS-021** | **Broken "Add AC" Modal (`addOpen` undefined) & `partial=1` AJAX Leakage** | `acs/index.blade.php:34,107,116`, `acs/partials/results.blade.php:3-8,36-49,319` | Define `addOpen: false` in `acFilters`; strip `partial` from sort/pagination URLs. |
| **ISS-022** | **Uncached N+1 DB Query in `Device::connectivity()`** | `app/Models/Device.php:86`, `GlobalPollingSetting.php:22-31` | Cache `GlobalPollingSetting::getInterval()` in request/cache store and invalidate on update. |
| **ISS-023** | **Soft-Delete vs. Unique Name Collisions** | `2026_12_08_000100..000300` (`ac_groups`, `action_definitions`, `workflows`) | Include `deleted_at` or active-only generated column in unique index, or validate cleanly. |
| **ISS-024** | **Missing DB Lock in `ExecutionService::advance()`** | `app/Services/ExecutionService.php:207-240` | Wrap run advancement in `lockForUpdate()` / cache lock to prevent duplicate `ExecutionAttempt` crashes. |
| **ISS-025** | **Unvalidated Generic Event Payload in `Api\DeviceController::event()`** | `app/Http/Controllers/Api/DeviceController.php:316` | Validate per-`message_type` payload schema before `ingest()`. |
| **ISS-026** | **Multi-Org Session Mismatch & Unscoped Blade Lookup** | Operations policies + `schedules/show.blade.php:70` | Verify `$model->organization_id === $organization->id` on all update/delete/run actions; scope `AcGroup` query in controller. |
| **ISS-027** | **Missing Operations Reporting, Live Target Preview & Complete Audit Events** | `COMPLETION_AUDIT.md` §§11.3, 11.13, 11.14 | Implement Operations CSV/PDF reports, per-AC execution history, live preview endpoint, and missing audit/execution events. |
| **ISS-028** | **Zero Automated Tests for Operations, Locations, Manager API & `unifiedHeartbeat`** | `tests/Feature/*`, `tests/Unit/` | Implement prioritized test suites (see `TESTING_AUDIT_AND_GAPS.md`). |
| **ISS-029** | **No DB-Level 1:1 Active `device_assignments` Uniqueness & `ac_units.space_id` RESTRICT Conflict** | `2026_11_07_000300:66`, `2026_11_07_000400:35-48` | Add generated unique key for active assignments; document/guard cascade order on location/org deletes. |

### Low Issues

| ID | Title | Evidence | Recommended Fix |
|---|---|---|---|
| **ISS-030** | **Unresolved Git Merge Conflict in `README.md` & Compiled Views Committed** | `README.md:1,68-70`, commit `c064338` (`storage/framework/views/*.php`) | Clean up `README.md`; add `/storage/framework/views/*.php` to `.gitignore` and untrack compiled views. |
| **ISS-031** | **Frontend Polish & Accessibility Gaps** | `results.blade.php:10-13,30,120,223,270`, `settings.blade.php:228`, modals | Fix stale double-count, dial vs desired ring, `data-sending` CSS, double `init()`, modal ARIA/Escape, `24px` touch targets, `Storage::fake()` in `ReportsTest`. |
| **ISS-032** | **Documentation Drift (`DEVICE_API_DOCUMENTATION.md`) & Dead Code** | `docs/DEVICE_API_DOCUMENTATION.md`, unused `page-header.blade.php`, `confirmAction`, `axios`, `SitePolicy`/`SpacePolicy` | Document `POST /api/v1/heartbeat` and polling-based offline thresholds; clean up unused code in future refactor. |

### Post-Operations Independent Re-Audit Findings (2026-12-08)

| ID | Title | Severity | Category | Evidence / Affected Files | Impact | Recommended Fix |
|---|---|---|---|---|---|---|
| **ISS-033** | **Missing UI Controls for `updateStep` & `archived` Status** | Medium | Operations UI | `workflows/show.blade.php:54-111`, `actions/index.blade.php:72-97` | Backend routes `workflows.steps.update` and `status=archived` exist, but UI has no Edit Step modal/form and no Archive buttons on Actions/Workflows. | Add Edit Step modal & Archive buttons matching `groups/show.blade.php`. |
| **ISS-034** | **Schedule `run_type` Switch Fails to Trigger Live Preview** | Low | Operations UI | `schedules/_form.blade.php:42`, `resources/js/app.js:615-618` | Switching an existing workflow schedule to `action` leaves preview at `0 AC(s)` until another input changes. | Add `@change="schedulePreview(0)"` on `run_type` select. |
| **ISS-035** | **Run Details Title Uses Live Relation & Shows Retry on `Cancelled` Runs** | Medium | Operations UI | `runs/show.blade.php:3, 19-25, 129` | Deleted action/workflow loses title; Retry button displays on `Cancelled` runs; 10s reload collapses open `<details>` attempt history. | Read title from `config_snapshot`; hide Retry when `$run->status === Cancelled`. |
| **ISS-036** | **`isObsoleteForAc()` Same-Second Timestamp Blind Spot** | High | Operations Correctness | `app/Services/ExecutionService.php:828-862` | `where('issued_at', '>', $since)` misses a conflicting command issued in the same second (MySQL 1s resolution). | Compare `issued_at >= $since` excluding `$item->ac_command_id` (or check latest command ID). |
| **ISS-037** | **`retryItem()` Resurrects `Cancelled` Runs & Skips `finalizeIfResolved()`** | High | Operations Correctness | `app/Services/ExecutionService.php:1288-1332` | Retrying a failed item on a `Cancelled` run flips the run back to `Running`; immediate validation failure during retry leaves run stuck in `Running` until next tick. | Reject retries when `$run->status === Cancelled`; call `finalizeIfResolved($run)` after `refreshCounters($run)`. |
| **ISS-038** | **`reconcileFromUnifiedHeartbeat()` Mutates `Cancelled` Runs & Lacks Run Lock** | High | Operations Reliability | `app/Services/ExecutionService.php:287-413` | Late heartbeats confirm items on `Cancelled` runs then skip `refreshCounters()`, causing permanent counter drift; no `Cache::lock` against `advance()`. | Exclude `Cancelled` runs in item query and wrap counter/finalize updates in per-run `Cache::lock`. |
| **ISS-039** | **Non-Unified Command Path Permanent `AwaitingConfirmation` Stall** | Medium | Operations / IoT | `ExecutionService.php:542-586`, `AcCommandService.php:173-184` | Legacy `CommandStatus::Completed` with persistent opposite state never expires because `expireStaleCommands()` ignores `Completed` commands. | Add confirmation timeout window check in `reconcileItem()` for `AwaitingConfirmation` items. |
| **ISS-040** | **24-Hour Scheduler Lockout Trap (`withoutOverlapping()`)** | High | Shared Hosting Ops | `routes/console.php:86-88, 146-148` | Default `withoutOverlapping()` lock expires after 24 hours if shared hosting kills a PHP cron process mid-run. | Pass explicit short lock expiry `->withoutOverlapping(5)` on all 6 scheduled tasks. |
| **ISS-041** | **`hvac:rebuild-usage` Unbounded `stateHistory` OOM / Timeout Risk** | Critical | Shared Hosting Perf | `UsageAggregationService.php:25`, `OnDurationCalculator.php:38-43` | Eager-loads all historical `ac_state_history` rows ever recorded for 100 ACs, then runs a second unbounded query per AC per day. | Remove unused eager-load and bound `OnDurationCalculator` query to the day window + single prior transition. |
| **ISS-042** | **Shared Hosting Production Config & Runbook Gaps** | High | Deployment / Ops | `.env.example`, `public/.htaccess`, `ReportService.php:47`, `HANDOVER.md` | Missing `LOG_STACK=daily`, `SESSION_SECURE_COOKIE=true`, forced HTTPS in `.htaccess`, expired report file pruning job, and concrete Namecheap Stellar cPanel/cron/rollback runbook. | Add report pruning command, prod `.env`/`.htaccess` hardening, and concrete cPanel deployment/rollback runbook. |

---

## 2. Git & Development History Audit

- **Branch:** `main` tracking `origin/main`, working tree clean prior to creating `docs/reporting/`.
- **Key Milestones (22 commits):**
  - `f7a2145` / `7e22820` — Initial v1 Laravel 12 portal scaffold & 10 screens.
  - `35facc1` — Login page & serial-only device authentication.
  - `8ad6058` / `e1d6e2b` / `e170262` / `c41d96c` — Unified `POST /api/v1/heartbeat` & desired-state refactor.
  - `c67e6d2` / `4850a12` — `GlobalPollingSetting` and polling interval fixes.
  - `8e1173b` / `9799683` — Power button issue fixes & Vite asset builds.
  - `c064338` (HEAD, 2026-12-08) — `Bulk actions feature added` (+17,146 lines across 173 files, including accidentally committed `storage/framework/views/*.php` and 0 test files).
