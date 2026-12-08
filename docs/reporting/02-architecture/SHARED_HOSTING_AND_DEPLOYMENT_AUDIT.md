# Shared Hosting, Operational Reliability & Deployment Readiness Audit

**Audit Date:** 2026-12-08  
**Target Hosting Environment:** Namecheap Stellar Shared Hosting (cPanel + SSH, PHP 8.2, MySQL/MariaDB, no Node.js/NPM on production, no persistent queue worker/Redis/Supervisor/Horizon, restricted cron window)  
**Production Domain:** `hvac.cosmosalgos.com`  
**Production Directory:** `/home/cosmftwk/apps/hvac-platform/ac-hvac`

---

## 1. Platform Compatibility Matrix

| Layer | Repository Configuration & Evidence | Shared-Hosting Fit | Confirmed Risks / Gaps |
|---|---|---|---|
| **PHP & Composer** | `php: ^8.2` (`composer.json:9`); only 3 prod packages (`laravel/framework`, `barryvdh/laravel-dompdf`, `laravel/tinker`); `optimize-autoloader: true`. | **Good** | DomPDF requires `dom`, `mbstring`, `gd` extensions + writable font/temp dir (undocumented). |
| **Database** | `mysql` & `mariadb` configured (`config/database.php:45-83`); 18 migrations (`18/18` applied on local `ac_hvac`). | **Good** | `.env.example:23` and `config/database.php:19` default to `sqlite`; production `.env` must explicitly set `DB_CONNECTION=mysql`. |
| **Vite / Frontend Assets** | Vite 6 + Tailwind v4 + self-hosted Inter `.woff2` (`public/build/manifest.json` + `public/build/assets/`). `public/build/` is tracked in Git. | **Good** | Must build locally (`npm run build`) and upload `public/build/`; ensure `public/hot` is never uploaded. |
| **Apache `.htaccess`** | `public/.htaccess:1-25` passes `Authorization` & `X-XSRF-Token` headers and routes to `index.php`. | **Partial** | Missing forced HTTPS redirect (`RewriteCond %{HTTPS} off`) and cPanel `public_html` docroot mapping instructions. |
| **Queue** | `QUEUE_CONNECTION=database` (`config/queue.php:16`); `hvac.operations.sync_publish = true` (`config/hvac.php:48`); `queue:work --stop-when-empty --tries=3 --max-time=45` scheduled (`routes/console.php:148`). | **Good** | No persistent daemon required. `sync_publish=true` ensures commands publish immediately. |
| **Cache & Locks** | `CACHE_STORE=database` (`cache` & `cache_locks` tables). Used by `ExecutionService::advance()` (`Cache::lock(..., 60)`) and scheduler `withoutOverlapping()`. | **Partial** | **HIGH RISK:** All 6 scheduled commands use `->withoutOverlapping()` with **no TTL argument** (defaults to **24-hour lock** if shared hosting kills a PHP process mid-run!). |
| **Sessions** | `SESSION_DRIVER=database`, `http_only=true`, `same_site=lax`, `secure=env('SESSION_SECURE_COOKIE')`. | **Partial** | `SESSION_SECURE_COOKIE=true` is missing from `.env.example` and deployment docs. |
| **Logging** | `.env.example:18-21` defaults to `LOG_STACK=single` and `LOG_LEVEL=debug`. | **Risk** | Single unbounded `laravel.log` at `debug` level can exhaust shared-hosting disk quota. Prod must set `LOG_STACK=daily` and `LOG_LEVEL=warning`. |
| **Filesystem & Reports** | `FILESYSTEM_DISK=local` → `storage/app/private/reports/`. No `public/storage` symlink required. | **Partial** | Reports set `expires_at = +30 days`, but **no scheduled pruning command exists** to delete expired PDF/CSV files from disk. |
| **Env Variables** | 11 `HVAC_*` variables in `config/hvac.php:12-65`. | **Partial** | None of the 11 `HVAC_*` variables are documented in `.env.example`. |

---

## 2. Scheduler, Cron Cadence & Execution-Limit Risks (`routes/console.php`)

Six commands are scheduled (`php artisan schedule:list` verified):
1. `* * * * *` — `hvac:expire-commands`
2. `* * * * *` — `hvac:detect-offline`
3. `*/10 * * * *` — `hvac:rebuild-usage --days=2`
4. `* * * * *` — `hvac:run-schedules` (`--limit=100`)
5. `* * * * *` — `hvac:process-executions` (`--limit=25`)
6. `* * * * *` — `queue:work --stop-when-empty --tries=3 --max-time=45`

### Shared-Hosting Operational Risks
1. **5-Minute Cron Cap on Namecheap Stellar:** Stellar plans often restrict cron to `*/5 * * * *`. Under 5-minute cadence, scheduled runs, batch advances, command expiry, and offline detection incur up to 5 minutes of latency (acceptable for `misfire_grace_minutes=60`, but must be documented).
2. **Serial Execution in One PHP Process:** None of the 6 tasks use `->runInBackground()`. Every 10th minute, all 6 run serially in one `schedule:run` invocation; `queue:work --max-time=45` alone can consume 45s.
3. **24-Hour Lockout Trap:** Calling `->withoutOverlapping()` without an integer minute expiry means a single LVE/OOM/timeout kill locks that task for **24 hours** until manual `php artisan cache:clear`.
4. **CRITICAL — `hvac:rebuild-usage --days=2` OOM / Timeout Risk:** `UsageAggregationService::rebuildDay()` (`:25`) eager-loads **all historical `ac_state_history` rows ever recorded** for chunks of 100 ACs, and `OnDurationCalculator::calculate()` (`:38-43`) then runs a **second unbounded query** per AC per day with no lower bound on `observed_at`. On multi-month datasets this will exceed shared-hosting memory and `max_execution_time`.
5. **HIGH — Top-of-Hour Schedule Fan-Out (`ScheduleService::runDue`):** Up to 100 due schedules synchronously call `ExecutionService::advance($run)` (`ScheduleService.php:200-202`) with `batch_size=25` and `sync_publish=true` (up to 2,500 synchronous command creations in one cron tick).

---

## 3. Operations Execution, Workflow, Scheduling & Retry Lifecycle Diagrams

### Bulk & Unified-Heartbeat Execution Lifecycle (Implemented)

```mermaid
stateDiagram-v2
    [*] --> Pending: startBulkRun() / startWorkflowRun()
    Pending --> Queued: dispatchItem() [device online]
    Pending --> AwaitingDelivery: dispatchItem() [device offline]
    Pending --> Skipped: AC missing / inactive / obsolete retry
    Pending --> Failed: ValidationException (profile/range)
    Queued --> Delivered: POST /api/v1/heartbeat or /device/commands/ack
    AwaitingDelivery --> Delivered: Device reconnects & heartbeats
    Delivered --> AwaitingConfirmation: Reported state != desired (opposite report)
    AwaitingConfirmation --> AwaitingConfirmation: Subsequent opposite report (stays pending)
    Delivered --> Confirmed: Matching reported state (observed_at >= issued_at)
    AwaitingConfirmation --> Confirmed: Matching reported state
    Queued --> Pending: Command Expired/Failed & attempts < max_attempts (Auto-Retry)
    AwaitingDelivery --> Pending: Command Expired & attempts < max_attempts (Auto-Retry)
    Queued --> Expired: Max attempts exhausted
    AwaitingDelivery --> Expired: Max attempts exhausted
    Failed --> Pending: Operator Manual Retry (not obsolete, not Confirmed/Skipped/Cancelled)
    Expired --> Pending: Operator Manual Retry
    Pending --> Cancelled: ExecutionRun cancelled
    Queued --> Cancelled: ExecutionRun cancelled
    AwaitingDelivery --> Cancelled: ExecutionRun cancelled
```

### Scheduling & Misfire Evaluation Flow (Implemented)

```mermaid
flowchart TD
    A["Cron: php artisan hvac:run-schedules"] --> B["Query active schedules where next_run_at <= now()"]
    B --> C["Transaction + Schedule::lockForUpdate()"]
    C --> D{"Duplicate occurrence_key?"}
    D -->|"Yes"| E["Skip & advance next_run_at"]
    D -->|"No"| F{"Misfire Check (lateMinutes >= 1)"}
    F -->|"Policy = skip"| G["Record missed occurrence + Audit + Advance from max(scheduledFor, now())"]
    F -->|"Policy = within_window & late > grace"| H["Record missed occurrence + Audit + Advance from max(scheduledFor, now())"]
    F -->|"On time OR Policy = run_once OR within grace"| I{"overlap_policy = skip & active run exists?"}
    I -->|"Yes"| J["Record skipped_overlap + Audit + Advance"]
    I -->|"No"| K["Resolve dynamic Group / Filter targets at execution time"]
    K --> L["Create ExecutionRun with immutable config_snapshot & target_snapshot"]
    L --> M["Advance next_run_at from max(scheduledFor, now()) + 1s (no catch-up burst)"]
```

---

## 4. Separate Readiness Verdicts

| Readiness Dimension | Verdict | Rationale & Blocking Evidence |
|---|---|---|
| **Local Development Readiness** | **READY** | Laravel 12 + PHP 8.2 + MySQL 8 + Vite 6 working cleanly; 18/18 migrations applied on `ac_hvac`; 54/54 PHPUnit tests passing on `ac_hvac_test`. |
| **Feature Verification Readiness (Staging / QA)** | **READY (with minor Operations UI gaps)** | Core Operations engine, heartbeat reconciliation, retries, scheduling, target preview, and reports work in automated tests; manual browser QA still required and 3 minor UI wiring gaps exist (Step Edit UI, Archive buttons, `run_type` preview trigger). |
| **Hardware Testing Readiness (Real ESP32 + IR)** | **NOT READY / BLOCKED** | `docs/Gree_AIRWISE_PRO_004.ino` does not compile (duplicate functions), targets ESP8266 instead of ESP32, does not call `POST /api/v1/heartbeat`, and disables TLS verification (`setInsecure()`). No physical IR/hardware verification has been performed. |
| **Production Deployment Readiness (Namecheap Stellar)** | **NOT READY** | Blocked by: (1) `hvac:rebuild-usage` OOM/timeout bug; (2) 24h `withoutOverlapping()` lock trap; (3) missing concrete cPanel deployment/cron/backup/rollback runbook & `.env`/`.htaccess` HTTPS hardening; (4) deferred security items (device auth, `DeviceController` IDOR, `GlobalPollingSetting` tenant isolation, login demo credential pre-fill). |
