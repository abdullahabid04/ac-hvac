<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Domain configuration
    |--------------------------------------------------------------------------
    | All values that influence domain behavior are centralized here. The
    | default remote policy is deliberately explicit because the reference SRS
    | records "Disabled" as a recommendation that still needs client approval.
    */
    'device_offline_after_minutes' => (int) env('HVAC_DEVICE_OFFLINE_AFTER_MINUTES', 5),
    'state_stale_after_minutes' => (int) env('HVAC_STATE_STALE_AFTER_MINUTES', 5),
    'command_ttl_seconds' => (int) env('HVAC_COMMAND_TTL_SECONDS', 120),
    'heartbeat_interval_seconds' => 30,
    'default_remote_policy' => env('HVAC_DEFAULT_REMOTE_POLICY', 'disabled'),
    'default_temperature_setpoint' => (int) env('HVAC_DEFAULT_TEMPERATURE_SETPOINT', 22),
    'temperature_default_step' => 1,

    'simulator' => [
        // Development-only. Never enabled in production environments.
        'auto_respond' => (bool) env('HVAC_SIMULATOR_AUTO_RESPOND', false),
        'label' => 'Development simulator',
    ],

    'notification_categories' => [
        'device_offline' => 'Device offline',
        'device_reconnected' => 'Device reconnected',
        'command_failure' => 'Command failures and timeouts',
        'stale_state' => 'Stale AC state',
        'physical_remote' => 'Physical remote activity',
        'unknown_ir' => 'Unknown IR signals',
        'command_completed' => 'Command completed (informational)',
        'operation_failure' => 'Bulk action, workflow and schedule failures',
    ],

    /*
    |--------------------------------------------------------------------------
    | Operations & automation
    |--------------------------------------------------------------------------
    | Shared hosting is the reference deployment: no queue daemon, no Redis and
    | no in-process scheduler. Work is advanced by the Laravel Scheduler running
    | from cron, in bounded batches, so a single tick can never exhaust the
    | PHP worker or the database connection pool.
    */
    'operations' => [
        // Publish commands synchronously on shared hosting so commands never stay stuck in Created
        // when no persistent queue daemon is running.
        'sync_publish' => (bool) env('HVAC_OPS_SYNC_PUBLISH', true),
        // Targets dispatched to the command pipeline per run tick.
        'batch_size' => (int) env('HVAC_OPS_BATCH_SIZE', 25),
        // Hard ceiling on a single run so one mistake cannot fan out forever.
        'max_targets_per_run' => (int) env('HVAC_OPS_MAX_TARGETS', 500),
        // Cancelled/abandoned runs are closed by the reconciliation tick.
        'max_steps_per_run' => 25,
        // Execution commands stay deliverable longer than interactive ones so
        // an offline device can still collect the operator's intent.
        'command_ttl_seconds' => (int) env('HVAC_OPS_COMMAND_TTL_SECONDS', 900),
        // A run is handed back for a later tick once it has been running this long.
        'stale_running_minutes' => 10,
        'retry' => [
            'max_attempts' => (int) env('HVAC_OPS_MAX_ATTEMPTS', 3),
            'backoff_seconds' => [30, 120, 300],
        ],
        // Runs older than this keep their records but stop being advanced.
        'retention_days' => (int) env('HVAC_OPS_RETENTION_DAYS', 365),
    ],

    'report_types' => [
        'daily_usage' => 'Daily Usage Report',
        'weekly_usage' => 'Weekly Usage Report',
        'monthly_usage' => 'Monthly Usage Report',
        'location_usage' => 'Location-wise Usage Report',
        'ac_history' => 'AC ON/OFF History Report',
        'setpoint_history' => 'Temperature Setpoint History Report',
        'device_connectivity' => 'Device Connectivity Report',
        'operations_runs' => 'Operations — Execution Runs Report',
        'operations_groups' => 'Operations — AC Groups Report',
        'operations_workflows' => 'Operations — Workflows Report',
        'operations_schedules' => 'Operations — Schedules Report',
        'operations_failed' => 'Operations — Failed & Expired Executions Report',
        'operations_retries' => 'Operations — Retry History Report',
        'operations_ac_history' => 'Operations — Per-AC Execution History Report',
    ],

    'usage' => [
        // Provisional ON intervals are included in totals but always flagged.
        'include_provisional' => true,
        // Unknown/stale gaps are never reported as OFF time.
        'unknown_is_not_off' => true,
    ],
];
