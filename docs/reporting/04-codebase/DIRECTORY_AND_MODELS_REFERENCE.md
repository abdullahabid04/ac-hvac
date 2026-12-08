# Directory Structure, Models & Enums Reference

**Last Verified:** 2026-12-08 (`main` @ `c064338`)

---

## 1. Repository Directory Overview

```text
d:\PROJECTS\WebApps\ac-hvac\
├── app/
│   ├── Enums/                  16 string-backed enums
│   ├── Http/
│   │   ├── Controllers/        19 web controllers + 4 Api/* controllers
│   │   ├── Middleware/         3 custom middleware (AssignRequestId, AuthenticateDevice, EnsureOrganizationMembership)
│   │   └── Requests/           12 FormRequest classes
│   ├── Jobs/                   2 jobs (PublishAcCommand, SimulateCommandLifecycle)
│   ├── Models/                 37 Eloquent models + Concerns/BelongsToOrganization.php
│   ├── Policies/               8 policies (AcUnit, Site, Space, AcGroup, ActionDefinition, ExecutionRun, Schedule, Workflow)
│   ├── Providers/              AppServiceProvider
│   ├── Services/               25 domain services + Contracts/DeviceMessagePublisher.php
│   └── Support/                Format.php
├── bootstrap/                  app.php (fluent routing, middleware, api/* exception handler), providers.php
├── config/                     Laravel configs + hvac.php
├── database/
│   ├── factories/              20+ model factories
│   ├── migrations/             18 migrations (41 tables)
│   └── seeders/                DatabaseSeeder, GiftUniversityDemoSeeder
├── docs/
│   ├── DEVICE_API_DOCUMENTATION.md, Gree_AIRWISE_PRO_004.ino
│   ├── implementation/         DISCOVERY_REPORT.md, IMPLEMENTATION_PLAN.md, HANDOVER.md
│   └── reporting/              <-- THIS KNOWLEDGE BASE (created 2026-12-08)
├── project-reference/          Original v2.0 documentation pack, Variant-7 UI design pack, MASTER_IMPLEMENTATION_PROMPT.md
├── resources/
│   ├── css/app.css             Tailwind CSS v4 @theme tokens & component styles
│   ├── js/                     app.js (Alpine.js + Chart.js), bootstrap.js
│   └── views/                  layouts/app.blade.php, 6 components, 10 v1 screens, 12 operations/* views, auth/login, dev/simulator
├── routes/                     web.php, api.php, console.php (100 HTTP routes + 5 prod & 6 local console commands)
├── tests/
│   ├── Feature/                8 feature test files (34 tests, 81 assertions)
│   └── Unit/                   (Empty — 0 unit tests)
└── Root handoffs/configs:      FINAL_REPORT.md, prompt.md, README.md (merge conflict), phpunit.xml, composer.json, package.json, vite.config.js
```

---

## 2. Trait / Concern: `BelongsToOrganization`

- **Path:** `app/Models/Concerns/BelongsToOrganization.php`
- **Behavior:** Defines `organization(): BelongsTo` and a **local** scope `scopeForOrganization(Builder $query, Organization|int $organization)`.
- **Important:** Does **NOT** register a global Eloquent scope. Every tenant query must explicitly apply `->forOrganization($org)` or `->where('organization_id', ...)`.

---

## 3. Complete Model Inventory (37 Models)

All models use explicit `$fillable` arrays (none use `$guarded`).

### Core, Auth & Location Models
| Model | Table | Key Relationships | Notable Methods / Defects |
|---|---|---|---|
| `User` | `users` | `organizations()` (M:N pivot `role`, `is_active`), `commands()`, `notificationPreferences()`, `notifications()` | `currentOrganization()`, `belongsToOrganization()`. **Quirk:** `notifications()` overrides Laravel's `Notifiable::notifications()`. |
| `Organization` | `organizations` | `users`, `sites`, `buildings`, `floors`, `spaces`, `acUnits`, `devices`, `commands`, `deviceEvents`, `remotePolicies`, `activityLogs`, `notifications`, `reports`, `dailyUsage` | `setting($key, $default)`. Unused `BelongsToOrganization` import (`L5`). Missing relations for `acGroups`, `actionDefinitions`, `workflows`, `schedules`, `executionRuns`, `auditLogs`. |
| `Site` | `sites` | `buildings()`, **`floors()` (BROKEN)**, **`spaces()` (BROKEN)** | **BUG (`Site.php:22-30,39-47`):** `floors()`/`spaces()` use `hasMany` but neither table has `site_id`. `acUnits()` returns `Builder`, not `Relation`. |
| `Building` | `buildings` | `site()`, `floors()`, **`spaces()` (BROKEN)** | **BUG (`Building.php:27-30`):** `spaces()` uses `hasMany` but `spaces` has no `building_id`. |
| `Floor` | `floors` | `building()`, `spaces()`, `topLevelSpaces()` | Uses `BelongsToOrganization`. |
| `Space` | `spaces` | `floor()`, `parent()`, `children()`, `acUnits()`, `descendants()`, `childrenRecursive()` | `breadcrumb()` (`L75-95`) & `allSpaceIds()` (`L102-110`) have unguarded recursion/while-loop with N+1 queries and no cycle detection. |

### AC Catalogue, Assets, Devices & Telemetry Models
| Model | Table | Key Relationships | Notable Methods / Defects |
|---|---|---|---|
| `AcModel` | `ac_models` | `profiles()`, `acUnits()` | Global (non-tenant). `displayName()`. |
| `IrProfile` | `ir_profiles` | `acModel()`, `versions()`, `validatedVersions()` | Global (non-tenant). |
| `IrProfileVersion` | `ir_profile_versions` | `profile()`, `payloads()` | `isValidated()`, `supports()`, `supportsTemperature()`. |
| `IrProfilePayload` | `ir_profile_payloads` | `version()` | Casts `payload`, `repeat_metadata` to arrays. |
| `AcUnit` | `ac_units` | `space()`, `acModel()`, `irProfileVersion()`, `currentAssignment()`, `assignments()`, `stateSnapshot()`, `stateHistory()`, `commands()`, `deviceEvents()`, `dailyUsage()`, `activityLogs()`, `notifications()` | `desiredPowerState/Bool()`, `desiredTemperatureSetpointC()`, `supportsProfileControl()`. **BUG (`AcUnit.php:194-213`):** `hasPendingDesiredStateChange()` compares `'on'/'off'` against `PowerState` enum values `'known_on'/'known_off'` — always returns `true` when `desired_power_state` is set. |
| `Device` | `devices` | `assignments()`, `currentAssignment()`, `commands()`, `events()` | `$hidden=['api_token_hash']`. **PERF BUG (`Device.php:86`):** `connectivity()` calls uncached `GlobalPollingSetting::getInterval()` causing N+1 queries on listings. |
| `DeviceAssignment` | `device_assignments` | `device()`, `acUnit()`, `assignedBy()` | Tracks `is_current`, `assigned_at`, `unassigned_at`. |
| `RemotePolicy` | `remote_policies` | `updatedBy()` | Casts `scope_type:PolicyScope`, `policy_value:PolicyValue`. Polymorphic target resolved in `RemotePolicyResolver`. |
| `AcCommand` | `ac_commands` | `acUnit()`, `device()`, `requestedBy()`, `irProfileVersion()`, `events()`, `stateHistory()` | `HasUuids`, casts `status:CommandStatus`, `isExpired()`. |
| `DeviceEvent` | `device_events` | `device()`, `acUnit()`, `command()` | `HasUuids`, `isSimulated()`. `source` not cast to `EventSource`. |
| `AcStateSnapshot` | `ac_state_snapshots` | `acUnit()` | Casts `power_state:PowerState`, `quality:StateQuality`. `isStale()` fallback is 120m vs `config/hvac.php` 5m. |
| `AcStateHistory` | `ac_state_history` | `acUnit()`, `deviceEvent()`, `command()` | Append-only state transition facts. |
| `ActivityLog` | `activity_logs` | `acUnit()`, `user()`, `device()`, `command()` | Casts `source:EventSource`, `metadata:array`. |
| `AuditLog` | `audit_logs` | `actorUser()` | Missing `actorDevice()` relation. |
| `Notification` | `notifications` | `acUnit()`, `device()` | Casts `severity:NotificationSeverity`. `isRead()`. |
| `NotificationPreference` | `notification_preferences` | `user()` | Normalized preferences (duplicates `users.notification_preferences` JSON). |
| `AcDailyUsage` | `ac_daily_usage` | `acUnit()` | `on_seconds`, `unknown_seconds`, `incomplete`. |
| `GeneratedReport` | `generated_reports` | `requestedBy()` | `HasUuids`, `filters:array`, `expires_at`. |
| `GlobalPollingSetting` | `global_polling_settings` | None | `getInterval()` (uncached DB query, clamps 30–600s, default 30s), `setInterval()`. |

### Bulk Operations, Workflows, Schedules & Execution Models (12 Models)
| Model | Table | Key Relationships | Notable Methods / Defects |
|---|---|---|---|
| `AcGroup` | `ac_groups` | `members()`, `acUnits()`, `events()`, `creator()`, `updater()` | `SoftDeletes`, `scopeActive()`. `acUnits()` pivot omits `organization_id` even though NOT NULL. |
| `AcGroupMember` | `ac_group_members` | `group()`, `acUnit()`, `addedBy()` | Tenant-scoped join table. |
| `AcGroupEvent` | `ac_group_events` | `group()`, `actor()`, `acUnit()` | `label()` formats 7 event types. |
| `ActionDefinition` | `action_definitions` | `creator()`, `updater()`, `schedules()` | `SoftDeletes`, `type(): ActionType`, `desiredState()`. |
| `Workflow` | `workflows` | `steps()` (ordered by `position`), `schedules()`, `creator()`, `updater()` | `SoftDeletes`, `failurePolicy()`, `stepCompletion()`, `retryPolicy()`. |
| `WorkflowStep` | `workflow_steps` | `workflow()`, `actionDefinition()` | `isDelay()`, `target()`, `actionParameters()`, `humanDelay()`. |
| `Schedule` | `schedules` | `actionDefinition()`, `workflow()`, `occurrences()`, `runs()`, `creator()`, `updater()` | `SoftDeletes`, `recurrence()`, `misfirePolicy()`, `localTime()`. |
| `ScheduleOccurrence` | `schedule_occurrences` | `schedule()`, `run()` | Tracks `occurrence_key`, `scheduled_for`, `status`. |
| `ExecutionRun` | `execution_runs` | `items()`, `events()`, `actionDefinition()`, `workflow()`, `schedule()`, `creator()` | `booted()` auto-generates UUID `run_uid`. `progressPercent()`, `isFullyResolved()` (DB query), `outcomeLabel()`. |
| `ExecutionItem` | `execution_items` | `run()`, `acUnit()`, `device()`, `command()`, `attempts()` | `isTerminal()`, `requestedState()`, `requestLabel()`. |
| `ExecutionAttempt` | `execution_attempts` | `item()`, `actor()` | Tracks `attempt_no`, `trigger`, `status`, `ac_command_id`. |
| `ExecutionEvent` | `execution_events` | `run()`, `item()`, `actor()` | Timeline events for runs and items. |

---

## 4. Complete Enum Inventory (`app/Enums/` — 16 String-Backed Enums)

| Enum | Values | Helper Methods |
|---|---|---|
| `ActionType` | `turn_on`, `turn_off`, `set_temperature` | `label()`, `options()`, `requiresSetpoint()`, `desiredState()` |
| `CommandStatus` | `created`, `published`, `received`, `transmission_attempted`, `completed`, `failed`, `expired` | `label()`, `isTerminal()`, `isPending()` |
| `ConnectivityStatus` | `online`, `checking`, `offline`, `unknown` | `label()` |
| `EventSource` | `portal`, `physical_remote`, `device`, `system` | `label()` |
| `ExecutionItemStatus` | `pending`, `queued`, `awaiting_delivery`, `delivered`, `awaiting_confirmation`, `confirmed`, `failed`, `expired`, `skipped`, `cancelled` | `label()`, `isTerminal()`, `isResolved()`, `isDispatched()`, `isDelivered()`, `badgeClass()`, `options()` |
| `ExecutionRunStatus` | `pending`, `running`, `completed`, `partially_completed`, `failed`, `cancelled` | `label()`, `isTerminal()`, `badgeClass()`, `options()` |
| `FailurePolicy` | `continue`, `stop_on_failure`, `continue_and_report` | `label()`, `description()`, `stopsWorkflow()`, `options()` |
| `MisfirePolicy` | `run_once`, `skip`, `within_window` | `label()`, `description()`, `options()` |
| `NotificationSeverity` | `alert`, `warning`, `info` | `label()` |
| `PolicyScope` | `organization`, `site`, `building`, `floor`, `space`, `ac` | `label()` |
| `PolicyValue` | `inherit`, `enabled`, `disabled` | `label()` |
| `PowerState` | `known_on`, `known_off`, `unknown`, `stale` | `label()`, `shortLabel()`, `isOn()` |
| `ScheduleRecurrence` | `once`, `daily`, `weekly`, `monthly` | `label()`, `needsDayOfWeek()`, `needsDayOfMonth()`, `options()` |
| `StateQuality` | `reported`, `inferred`, `unknown`, `stale` | `label()` |
| `StepCompletion` | `dispatched`, `delivered`, `confirmed` | `label()`, `description()`, `options()` |
| `TargetType` | `group`, `filter`, `manual` | `label()`, `isDynamic()`, `options()` |
