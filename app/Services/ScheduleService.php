<?php

namespace App\Services;

use App\Enums\ExecutionRunStatus;
use App\Enums\ScheduleRecurrence;
use App\Models\ActionDefinition;
use App\Models\ExecutionRun;
use App\Models\Organization;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Models\Workflow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates runs from schedules exactly once per occurrence.
 *
 * The occurrence key is stored in the database with a unique index, so a
 * duplicated cron tick, a retried request or two workers racing cannot fan out
 * the same 09:00 run twice.
 */
class ScheduleService
{
    public function __construct(
        private SchedulePlanner $planner,
        private ExecutionService $executions,
        private AuditService $audit,
    ) {}

    public function create(Organization $organization, ?User $actor, array $data): Schedule
    {
        $schedule = new Schedule();
        $schedule->fill($this->attributes($organization, $data));
        $schedule->organization_id = $organization->id;
        $schedule->created_by = $actor?->id;
        $schedule->updated_by = $actor?->id;
        $schedule->status = $data['status'] ?? Schedule::STATUS_ACTIVE;

        $this->validate($schedule, $organization);

        $schedule->next_run_at = $schedule->status === Schedule::STATUS_ACTIVE
            ? $this->planner->nextRunAfter($schedule)
            : null;

        $schedule->save();

        $this->audit->record($organization, $actor, 'schedule.created', 'schedule', $schedule->id, null, $schedule->toArray());

        return $schedule;
    }

    public function update(Schedule $schedule, ?User $actor, array $data): Schedule
    {
        $before = $schedule->toArray();
        $schedule->fill($this->attributes($schedule->organization, $data, $schedule));

        if (array_key_exists('status', $data)) {
            $schedule->status = $data['status'];
        }

        $this->validate($schedule, $schedule->organization);

        $timingChanged = array_intersect_key($data, array_flip([
            'recurrence', 'time_of_day', 'day_of_week', 'day_of_month', 'run_date', 'timezone', 'status',
        ])) !== [];

        if ($timingChanged) {
            $schedule->next_run_at = $schedule->status === Schedule::STATUS_ACTIVE
                ? $this->planner->nextRunAfter($schedule)
                : null;
        }

        $schedule->updated_by = $actor?->id;
        $schedule->save();

        $this->audit->record($schedule->organization, $actor, 'schedule.updated', 'schedule', $schedule->id, $before, $schedule->toArray());

        return $schedule;
    }

    public function setStatus(Schedule $schedule, string $status, ?User $actor): Schedule
    {
        if (! in_array($status, [Schedule::STATUS_ACTIVE, Schedule::STATUS_DISABLED], true)) {
            throw ValidationException::withMessages(['status' => 'Unsupported schedule status.']);
        }

        $before = ['status' => $schedule->status, 'next_run_at' => $schedule->next_run_at?->toIso8601String()];

        $schedule->forceFill([
            'status' => $status,
            'updated_by' => $actor?->id,
            'next_run_at' => $status === Schedule::STATUS_ACTIVE
                ? ($schedule->next_run_at && $schedule->next_run_at->isFuture()
                    ? $schedule->next_run_at
                    : $this->planner->nextRunAfter($schedule))
                : null,
        ])->save();

        $this->audit->record(
            $schedule->organization,
            $actor,
            $status === Schedule::STATUS_ACTIVE ? 'schedule.enabled' : 'schedule.disabled',
            'schedule',
            $schedule->id,
            $before,
            ['status' => $schedule->status, 'next_run_at' => $schedule->next_run_at?->toIso8601String()],
        );

        return $schedule;
    }

    /**
     * Recalculate active schedules when an organization changes its timezone.
     */
    public function recalculateForOrganizationTimezone(Organization $organization, string $oldTimezone, string $newTimezone, ?User $actor = null): int
    {
        if ($oldTimezone === $newTimezone || ! in_array($newTimezone, timezone_identifiers_list(), true)) {
            return 0;
        }

        $schedules = Schedule::query()
            ->where('organization_id', $organization->id)
            ->where('status', Schedule::STATUS_ACTIVE)
            ->where(function ($query) use ($oldTimezone) {
                $query->where('timezone', $oldTimezone)->orWhereNull('timezone');
            })
            ->get();

        $updated = 0;

        foreach ($schedules as $schedule) {
            $before = ['timezone' => $schedule->timezone, 'next_run_at' => $schedule->next_run_at?->toIso8601String()];
            $schedule->timezone = $newTimezone;
            $schedule->next_run_at = $this->planner->nextRunAfter($schedule);
            $schedule->updated_by = $actor?->id;
            $schedule->save();

            $this->audit->record(
                $organization,
                $actor,
                'schedule.timezone_recalculated',
                'schedule',
                $schedule->id,
                $before,
                ['timezone' => $schedule->timezone, 'next_run_at' => $schedule->next_run_at?->toIso8601String()],
            );
            $updated++;
        }

        return $updated;
    }

    public function delete(Schedule $schedule, ?User $actor): void
    {
        $this->audit->record($schedule->organization, $actor, 'schedule.deleted', 'schedule', $schedule->id, $schedule->toArray(), null);
        $schedule->forceFill(['status' => Schedule::STATUS_ARCHIVED, 'next_run_at' => null])->save();
        $schedule->delete();
    }

    /**
     * Process every schedule that is due. Returns counters for the console
     * command output and tests.
     *
     * @return array{due: int, dispatched: int, skipped: int, failed: int}
     */
    public function runDue(int $limit = 100): array
    {
        $due = Schedule::query()
            ->where('status', Schedule::STATUS_ACTIVE)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now())
            ->orderBy('next_run_at')
            ->limit(max(1, $limit))
            ->get();

        $stats = ['due' => $due->count(), 'dispatched' => 0, 'skipped' => 0, 'failed' => 0];
        $runs = [];

        foreach ($due as $schedule) {
            try {
                $result = $this->trigger($schedule, $schedule->next_run_at->copy(), false);
            } catch (\Throwable $exception) {
                report($exception);
                $stats['failed']++;
                continue;
            }

            $stats[$result['outcome'] === 'dispatched' ? 'dispatched' : ($result['outcome'] === 'failed' ? 'failed' : 'skipped')]++;

            if ($result['run']) {
                $runs[] = $result['run'];
            }
        }

        // Dispatch the first bounded batch immediately so a manual or cron
        // trigger does not wait a full minute for visible progress.
        foreach ($runs as $run) {
            $this->executions->advance($run);
        }

        return $stats;
    }

    /**
     * @return array{outcome: string, run: ?ExecutionRun, occurrence: ?ScheduleOccurrence}
     */
    public function runNow(Schedule $schedule, ?User $actor): array
    {
        $result = $this->trigger($schedule, now(), true, $actor);

        if ($result['run']) {
            $this->executions->advance($result['run']);
        }

        return $result;
    }

    /**
     * @return array{outcome: string, run: ?ExecutionRun, occurrence: ?ScheduleOccurrence}
     */
    private function trigger(Schedule $schedule, Carbon $scheduledFor, bool $manual, ?User $actor = null): array
    {
        $scheduledFor = $scheduledFor->copy()->utc();

        return DB::transaction(function () use ($schedule, $scheduledFor, $manual, $actor) {
            $locked = Schedule::query()->whereKey($schedule->id)->lockForUpdate()->first();

            if (! $locked) {
                return ['outcome' => 'skipped', 'run' => null, 'occurrence' => null];
            }

            $key = $manual
                ? 'manual-'.now()->utc()->format('YmdHis').'-'.substr(bin2hex(random_bytes(3)), 0, 6)
                : $this->planner->occurrenceKey($scheduledFor);

            $existing = ScheduleOccurrence::query()
                ->where('schedule_id', $locked->id)
                ->where('occurrence_key', $key)
                ->first();

            if ($existing) {
                if (! $manual) {
                    $this->advance($locked, $scheduledFor);
                }

                return ['outcome' => 'skipped', 'run' => $existing->run, 'occurrence' => $existing];
            }

            $grace = max(0, (int) ($locked->misfire_grace_minutes ?? 60));
            $nowUtc = now()->utc();
            $lateMinutes = $scheduledFor->lt($nowUtc) ? (int) $scheduledFor->diffInMinutes($nowUtc) : 0;
            $isMissed = ! $manual && $lateMinutes >= 1;
            $isOutsideWindow = ! $manual && $lateMinutes > $grace;

            if ($isMissed && $locked->misfirePolicy()->value === 'skip') {
                $note = sprintf('Missed by %d minute(s); misfire policy skipped it.', $lateMinutes);
                $occurrence = $this->occurrence($locked, $key, $scheduledFor, 'missed', $note);
                $this->advance($locked, $scheduledFor);
                $this->audit->record($locked->organization, null, 'schedule.misfired', 'schedule', $locked->id, null, [
                    'occurrence_key' => $key,
                    'policy' => 'skip',
                    'late_minutes' => $lateMinutes,
                ]);

                return ['outcome' => 'skipped', 'run' => null, 'occurrence' => $occurrence];
            }

            if ($isOutsideWindow && $locked->misfirePolicy()->value === 'within_window') {
                $note = sprintf('Missed by %d minute(s), outside the %d-minute grace window.', $lateMinutes, $grace);
                $occurrence = $this->occurrence($locked, $key, $scheduledFor, 'missed', $note);
                $this->advance($locked, $scheduledFor);
                $this->audit->record($locked->organization, null, 'schedule.misfired', 'schedule', $locked->id, null, [
                    'occurrence_key' => $key,
                    'policy' => 'within_window',
                    'late_minutes' => $lateMinutes,
                    'grace_minutes' => $grace,
                ]);

                return ['outcome' => 'skipped', 'run' => null, 'occurrence' => $occurrence];
            }

            if (! $manual && $locked->overlap_policy === 'skip' && $this->hasActiveRun($locked)) {
                $occurrence = $this->occurrence($locked, $key, $scheduledFor, 'skipped_overlap', 'The previous run for this schedule is still active.');
                $this->advance($locked, $scheduledFor);
                $this->audit->record($locked->organization, null, 'schedule.skipped_overlap', 'schedule', $locked->id, null, [
                    'occurrence_key' => $key,
                ]);

                return ['outcome' => 'skipped', 'run' => null, 'occurrence' => $occurrence];
            }

            $occurrence = $this->occurrence($locked, $key, $scheduledFor, 'pending', $isMissed ? "Started late by {$lateMinutes} minute(s)." : null);

            try {
                $run = $locked->isActionSchedule()
                    ? $this->bulkRunFor($locked, $occurrence, $actor)
                    : $this->workflowRunFor($locked, $occurrence, $actor);
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first() ?: 'The schedule target could not be resolved.';

                $occurrence->update([
                    'status' => 'failed',
                    'note' => mb_substr($message, 0, 250),
                ]);

                $this->advance($locked, $scheduledFor);

                return ['outcome' => 'failed', 'run' => null, 'occurrence' => $occurrence];
            }

            $occurrence->update([
                'status' => 'dispatched',
                'execution_run_id' => $run->id,
                'dispatched_at' => now(),
            ]);

            $locked->forceFill([
                'last_run_at' => now(),
                'last_dispatched_at' => now(),
            ]);

            $this->advance($locked, $scheduledFor, $run);

            return ['outcome' => 'dispatched', 'run' => $run, 'occurrence' => $occurrence];
        });
    }

    private function bulkRunFor(Schedule $schedule, ScheduleOccurrence $occurrence, ?User $actor): ExecutionRun
    {
        $action = $schedule->actionDefinition;

        if (! $action || $action->organization_id !== $schedule->organization_id) {
            throw ValidationException::withMessages(['action' => 'This schedule has no valid action definition.']);
        }

        return $this->executions->startBulkRun(
            $schedule->organization,
            $actor,
            $action,
            $schedule->target() ?? \App\Enums\TargetType::Manual,
            $schedule->targetConfig(),
            is_array($schedule->action_parameters) ? $schedule->action_parameters : [],
            ExecutionRun::SOURCE_SCHEDULE,
            $schedule,
            $occurrence,
        );
    }

    private function workflowRunFor(Schedule $schedule, ScheduleOccurrence $occurrence, ?User $actor): ExecutionRun
    {
        $workflow = $schedule->workflow;

        if (! $workflow || $workflow->organization_id !== $schedule->organization_id) {
            throw ValidationException::withMessages(['workflow' => 'This schedule has no valid workflow.']);
        }

        return $this->executions->startWorkflowRun(
            $schedule->organization,
            $actor,
            $workflow,
            ExecutionRun::SOURCE_SCHEDULE,
            $schedule,
            $occurrence,
        );
    }

    private function hasActiveRun(Schedule $schedule): bool
    {
        return ExecutionRun::query()
            ->where('organization_id', $schedule->organization_id)
            ->where(function ($query) use ($schedule) {
                $query->where('schedule_id', $schedule->id);

                if ($schedule->workflow_id) {
                    $query->orWhere('workflow_id', $schedule->workflow_id);
                }
            })
            ->whereIn('status', [ExecutionRunStatus::Pending->value, ExecutionRunStatus::Running->value])
            ->exists();
    }

    private function advance(Schedule $schedule, Carbon $scheduledFor, ?ExecutionRun $run = null): void
    {
        // Always advance from max($scheduledFor, now()) so scheduler downtime never
        // triggers a burst of historical catch-up executions on consecutive cron ticks.
        $nowUtc = now()->utc();
        $anchor = $scheduledFor->greaterThan($nowUtc)
            ? $scheduledFor->copy()->addSecond()
            : $nowUtc->copy()->addSecond();

        $next = $schedule->recurrence() === ScheduleRecurrence::Once
            ? null
            : $this->planner->nextRunAfter($schedule, $anchor);

        if ($schedule->recurrence() === ScheduleRecurrence::Once) {
            $schedule->status = Schedule::STATUS_DISABLED;
        }

        $schedule->forceFill([
            'next_run_at' => $next,
            'last_dispatched_at' => $run ? now() : $schedule->last_dispatched_at,
        ])->save();
    }

    private function occurrence(Schedule $schedule, string $key, Carbon $scheduledFor, string $status, ?string $note = null): ScheduleOccurrence
    {
        return ScheduleOccurrence::create([
            'organization_id' => $schedule->organization_id,
            'schedule_id' => $schedule->id,
            'occurrence_key' => $key,
            'scheduled_for' => $scheduledFor,
            'status' => $status,
            'note' => $note ? mb_substr($note, 0, 250) : null,
            'dispatched_at' => $status === 'dispatched' ? now() : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(Organization $organization, array $data, ?Schedule $existing = null): array
    {
        $runType = (string) ($data['run_type'] ?? $existing?->run_type ?? Schedule::RUN_TYPE_ACTION);

        return [
            'name' => trim((string) ($data['name'] ?? $existing?->name ?? '')),
            'description' => $this->nullable($data['description'] ?? $existing?->description),
            'run_type' => $runType,
            'action_definition_id' => $data['action_definition_id'] ?? $existing?->action_definition_id,
            'workflow_id' => $data['workflow_id'] ?? $existing?->workflow_id,
            'target_type' => $data['target_type'] ?? $existing?->target_type,
            'target_config' => $data['target_config'] ?? $existing?->target_config,
            'action_parameters' => $data['action_parameters'] ?? $existing?->action_parameters,
            'recurrence' => $data['recurrence'] ?? $existing?->recurrence ?? ScheduleRecurrence::Once->value,
            'time_of_day' => $data['time_of_day'] ?? $existing?->time_of_day ?? '09:00',
            'day_of_week' => $data['day_of_week'] ?? $existing?->day_of_week,
            'day_of_month' => $data['day_of_month'] ?? $existing?->day_of_month,
            'run_date' => $data['run_date'] ?? $existing?->run_date,
            'timezone' => $data['timezone'] ?? $existing?->timezone ?? ($organization->timezone ?: 'UTC'),
            'misfire_policy' => $data['misfire_policy'] ?? $existing?->misfire_policy ?? 'run_once',
            'misfire_grace_minutes' => $data['misfire_grace_minutes'] ?? $existing?->misfire_grace_minutes ?? 60,
            'overlap_policy' => $data['overlap_policy'] ?? $existing?->overlap_policy ?? 'skip',
        ];
    }

    private function validate(Schedule $schedule, Organization $organization): void
    {
        $errors = [];

        if ($schedule->name === '') {
            $errors['name'] = 'A schedule name is required.';
        }

        if ($schedule->isActionSchedule()) {
            $action = $schedule->action_definition_id
                ? ActionDefinition::where('organization_id', $organization->id)->find($schedule->action_definition_id)
                : null;

            if (! $action) {
                $errors['action_definition_id'] = 'Choose an action to run.';
            } else {
                $schedule->action_definition_id = $action->id;
            }

            $schedule->workflow_id = null;
        } else {
            $workflow = $schedule->workflow_id
                ? Workflow::where('organization_id', $organization->id)->find($schedule->workflow_id)
                : null;

            if (! $workflow) {
                $errors['workflow_id'] = 'Choose a workflow to run.';
            } else {
                $schedule->workflow_id = $workflow->id;
            }

            $schedule->action_definition_id = null;
        }

        if (! in_array($schedule->recurrence, array_column(ScheduleRecurrence::cases(), 'value'), true)) {
            $errors['recurrence'] = 'Unsupported recurrence.';
        }

        if ($schedule->recurrence() === ScheduleRecurrence::Once) {
            if (! $schedule->run_date) {
                $errors['run_date'] = 'Choose the date for a one-time schedule.';
            } elseif (in_array($schedule->timezone, timezone_identifiers_list(), true)) {
                $next = $this->planner->nextRunAfter($schedule);
                if (! $next) {
                    $errors['run_date'] = 'The chosen date and time are already in the past for this timezone.';
                }
            } elseif ($schedule->run_date->copy()->endOfDay()->isPast()) {
                $errors['run_date'] = 'The chosen date is already in the past.';
            }
        }

        if ($schedule->recurrence() === ScheduleRecurrence::Weekly && $schedule->day_of_week === null) {
            $errors['day_of_week'] = 'Choose the day of the week.';
        }

        if ($schedule->recurrence() === ScheduleRecurrence::Monthly && $schedule->day_of_month === null) {
            $errors['day_of_month'] = 'Choose the day of the month.';
        }

        if (! in_array($schedule->timezone, timezone_identifiers_list(), true)) {
            $errors['timezone'] = 'Choose a valid timezone.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}
