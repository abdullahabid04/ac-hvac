# Architecture Overview & System Diagrams

**Last Verified:** 2026-12-08 (`main` @ `c064338`)

---

## 1. Actual Architectural Pattern

The application is a **Laravel 12 modular monolith** (configured via fluent `bootstrap/app.php`) implementing a **hybrid MVC + Service Layer + Policy + FormRequest + Backed Enum + Queued Job + Server-Rendered Blade / Alpine.js** architecture:

- **Not pure MVC:** Complex domain operations (command creation/validation, state projection, device event ingestion, remote policy resolution, usage aggregation, report generation, bulk execution, scheduling) live in **25 typed domain services** under `app/Services/`.
- **Not MVVM / SPA:** The frontend is server-rendered Blade (`resources/views/`) enhanced with targeted Alpine.js 3 components (`acControl`, `acFilters`, `flashToast`, inline `x-data`) and Chart.js 4 (`canvas[data-chart]`). There is no SPA router, no repository pattern, and no domain-module directory split.
- **No silent global tenant scopes:** `App\Models\Concerns\BelongsToOrganization` provides an **opt-in** local scope `scopeForOrganization()`. Tenant isolation relies on explicit controller/service scoping plus Laravel Policies (`app/Policies/`).
- **View Composer Shell Injection:** `App\Providers\AppServiceProvider::boot()` (`app/Providers/AppServiceProvider.php:18-38`) binds a `View::composer('layouts.app', ...)` that injects `shellUser`, `shellOrganization`, `shellUnreadCount`, and `shellSites` on every authenticated page render.
- **Transport Abstraction:** `AppServiceProvider::register()` (`:13-16`) binds `App\Services\Contracts\DeviceMessagePublisher` → `App\Services\QueueDeviceMessagePublisher` (currently marks commands `Published` in DB for HTTP polling; intended as a seam for future MQTT).

### Architectural Inconsistencies Observed in Code

| Module | Deviation from Service-Layer Pattern | Evidence |
|---|---|---|
| AC Inventory & CRUD | `AcController::index()`, `applyAcFilters()`, `store()`, `update()` perform complex SQL joins, filtering, sorting, and direct model mutations inline instead of using `AcFilterService` or an AC service. | `app/Http/Controllers/AcController.php:45-147, 294-393` |
| Locations Explorer | `LocationsController` contains all Site/Building/Floor/Space CRUD, recursive tree building/filtering, and delete guards directly in the controller; `SitePolicy` and `SpacePolicy` are defined but never called. | `app/Http/Controllers/LocationsController.php:30-343` |
| Overview Dashboard | `DashboardController::index()` loads all org ACs and devices into memory for collection filtering and runs raw `DB::table('ac_daily_usage')` queries. | `app/Http/Controllers/DashboardController.php:19-143` |
| Polling Settings | `PollingSettingsController::update()` bypasses `GlobalPollingSetting::setInterval()` and calls `updateOrCreate()` directly, skipping audit/activity logs. | `app/Http/Controllers/PollingSettingsController.php:16-36` |
| Manager API vs Web | `Api\ManagerController::command()` calls `AcCommandService::create()` without calling `recordDesiredState()` (unlike `AcController::command()`), breaking parity with `POST /api/v1/heartbeat`. | `app/Http/Controllers/Api/ManagerController.php:217` vs `AcController.php:267` |
| Service Locator | `RemotePolicyResolver::setPolicy()` resolves `AuditService` and `ActivityService` via `app(...)` instead of constructor injection. | `app/Services/RemotePolicyResolver.php:200, 210` |

---

## 2. Request Lifecycle Diagram

```mermaid
flowchart TD
    A["HTTP Request (Browser / Manager API / ESP32)"] --> B["AssignRequestId Middleware (X-Request-Id)"]
    B --> C{"Route Group"}
    C -->|"Web UI (/overview, /air-conditioners, /operations)"| D["web middleware (Session + CSRF)"]
    C -->|"Manager JSON API (/api/v1/*)"| E["web middleware (Session + CSRF) + throttle"]
    C -->|"IoT Device API (/api/v1/heartbeat, /api/v1/device/*)"| F["device.auth (AuthenticateDevice) + throttle:120,1"]

    D --> G["auth + organization (EnsureOrganizationMembership)"]
    E --> G
    G --> H["Controller + Policy + FormRequest Validation"]
    H --> I["Domain Services (AcCommandService, ExecutionService, etc.)"]
    I --> J["Eloquent Models + MySQL 8"]
    I -->|"Async Job"| K["PublishAcCommand (database queue)"]
    H -->|"Web Response"| L["Blade View + layouts.app View Composer"]
    H -->|"JSON Response"| M["JSON Envelope {data, meta.request_id}"]

    F --> N["Api\\DeviceController"]
    N --> O["DeviceHealthService / AcStateProjectionService / DeviceEventIngestionService"]
    O --> J
    N --> M

    B -.->|"Unhandled api/* Exception"| P["bootstrap/app.php JSON Error Envelope {error: {code, message, details, request_id}}"]
```

---

## 3. Backend Component Interaction Diagram

```mermaid
graph LR
    subgraph Web_and_API_Controllers["Controllers"]
        AcCtrl["AcController"]
        MgrApi["Api\\ManagerController"]
        DevApi["Api\\DeviceController"]
        OpsCtrl["Operations / Bulk / Workflow / Schedule / Run Controllers"]
        AnlCtrl["AnalyticsController / ReportController"]
    end

    subgraph Domain_Services["Service Layer (app/Services)"]
        CmdSvc["AcCommandService"]
        CapVal["AcCapabilityValidator"]
        ProjSvc["AcStateProjectionService"]
        IngestSvc["DeviceEventIngestionService"]
        HealthSvc["DeviceHealthService"]
        PolicySvc["RemotePolicyResolver"]
        UsageSvc["UsageAggregationService + OnDurationCalculator"]
        ExecSvc["ExecutionService"]
        SchedSvc["ScheduleService + SchedulePlanner"]
        TargetSvc["TargetResolver + AcFilterService"]
        LogSvc["ActivityService + AuditService + NotificationService"]
    end

    subgraph Persistence["MySQL 8 (41 Tables)"]
        DB[("ac_units, devices, ac_commands,\nac_state_snapshots, ac_state_history,\nexecution_runs, execution_items,\nschedules, ac_daily_usage, ...")]
    end

    AcCtrl --> CmdSvc
    MgrApi --> CmdSvc
    OpsCtrl --> ExecSvc
    OpsCtrl --> SchedSvc
    ExecSvc --> TargetSvc
    ExecSvc --> CmdSvc
    SchedSvc --> ExecSvc

    CmdSvc --> CapVal
    CmdSvc --> LogSvc
    CmdSvc --> DB

    DevApi --> HealthSvc
    DevApi --> ProjSvc
    DevApi --> IngestSvc
    IngestSvc --> ProjSvc
    IngestSvc --> HealthSvc
    ProjSvc --> UsageSvc
    AnlCtrl --> UsageSvc

    HealthSvc --> LogSvc
    PolicySvc --> LogSvc
    ProjSvc --> DB
    UsageSvc --> DB
    ExecSvc --> DB
```

---

## 4. Frontend Rendering & Interaction Diagram

```mermaid
flowchart LR
    subgraph Server["Laravel Blade (Server-Rendered)"]
        Layout["layouts/app.blade.php\n(Sidebar + Topbar + Toasts)"]
        View["Page View\n(e.g. acs/index.blade.php)"]
        Partial["AJAX Partial\n(acs/partials/results.blade.php)"]
    end

    subgraph Browser["Browser Runtime (Vite Bundle)"]
        AlpineFilters["Alpine: acFilters\n(Cascading filters, 300ms search,\n30s auto-refresh polling)"]
        AlpineControl["Alpine: acControl\n(Optimistic desiredPower /\ndesiredSetpoint + 1s ticker)"]
        ChartJS["Chart.js\nwindow.renderCharts()"]
        ToastStore["Alpine.store('toasts')"]
    end

    Layout --> View
    View -->|"window.__acsFilters"| AlpineFilters
    AlpineFilters -->|"GET /air-conditioners?partial=1"| Partial
    Partial -->|"innerHTML swap"| AlpineControl
    Partial -->|"window.renderCharts()"| ChartJS
    AlpineControl -->|"POST /air-conditioners/{ac}/commands"| Server
    Server -->|"201 JSON / 422 Error"| ToastStore
```

---

## 5. Scheduled Background Execution (Shared-Hosting Architecture)

`routes/console.php` registers 5 cron-driven tasks (verified via `php artisan schedule:list`):

| Cadence | Command | Service Method | Overlap Guard |
|---|---|---|---|
| `* * * * *` | `hvac:expire-commands` | `AcCommandService::expireStaleCommands()` | `withoutOverlapping()` |
| `* * * * *` | `hvac:detect-offline` | `DeviceHealthService::detectOfflineDevices()` | `withoutOverlapping()` |
| `*/10 * * * *` | `hvac:rebuild-usage --days=2` | `UsageAggregationService::rebuildRange()` | `withoutOverlapping()` |
| `* * * * *` | `hvac:run-schedules` | `ScheduleService::runDue()` | `withoutOverlapping()` |
| `* * * * *` | `hvac:process-executions` | `ExecutionService::advance()` | `withoutOverlapping()` |

> **Critical Shared-Hosting Gap:** `AcCommandService::create()` dispatches `PublishAcCommand` to `QUEUE_CONNECTION` (defaults to `database`), but `routes/console.php` does **not** schedule `queue:work --stop-when-empty`. Without a persistent worker or scheduled queue drain, newly created `AcCommand` records remain in `CommandStatus::Created` indefinitely.
