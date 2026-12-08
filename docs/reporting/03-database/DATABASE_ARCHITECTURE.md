# Database Architecture, Schema, Migrations & Quality Audit

**Last Verified:** 2026-12-08  
**Live Database Inspection Status:**
- **Migrations & Models:** 100% audited from all 18 migration files and 37 Eloquent models.
- **Live Dev DB (`ac_hvac`):** Inspected read-only via `php artisan migrate:status` — **13 of 18 migrations applied (`[1] Ran`); the 5 Bulk Operations migrations (`2026_12_08_000100`–`000500`) are `Pending` on `ac_hvac`.**
- **Isolated Test DB (`ac_hvac_test`):** All 18 migrations applied cleanly during PHPUnit `RefreshDatabase` execution (34/34 tests passed). Live column-level `INFORMATION_SCHEMA` comparison against production was not performed (production DB is out of scope).

---

## 1. Chronological Migration History (18 Files → 41 Tables)

| # | Migration File | Tables Created / Altered | Dev DB (`ac_hvac`) Status |
|---:|---|---|---|
| 1 | `0001_01_01_000000_create_users_table.php` | `users`, `password_reset_tokens`, `sessions` | Ran [1] |
| 2 | `0001_01_01_000001_create_cache_table.php` | `cache`, `cache_locks` | Ran [1] |
| 3 | `0001_01_01_000002_create_jobs_table.php` | `jobs`, `job_batches`, `failed_jobs` | Ran [1] |
| 4 | `2026_11_07_000100_create_organizations_table.php` | `organizations`, `organization_user` | Ran [1] |
| 5 | `2026_11_07_000200_create_location_hierarchy_tables.php` | `sites`, `buildings`, `floors`, `spaces` | Ran [1] |
| 6 | `2026_11_07_000300_create_ac_catalogue_tables.php` | `ac_models`, `ir_profiles`, `ir_profile_versions`, `ir_profile_payloads`, `ac_units` | Ran [1] |
| 7 | `2026_11_07_000400_create_devices_and_policies_tables.php` | `devices`, `device_assignments`, `remote_policies` | Ran [1] |
| 8 | `2026_11_07_000500_create_commands_events_state_tables.php` | `ac_commands` (UUID PK), `device_events` (UUID PK), `ac_state_snapshots`, `ac_state_history` | Ran [1] |
| 9 | `2026_11_07_000600_create_activity_notification_tables.php` | `activity_logs`, `audit_logs`, `notifications`, `notification_preferences` | Ran [1] |
| 10 | `2026_11_07_000700_create_usage_and_reports_tables.php` | `ac_daily_usage`, `generated_reports` (UUID PK) | Ran [1] |
| 11 | `2026_11_07_000800_add_serial_number_to_devices_table.php` | Alters `devices` (+`serial_number` UNIQUE + redundant INDEX, +`command_representation`) | Ran [1] |
| 12 | `2026_11_21_000900_add_desired_state_to_ac_units_table.php` | Alters `ac_units` (+`desired_power_state` INDEX, +`desired_temperature_setpoint_c`) | Ran [1] |
| 13 | `2026_11_30_000900_create_global_polling_settings_table.php` | `global_polling_settings` (global singleton) | Ran [1] |
| 14 | `2026_12_08_000100_create_ac_groups_tables.php` | `ac_groups` (SoftDeletes), `ac_group_members`, `ac_group_events` | **Pending** |
| 15 | `2026_12_08_000200_create_action_definitions_table.php` | `action_definitions` (SoftDeletes) | **Pending** |
| 16 | `2026_12_08_000300_create_workflow_tables.php` | `workflows` (SoftDeletes), `workflow_steps` | **Pending** |
| 17 | `2026_12_08_000400_create_schedule_tables.php` | `schedules` (SoftDeletes), `schedule_occurrences` | **Pending** |
| 18 | `2026_12_08_000500_create_execution_tables.php` | `execution_runs`, `execution_items`, `execution_attempts`, `execution_events`; adds FK on `schedule_occurrences.execution_run_id` | **Pending** |

---

## 2. Entity-Relationship Diagram

```mermaid
erDiagram
    organizations ||--o{ organization_user : has
    users ||--o{ organization_user : belongs
    users ||--o{ notification_preferences : configures

    organizations ||--o{ sites : owns
    sites ||--o{ buildings : contains
    buildings ||--o{ floors : contains
    floors ||--o{ spaces : contains
    spaces ||--o{ spaces : "parent_space_id"
    spaces ||--o{ ac_units : "houses (RESTRICT)"

    ac_models ||--o{ ir_profiles : defines
    ir_profiles ||--o{ ir_profile_versions : versions
    ir_profile_versions ||--o{ ir_profile_payloads : payloads
    ac_models ||--o{ ac_units : classifies
    ir_profile_versions ||--o{ ac_units : controls

    organizations ||--o{ devices : owns
    devices ||--o{ device_assignments : history
    ac_units ||--o{ device_assignments : "1:1 active (app-enforced)"

    ac_units ||--|| ac_state_snapshots : "current reported"
    ac_units ||--o{ ac_state_history : transitions
    ac_units ||--o{ ac_commands : receives
    devices ||--o{ ac_commands : executes
    devices ||--o{ device_events : emits
    ac_units ||--o{ ac_daily_usage : aggregates
    organizations ||--o{ remote_policies : "polymorphic scope"
    organizations ||--o{ activity_logs : logs
    organizations ||--o{ audit_logs : audits
    organizations ||--o{ notifications : notifies
    organizations ||--o{ generated_reports : exports

    organizations ||--o{ ac_groups : defines
    ac_groups ||--o{ ac_group_members : contains
    ac_units ||--o{ ac_group_members : member_of
    ac_groups ||--o{ ac_group_events : history

    organizations ||--o{ action_definitions : catalogues
    organizations ||--o{ workflows : defines
    workflows ||--o{ workflow_steps : steps
    action_definitions ||--o{ workflow_steps : referenced_by

    organizations ||--o{ schedules : defines
    action_definitions ||--o{ schedules : triggers
    workflows ||--o{ schedules : triggers
    schedules ||--o{ schedule_occurrences : occurrences

    schedules ||--o{ execution_runs : spawns
    schedule_occurrences ||--o| execution_runs : "1:1 link"
    workflows ||--o{ execution_runs : executes
    action_definitions ||--o{ execution_runs : executes
    execution_runs ||--o{ execution_items : targets
    ac_units ||--o{ execution_items : targeted
    ac_commands ||--o{ execution_items : dispatched_as
    execution_items ||--o{ execution_attempts : retries
    execution_runs ||--o{ execution_events : timeline
    execution_items ||--o{ execution_events : timeline
```

---

## 3. Core Domain Table Summary

| Domain | Tables | Key Constraints & Notes |
|---|---|---|
| **Auth & Tenants** | `users`, `organizations`, `organization_user`, `sessions`, `password_reset_tokens` | `UNIQUE(organization_id, user_id)` on `organization_user`; `organizations.timezone` defaults to `'UTC'`. |
| **Locations** | `sites`, `buildings`, `floors`, `spaces` | `spaces.parent_space_id` self-FK (`CASCADE`). `UNIQUE(organization_id, code)` on `sites`, `UNIQUE(site_id, code)` on `buildings`, `UNIQUE(floor_id, code)` on `spaces`. |
| **Global AC Catalogue** | `ac_models`, `ir_profiles`, `ir_profile_versions`, `ir_profile_payloads` | Non-tenant global reference data. `UNIQUE(manufacturer, model_name, remote_variant)` on `ac_models`; `UNIQUE(ir_profile_id, version_number)` on `ir_profile_versions`. |
| **Assets & Devices** | `ac_units`, `devices`, `device_assignments`, `remote_policies`, `global_polling_settings` | `ac_units`: `UNIQUE(organization_id, asset_code)`, `space_id` FK `RESTRICT`, `desired_power_state` + `desired_temperature_setpoint_c`. `devices`: `device_uid` UNIQUE, `serial_number` UNIQUE, `api_token_hash` UNIQUE (legacy). `remote_policies`: `UNIQUE(scope_type, scope_id)` (logical polymorphic, no DB FK). |
| **Commands & Telemetry** | `ac_commands` (UUID), `device_events` (UUID), `ac_state_snapshots`, `ac_state_history` | `ac_commands`: `UNIQUE(organization_id, idempotency_key)`. `device_events`: `UNIQUE(device_id, event_uid)`. `ac_state_snapshots`: `UNIQUE(ac_unit_id)`. |
| **Observability & Analytics** | `activity_logs`, `audit_logs`, `notifications`, `notification_preferences`, `ac_daily_usage`, `generated_reports` (UUID) | `ac_daily_usage`: `UNIQUE(ac_unit_id, usage_date)`. `notification_preferences`: `UNIQUE(user_id, key)`. |
| **Operations & Automation** | `ac_groups`, `ac_group_members`, `ac_group_events`, `action_definitions`, `workflows`, `workflow_steps`, `schedules`, `schedule_occurrences`, `execution_runs`, `execution_items`, `execution_attempts`, `execution_events` | SoftDeletes on `ac_groups`, `action_definitions`, `workflows`, `schedules`. `UNIQUE(ac_group_id, ac_unit_id)`, `UNIQUE(workflow_id, position)`, `UNIQUE(schedule_id, occurrence_key)`, `UNIQUE(execution_run_id, step_position, ac_unit_id)`, `UNIQUE(execution_item_id, attempt_no)`. |

---

## 4. Database Design Quality Audit

### High-Priority Issues
1. **Soft-Delete vs. Unique Constraint Collisions:** `ac_groups` (`2026_12_08_000100:20,22`), `action_definitions` (`2026_12_08_000200:22,24`), and `workflows` (`2026_12_08_000300:24,26`) combine `softDeletes()` with `UNIQUE(organization_id, name)`. Deleting a record permanently blocks creating a new record with the same name.
2. **No DB-Level 1:1 Active Device Assignment Guard:** `device_assignments` (`2026_11_07_000400:35-48`) has non-unique indexes on `(organization_id, ac_unit_id, is_current)` and `(device_id, is_current)`. Concurrent assignments can create duplicate `is_current = true` rows.
3. **Cascade vs. Restrict Deletion Conflict:** `sites`, `buildings`, `floors`, `spaces` cascade-delete from `organizations`, while `ac_units.space_id` has `RESTRICT` (`2026_11_07_000300:66`). Deleting an organization or parent location with ACs can fail with FK errors.
4. **Type Mismatch & Missing FK on `global_polling_settings.updated_by`:** Defined as `unsignedInteger` with no FK (`2026_11_30_000900:15`), mismatching `users.id` (`unsignedBigInteger`).

### Medium-Priority Issues
5. **Unconstrained & Unindexed UUID Columns:** `ac_state_history.{device_event_id, command_id}`, `activity_logs.{command_id, device_event_id}`, and `notifications.device_event_id` have neither foreign keys nor indexes. `device_events.command_id` has an index but no FK.
6. **Duplicate / Conflicting Storage:**
   - `users.notification_preferences` JSON column coexists with normalized `notification_preferences` table.
   - `execution_runs` stores 10 denormalized counters (`count_*`) that can drift under concurrency and omits `count_queued` despite `ExecutionItemStatus::Queued` existing.
7. **Missing Composite Tenant FKs:** Child tables duplicate `organization_id` without composite FKs `(organization_id, parent_id)`, relying purely on application code to prevent cross-tenant parent-child links.
8. **Migration Rollback & Redundant Index Defects:**
   - `2026_11_07_000800:15,17,27` adds both `unique()` and `index('serial_number')`, and `down()` only drops the unique index.
   - `2026_11_21_000900:14,21` adds a low-cardinality index on `desired_power_state` and `down()` drops columns without dropping the index.
9. **Missing Query Indexes:** Recommended additions (proposed): `notifications(user_id, read_at)`, `ac_commands(correlation_id)`, `execution_items(ac_command_id)`, `execution_attempts(ac_command_id)`, `ac_state_snapshots(organization_id, power_state)`, `devices(organization_id, last_seen_at)`.
10. **Unbounded Append-Only Growth:** `device_events`, `ac_state_history`, `activity_logs`, `audit_logs`, `execution_events`, and `execution_attempts` have no pruning job or partitioning (`config('hvac.operations.retention_days') = 365` is unused).
