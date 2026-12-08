<?php

namespace App\Services;

use App\Enums\ActionType;
use App\Enums\CommandStatus;
use App\Enums\ExecutionItemStatus;
use App\Enums\ExecutionRunStatus;
use App\Enums\FailurePolicy;
use App\Enums\NotificationSeverity;
use App\Enums\PowerState;
use App\Enums\StepCompletion;
use App\Enums\TargetType;
use App\Models\AcCommand;
use App\Models\AcStateSnapshot;
use App\Models\AcUnit;
use App\Models\ActionDefinition;
use App\Models\Device;
use App\Models\ExecutionAttempt;
use App\Models\ExecutionEvent;
use App\Models\ExecutionItem;
use App\Models\ExecutionRun;
use App\Models\Organization;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Owns the execution lifecycle: create a run, resolve its targets, dispatch
 * commands in bounded batches, reconcile device evidence and close the run.
 *
 * The flow deliberately mirrors the HTTP path (AcCommandService) so bulk and
 * scheduled operations can never bypass capability validation, idempotency or
 * the desired-state/heartbeat contract.
 */
class ExecutionService
{
    public function __construct(
        private TargetResolver $targets,
        private AcCommandService $commands,
        private ActivityService $activity,
        private NotificationService $notifications,
    ) {}

    public function startBulkRun(
        Organization $organization,
        ?User $actor,
        ActionDefinition $action,
        TargetType|string $targetType,
        array $targetConfig,
        array $parameters = [],
        string $source = ExecutionRun::SOURCE_MANUAL,
        ?Schedule $schedule = null,
        ?ScheduleOccurrence $occurrence = null,
    ): ExecutionRun {
        $targetType = $targetType instanceof TargetType ? $targetType : TargetType::from((string) $targetType);
        $parameters = array_merge($action->parameters(), $parameters);
        $resolution = $this->targets->resolve($organization, $targetType, $targetConfig);

        if ($resolution->isEmpty()) {
            throw ValidationException::withMessages([
                'target' => 'No air conditioners matched this target. Nothing was dispatched.',
            ]);
        }

        $desiredState = $action->type()->desiredState($parameters);

        $run = DB::transaction(function () use ($organization, $actor, $action, $targetType, $targetConfig, $parameters, $desiredState, $resolution, $source, $schedule, $occurrence) {
            $run = ExecutionRun::create([
                'organization_id' => $organization->id,
                'run_type' => ExecutionRun::TYPE_BULK,
                'source' => $source,
                'action_definition_id' => $action->id,
                'schedule_id' => $schedule?->id,
                'schedule_occurrence_id' => $occurrence?->id,
                'created_by' => $actor?->id,
                'status' => ExecutionRunStatus::Pending,
                'failure_policy' => FailurePolicy::ContinueAndReport->value,
                'step_completion' => StepCompletion::Dispatched->value,
                'retry_policy' => config('hvac.operations.retry'),
                'config_snapshot' => [
                    'run_type' => ExecutionRun::TYPE_BULK,
                    'action' => [
                        'definition_id' => $action->id,
                        'name' => $action->name,
                        'type' => $action->action_type,
                        'parameters' => $parameters,
                        'desired_state' => $desiredState,
                    ],
                    'target' => $this->targets->describe($organization, $targetType, $targetConfig),
                ],
                'target_snapshot' => $resolution->snapshot(),
                'target_type' => $targetType->value,
                'target_config' => $targetConfig,
                'targets_total' => $resolution->count(),
                'total_steps' => 1,
            ]);

            foreach ($resolution->acUnits as $ac) {
                ExecutionItem::create([
                    'organization_id' => $organization->id,
                    'execution_run_id' => $run->id,
                    'workflow_step_id' => null,
                    'step_position' => 0,
                    'ac_unit_id' => $ac->id,
                    'action_type' => $action->action_type,
                    'parameters' => $parameters,
                    'target_snapshot' => [
                        'asset_code' => $ac->asset_code,
                        'name' => $ac->name,
                        'location' => $ac->locationLabel(),
                    ],
                    'status' => ExecutionItemStatus::Pending,
                ]);
            }

            $this->event($run, 'run_created', null, null, [
                'source' => $source,
                'targets' => $resolution->count(),
                'truncated' => $resolution->truncated,
                'ignored' => $resolution->ignoredIds,
            ]);

            return $run;
        });

        $this->activity->record(
            $organization,
            null,
            \App\Enums\EventSource::Portal,
            'operations_run_created',
            sprintf('Bulk "%s" created for %d AC(s).', $action->name, $run->targets_total),
            'pending',
            user: $actor,
        );

        return $run;
    }

    public function startWorkflowRun(
        Organization $organization,
        ?User $actor,
        Workflow $workflow,
        string $source = ExecutionRun::SOURCE_MANUAL,
        ?Schedule $schedule = null,
        ?ScheduleOccurrence $occurrence = null,
    ): ExecutionRun {
        $steps = $workflow->steps()->with('actionDefinition')->get();

        if ($steps->isEmpty()) {
            throw ValidationException::withMessages(['workflow' => 'This workflow has no steps to run.']);
        }

        $run = DB::transaction(function () use ($organization, $actor, $workflow, $steps, $source, $schedule, $occurrence) {
            $run = ExecutionRun::create([
                'organization_id' => $organization->id,
                'run_type' => ExecutionRun::TYPE_WORKFLOW,
                'source' => $source,
                'workflow_id' => $workflow->id,
                'schedule_id' => $schedule?->id,
                'schedule_occurrence_id' => $occurrence?->id,
                'created_by' => $actor?->id,
                'status' => ExecutionRunStatus::Pending,
                'failure_policy' => $workflow->failurePolicy()->value,
                'step_completion' => $workflow->stepCompletion()->value,
                'retry_policy' => $workflow->retryPolicy(),
                'config_snapshot' => [
                    'run_type' => ExecutionRun::TYPE_WORKFLOW,
                    'workflow' => [
                        'id' => $workflow->id,
                        'name' => $workflow->name,
                        'version' => $workflow->version,
                        'failure_policy' => $workflow->failurePolicy()->value,
                        'step_completion' => $workflow->stepCompletion()->value,
                        'steps' => $steps->map(function (WorkflowStep $step) {
                            $resolvedActionType = $step->action_type ?? $step->actionDefinition?->action_type;
                            $actionName = $step->actionDefinition?->name
                                ?? ($resolvedActionType ? ActionType::tryFrom((string) $resolvedActionType)?->label() : null)
                                ?? $step->label();

                            return [
                                'id' => $step->id,
                                'position' => $step->position,
                                'name' => $step->name,
                                'type' => $step->step_type,
                                'action_type' => $resolvedActionType,
                                'action_definition_id' => $step->action_definition_id,
                                'action_name' => $actionName,
                                'parameters' => $step->actionParameters(),
                                'target_type' => $step->target_type,
                                'target_config' => $step->targetConfig(),
                                'delay_seconds' => $step->delay_seconds,
                            ];
                        })->values()->all(),
                    ],
                ],
                'target_snapshot' => ['steps' => []],
                'targets_total' => 0,
                'total_steps' => $steps->count(),
                'current_step' => 0,
            ]);

            $this->event($run, 'run_created', null, null, ['source' => $source, 'steps' => $steps->count()]);

            return $run;
        });

        $this->activity->record(
            $organization,
            null,
            \App\Enums\EventSource::Portal,
            'operations_run_created',
            sprintf('Workflow "%s" started (%d step(s)).', $workflow->name, $run->total_steps),
            'pending',
            user: $actor,
        );

        return $run;
    }

    /**
     * Advance a run by at most one bounded batch. Protected by a per-run lock
     * so overlapping scheduler ticks or manual triggers never double-dispatch.
     */
    public function advance(ExecutionRun $run): void
    {
        $lock = Cache::lock("hvac:execution_run:{$run->id}", 60);

        if (! $lock->get()) {
            return;
        }

        try {
            $run = ExecutionRun::query()->find($run->id);

            if (! $run || $run->status === ExecutionRunStatus::Cancelled || $run->status->isTerminal()) {
                return;
            }

            $this->reconcileItems($run);

            if ($run->status === ExecutionRunStatus::Pending) {
                $run->forceFill([
                    'status' => ExecutionRunStatus::Running,
                    'started_at' => $run->started_at ?? now(),
                ])->save();

                $this->event($run, 'run_started');
            }

            $budget = max(1, (int) config('hvac.operations.batch_size', 25));

            if ($run->isBulk()) {
                $this->dispatchPending($run, 0, $budget);

                $this->refreshCounters($run);
                $this->finalizeIfResolved($run);

                return;
            }

            $this->advanceWorkflow($run, $budget);
            $this->refreshCounters($run);
            $this->finalizeIfResolved($run);
        } finally {
            $lock->release();
        }
    }

    /**
     * Reconcile active execution items when a device checks in via POST /api/v1/heartbeat.
     *
     * Delivery happens when the heartbeat response carries the desired state for an active
     * command; confirmation happens only when the device reports a matching state at or
     * after command issuance. Opposite reported states stay AwaitingConfirmation.
     */
    public function reconcileFromUnifiedHeartbeat(AcUnit $ac, Device $device, CarbonInterface $occurredAt): void
    {
        $items = ExecutionItem::query()
            ->where('organization_id', $ac->organization_id)
            ->where('ac_unit_id', $ac->id)
            ->whereNotNull('ac_command_id')
            ->whereIn('status', [
                ExecutionItemStatus::Queued->value,
                ExecutionItemStatus::AwaitingDelivery->value,
                ExecutionItemStatus::Delivered->value,
                ExecutionItemStatus::AwaitingConfirmation->value,
            ])
            ->with(['command', 'run'])
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            return;
        }

        $snapshot = $ac->stateSnapshot()->first();
        $touchedRunIds = [];

        foreach ($items as $item) {
            $command = $item->command;

            if (! $command || $command->status === CommandStatus::Failed || $command->status === CommandStatus::Expired) {
                continue;
            }

            // If the command already passed its expiry window before this heartbeat, expire it.
            if ($command->expires_at && $command->expires_at->isPast() && $command->status !== CommandStatus::Completed) {
                $command->update([
                    'status' => CommandStatus::Expired,
                    'failure_code' => 'expired',
                    'failure_message' => 'The command expired before the device collected it.',
                ]);
                $this->reconcileItem($item->fresh(['command', 'run', 'acUnit.stateSnapshot']));
                $touchedRunIds[$item->execution_run_id] = true;

                continue;
            }

            $wasDelivered = $item->delivered_at !== null;
            $wasConfirmed = $item->status === ExecutionItemStatus::Confirmed;

            // Mark command & item delivered on first heartbeat collection.
            if (in_array($command->status, [CommandStatus::Created, CommandStatus::Published], true)) {
                $command->update([
                    'status' => CommandStatus::Received,
                    'received_at' => $command->received_at ?? $occurredAt,
                ]);
            }

            if (! $wasDelivered) {
                $item->update([
                    'device_id' => $item->device_id ?? $device->id,
                    'status' => ExecutionItemStatus::Delivered,
                    'delivered_at' => $occurredAt,
                    'failure_code' => null,
                    'failure_message' => null,
                ]);

                $this->event($item->run, 'item_delivered', $item, 'Device collected the desired state via heartbeat.', [
                    'ac_unit_id' => $item->ac_unit_id,
                    'device_id' => $device->id,
                    'command_id' => $command->id,
                ]);
                $touchedRunIds[$item->execution_run_id] = true;
            }

            // Check if the device's reported state matches the requested desired state.
            $desired = is_array($command->desired_state) ? $command->desired_state : [];
            $observedAfterCommand = $snapshot?->observed_at
                && $command->issued_at
                && $snapshot->observed_at->greaterThanOrEqualTo($command->issued_at);

            $match = $observedAfterCommand ? $this->reportedMatches($desired, $snapshot) : null;

            if ($match === true && ! $wasConfirmed) {
                $command->update([
                    'status' => CommandStatus::Completed,
                    'received_at' => $command->received_at ?? $occurredAt,
                    'completed_at' => $command->completed_at ?? $occurredAt,
                ]);

                $item->update([
                    'device_id' => $item->device_id ?? $device->id,
                    'status' => ExecutionItemStatus::Confirmed,
                    'delivered_at' => $item->delivered_at ?? $occurredAt,
                    'confirmed_at' => $item->confirmed_at ?? $occurredAt,
                    'last_reported' => $this->reportedPayload($snapshot),
                    'failure_code' => null,
                    'failure_message' => null,
                ]);

                $this->event($item->run, 'item_confirmed', $item, 'Device reported the requested state via heartbeat.', [
                    'ac_unit_id' => $item->ac_unit_id,
                    'device_id' => $device->id,
                    'command_id' => $command->id,
                ]);
                $touchedRunIds[$item->execution_run_id] = true;
            } elseif ($match === false) {
                // Opposite state report: preserve AwaitingConfirmation (never mark Failed).
                $item->update([
                    'status' => ExecutionItemStatus::AwaitingConfirmation,
                    'delivered_at' => $item->delivered_at ?? $occurredAt,
                    'last_reported' => $this->reportedPayload($snapshot),
                ]);
                $touchedRunIds[$item->execution_run_id] = true;
            } elseif ($item->status !== ExecutionItemStatus::Confirmed && $item->status !== ExecutionItemStatus::AwaitingConfirmation) {
                $item->update([
                    'status' => ExecutionItemStatus::AwaitingConfirmation,
                    'delivered_at' => $item->delivered_at ?? $occurredAt,
                    'last_reported' => $this->reportedPayload($snapshot),
                ]);
                $touchedRunIds[$item->execution_run_id] = true;
            }
        }

        foreach (array_keys($touchedRunIds) as $runId) {
            $run = ExecutionRun::query()->find($runId);
            if (! $run || $run->status->isTerminal()) {
                continue;
            }

            $this->refreshCounters($run);
            $this->finalizeIfResolved($run);
        }
    }

    /**
     * Reconcile every item that references a command. Runs on each tick so the
     * run reflects device evidence even when no new work is dispatched.
     */
    public function reconcileItems(ExecutionRun $run): void
    {
        $items = $run->items()
            ->whereNotNull('ac_command_id')
            ->whereNotIn('status', $this->terminalValues())
            ->with(['command', 'acUnit.stateSnapshot'])
            ->get();

        foreach ($items as $item) {
            $this->reconcileItem($item);
        }
    }

    public function reconcileItem(ExecutionItem $item): void
    {
        $command = $item->command;

        if (! $command) {
            return;
        }

        $status = $command->status;

        if ($status === CommandStatus::Expired) {
            $code = $command->failure_code ?? 'command_expired';
            $message = $command->failure_message ?? 'The device did not collect the request before it expired.';

            if (in_array($code, ['superseded', 'cancelled_by_operator'], true)) {
                $item->update([
                    'status' => ExecutionItemStatus::Skipped,
                    'failure_code' => $code,
                    'failure_message' => $message,
                ]);

                $this->event($item->run, 'item_skipped', $item, $message, [
                    'ac_unit_id' => $item->ac_unit_id,
                    'reason' => $code,
                ]);

                return;
            }

            if ($this->isObsoleteForAc($item, $item->acUnit)) {
                $this->markSkippedObsolete($item->run, $item);

                return;
            }

            if ($this->canAutoRetry($item->run, $item)) {
                $this->scheduleAutomaticRetry($item->run, $item, $code, $message);

                return;
            }

            $item->update([
                'status' => ExecutionItemStatus::Expired,
                'next_retry_at' => null,
                'failure_code' => $code,
                'failure_message' => $message,
            ]);

            $this->event($item->run, 'item_expired', $item, $message, [
                'ac_unit_id' => $item->ac_unit_id,
                'command_id' => $command->id,
            ]);

            return;
        }

        if ($status === CommandStatus::Failed) {
            $code = $command->failure_code ?? 'command_failed';
            $message = $command->failure_message ?? 'The device reported that the command failed.';

            if ($this->isObsoleteForAc($item, $item->acUnit)) {
                $this->markSkippedObsolete($item->run, $item);

                return;
            }

            if ($this->canAutoRetry($item->run, $item) && ! in_array($code, ['validation_failed', 'unsupported'], true)) {
                $this->scheduleAutomaticRetry($item->run, $item, $code, $message);

                return;
            }

            $item->update([
                'status' => ExecutionItemStatus::Failed,
                'next_retry_at' => null,
                'failure_code' => $code,
                'failure_message' => $message,
            ]);

            $this->event($item->run, 'item_failed', $item, $message, [
                'ac_unit_id' => $item->ac_unit_id,
                'command_id' => $command->id,
                'failure_code' => $code,
            ]);

            return;
        }

        if ($status === CommandStatus::Received || $status === CommandStatus::TransmissionAttempted) {
            $wasDelivered = $item->delivered_at !== null;
            $deliveredAt = $item->delivered_at ?? $command->received_at ?? now();

            $item->update([
                'status' => ExecutionItemStatus::Delivered,
                'delivered_at' => $deliveredAt,
                'failure_code' => null,
                'failure_message' => null,
            ]);

            if (! $wasDelivered) {
                $this->event($item->run, 'item_delivered', $item, 'Device received the command.', [
                    'ac_unit_id' => $item->ac_unit_id,
                    'command_id' => $command->id,
                ]);
            }

            return;
        }

        if ($status !== CommandStatus::Completed) {
            return;
        }

        $wasDelivered = $item->delivered_at !== null;
        $deliveredAt = $item->delivered_at ?? $command->received_at ?? $command->completed_at ?? now();
        $item->update(['delivered_at' => $deliveredAt]);

        if (! $wasDelivered) {
            $this->event($item->run, 'item_delivered', $item, 'Device received the command.', [
                'ac_unit_id' => $item->ac_unit_id,
                'command_id' => $command->id,
            ]);
        }

        $snapshot = $item->acUnit?->stateSnapshot;
        $desired = is_array($command->desired_state) ? $command->desired_state : [];
        $observedAfterCommand = $snapshot?->observed_at
            && $command->issued_at
            && $snapshot->observed_at->greaterThanOrEqualTo($command->issued_at);

        $match = $observedAfterCommand ? $this->reportedMatches($desired, $snapshot) : null;

        if ($match === true) {
            $item->update([
                'status' => ExecutionItemStatus::Confirmed,
                'confirmed_at' => $item->confirmed_at ?? now(),
                'last_reported' => $this->reportedPayload($snapshot),
                'failure_code' => null,
                'failure_message' => null,
            ]);

            $this->event($item->run, 'item_confirmed', $item, 'Device reported the requested state.', [
                'ac_unit_id' => $item->ac_unit_id,
            ]);

            return;
        }

        // Opposite reported state stays AwaitingConfirmation/Pending (never immediately Failed).
        // Subsequent valid device reports will confirm it, or command expiration will handle timeout.
        $item->update([
            'status' => ExecutionItemStatus::AwaitingConfirmation,
            'last_reported' => $snapshot ? $this->reportedPayload($snapshot) : $item->last_reported,
        ]);
    }

    /**
     * Dispatch pending items for one step, honouring the per-tick budget.
     */
    private function dispatchPending(ExecutionRun $run, int $stepPosition, int $budget): int
    {
        $dueIds = DB::transaction(function () use ($run, $stepPosition, $budget) {
            return $run->items()
                ->where('step_position', $stepPosition)
                ->where('status', ExecutionItemStatus::Pending)
                ->where(function ($query) {
                    $query->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
                })
                ->orderBy('id')
                ->limit($budget)
                ->lockForUpdate()
                ->pluck('id')
                ->all();
        });

        $dispatched = 0;

        foreach ($dueIds as $itemId) {
            $item = ExecutionItem::query()->find($itemId);

            if (! $item || $item->status !== ExecutionItemStatus::Pending) {
                continue;
            }

            $this->dispatchItem($run, $item);
            $dispatched++;
        }

        return $dispatched;
    }

    private function dispatchItem(ExecutionRun $run, ExecutionItem $item, ?string $triggerOverride = null, ?User $actor = null): void
    {
        $ac = AcUnit::query()
            ->where('organization_id', $run->organization_id)
            ->with(['space.floor.building.site', 'irProfileVersion', 'stateSnapshot', 'currentAssignment.device'])
            ->find($item->ac_unit_id);

        if (! $ac) {
            $item->update([
                'status' => ExecutionItemStatus::Skipped,
                'failure_code' => 'ac_missing',
                'failure_message' => 'This air conditioner no longer exists in the organization.',
            ]);

            $this->event($run, 'item_skipped', $item, 'Air conditioner no longer exists.', [
                'ac_unit_id' => $item->ac_unit_id,
                'reason' => 'ac_missing',
            ]);

            return;
        }

        if ($ac->status !== 'active') {
            $item->update([
                'status' => ExecutionItemStatus::Skipped,
                'failure_code' => 'ac_inactive',
                'failure_message' => 'The air conditioner is not active, so no command was sent.',
            ]);

            $this->event($run, 'item_skipped', $item, 'Air conditioner is inactive.', [
                'ac_unit_id' => $ac->id,
                'reason' => 'ac_inactive',
            ]);

            return;
        }

        $attemptNo = (int) $item->attempt_count + 1;

        // Safeguard: never replay an obsolete automatic retry if a newer desired state superseded it.
        if ($attemptNo > 1 && $triggerOverride === null && $this->isObsoleteForAc($item, $ac)) {
            $this->markSkippedObsolete($run, $item);

            return;
        }

        $trigger = $triggerOverride
            ?? ($attemptNo > 1 ? 'automatic_retry' : ($run->source === ExecutionRun::SOURCE_SCHEDULE ? 'schedule' : 'manual'));

        $attempt = ExecutionAttempt::create([
            'organization_id' => $run->organization_id,
            'execution_item_id' => $item->id,
            'attempt_no' => $attemptNo,
            'trigger' => $trigger,
            'status' => 'started',
            'requested' => $item->requestedState(),
            'actor_id' => $actor?->id ?? ($attemptNo === 1 ? $run->created_by : null),
            'started_at' => now(),
        ]);

        $desired = $item->requestedState();

        try {
            $command = $this->commands->create(
                $run->organization,
                $ac,
                [
                    'action' => $item->action_type,
                    'desired_state' => $desired,
                    'expires_in_seconds' => (int) config('hvac.operations.command_ttl_seconds', 900),
                    'idempotency_key' => $this->idempotencyKey($run, $item, $attemptNo),
                ],
                $run->creator,
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'The requested state is not supported by this AC profile.';

            $item->update([
                'status' => ExecutionItemStatus::Failed,
                'attempt_count' => $attemptNo,
                'last_attempt_at' => now(),
                'failure_code' => 'validation_failed',
                'failure_message' => $message,
            ]);

            $attempt->update([
                'status' => 'failed',
                'failure_code' => 'validation_failed',
                'failure_message' => $message,
                'finished_at' => now(),
            ]);

            $this->event($run, 'item_failed', $item, $message, ['ac_unit_id' => $ac->id]);

            return;
        } catch (Throwable $exception) {
            $message = mb_substr($exception->getMessage(), 0, 480);

            $attempt->update([
                'status' => 'failed',
                'failure_code' => 'dispatch_error',
                'failure_message' => $message,
                'finished_at' => now(),
            ]);

            $this->handleTransientFailure($run, $item, $attemptNo, 'dispatch_error', $message);

            return;
        }

        $this->commands->recordDesiredState($ac, $command->desired_state ?? []);

        $device = $ac->device();
        $online = $device !== null && $device->connectivity() === \App\Enums\ConnectivityStatus::Online;

        $item->update([
            'ac_command_id' => $command->id,
            'device_id' => $device?->id,
            'status' => $online ? ExecutionItemStatus::Queued : ExecutionItemStatus::AwaitingDelivery,
            'attempt_count' => $attemptNo,
            'last_attempt_at' => now(),
            'next_retry_at' => null,
            'failure_code' => null,
            'failure_message' => $online ? null : 'The device is offline. The request is queued until it reconnects or the command expires.',
        ]);

        $attempt->update([
            'status' => 'dispatched',
            'ac_command_id' => $command->id,
            'finished_at' => now(),
        ]);

        $this->event($run, 'item_dispatched', $item, null, [
            'ac_unit_id' => $ac->id,
            'command_id' => $command->id,
            'device_online' => $online,
        ]);
    }

    private function handleTransientFailure(ExecutionRun $run, ExecutionItem $item, int $attemptNo, string $code, string $message): void
    {
        $item->attempt_count = $attemptNo;

        if ($this->canAutoRetry($run, $item)) {
            $this->scheduleAutomaticRetry($run, $item, $code, $message, $attemptNo);

            return;
        }

        $item->update([
            'status' => ExecutionItemStatus::Failed,
            'attempt_count' => $attemptNo,
            'last_attempt_at' => now(),
            'next_retry_at' => null,
            'failure_code' => $code,
            'failure_message' => $message,
        ]);

        $this->event($run, 'item_failed', $item, $message, [
            'ac_unit_id' => $item->ac_unit_id,
            'failure_code' => $code,
        ]);
    }

    private function canAutoRetry(ExecutionRun $run, ExecutionItem $item): bool
    {
        $policy = is_array($run->retry_policy) ? $run->retry_policy : [];
        $maxAttempts = max(1, (int) ($policy['max_attempts'] ?? config('hvac.operations.retry.max_attempts', 3)));

        return (int) $item->attempt_count < $maxAttempts;
    }

    private function scheduleAutomaticRetry(ExecutionRun $run, ExecutionItem $item, string $code, string $message, ?int $attemptCount = null): void
    {
        $policy = is_array($run->retry_policy) ? $run->retry_policy : [];
        $backoff = array_values((array) ($policy['backoff_seconds'] ?? config('hvac.operations.retry.backoff_seconds', [30, 120, 300])));
        $attemptsDone = $attemptCount ?? max(1, (int) $item->attempt_count);
        $index = min(max(0, $attemptsDone - 1), max(0, count($backoff) - 1));
        $delay = max(1, (int) ($backoff[$index] ?? 60));
        $nextRetryAt = now()->addSeconds($delay);

        $item->update([
            'status' => ExecutionItemStatus::Pending,
            'ac_command_id' => null,
            'attempt_count' => $attemptsDone,
            'last_attempt_at' => $item->last_attempt_at ?? now(),
            'next_retry_at' => $nextRetryAt,
            'failure_code' => $code,
            'failure_message' => $message,
        ]);

        $this->event($run, 'item_retry_scheduled', $item, "Automatic retry scheduled in {$delay}s after {$code}.", [
            'ac_unit_id' => $item->ac_unit_id,
            'attempt_no' => $attemptsDone + 1,
            'delay_seconds' => $delay,
            'next_retry_at' => $nextRetryAt->toIso8601String(),
            'reason' => $code,
        ]);
    }

    /**
     * Prevent replaying an older failed/expired command if the AC already has a
     * newer conflicting desired state recorded by a subsequent operation.
     */
    private function isObsoleteForAc(ExecutionItem $item, ?AcUnit $ac): bool
    {
        if (! $ac) {
            return false;
        }

        $requested = $item->requestedState();

        // Check if a newer command was issued for this AC after this item's last attempt.
        $since = $item->last_attempt_at ?? $item->created_at;
        $newerCommandExists = AcCommand::query()
            ->where('organization_id', $ac->organization_id)
            ->where('ac_unit_id', $ac->id)
            ->when($item->ac_command_id, fn ($q) => $q->where('id', '!=', $item->ac_command_id))
            ->when($since, fn ($q) => $q->where('issued_at', '>', $since))
            ->exists();

        if (! $newerCommandExists) {
            return false;
        }

        if (isset($requested['power']) && $ac->desired_power_state !== null) {
            if (strtolower((string) $ac->desired_power_state) !== strtolower((string) $requested['power'])) {
                return true;
            }
        }

        if (isset($requested['temperature_setpoint_c']) && $ac->desired_temperature_setpoint_c !== null) {
            if ((int) $ac->desired_temperature_setpoint_c !== (int) $requested['temperature_setpoint_c']) {
                return true;
            }
        }

        return false;
    }

    private function markSkippedObsolete(ExecutionRun $run, ExecutionItem $item): void
    {
        $message = 'Skipped retry because a newer desired state is already active for this AC.';

        $item->update([
            'status' => ExecutionItemStatus::Skipped,
            'next_retry_at' => null,
            'failure_code' => 'superseded_by_newer_intent',
            'failure_message' => $message,
        ]);

        $this->event($run, 'item_skipped', $item, $message, [
            'ac_unit_id' => $item->ac_unit_id,
            'reason' => 'superseded_by_newer_intent',
        ]);
    }

    private function advanceWorkflow(ExecutionRun $run, int $budget): void
    {
        $steps = $this->snapshotSteps($run);

        if ($steps->isEmpty()) {
            $this->failRun($run, 'No snapshotted workflow steps were found for this run.');

            return;
        }

        $maxSteps = max(1, (int) config('hvac.operations.max_steps_per_run', 25));
        $iterations = 0;

        while ($iterations < $maxSteps) {
            $iterations++;

            $position = (int) $run->current_step;

            if ($position === 0) {
                if (! $this->startStep($run, 1, $steps)) {
                    $this->failRun($run, 'No workflow step could be started.');

                    return;
                }

                continue;
            }

            $step = $steps->get($position);

            if (! $step) {
                $this->finishDispatch($run);

                return;
            }

            if (($step['type'] ?? 'action') === 'delay') {
                if ($run->available_at && $run->available_at->isFuture()) {
                    return;
                }

                $next = $position + 1;
                $this->event($run, 'step_completed', null, 'Delay step elapsed.', ['step' => $position]);

                if (! $steps->has($next)) {
                    $this->finishDispatch($run);

                    return;
                }

                if (! $this->startStep($run, $next, $steps)) {
                    $this->failRun($run, 'The next workflow step has no valid target.');

                    return;
                }

                continue;
            }

            if ($run->available_at && $run->available_at->isFuture()) {
                return;
            }

            $budget -= $this->dispatchPending($run, $position, max(1, $budget));

            $this->reconcileStep($run, $position);

            if (! $this->stepSatisfied($run, $position)) {
                return;
            }

            $this->event($run, 'step_completed', null, null, ['step' => $position]);

            if ($run->failurePolicy()->stopsWorkflow() && $this->stepHasBlockingFailure($run, $position)) {
                $this->failRun($run, 'A step failed and the workflow is set to stop on failure.');

                return;
            }

            $next = $position + 1;

            if (! $steps->has($next)) {
                $this->finishDispatch($run);

                return;
            }

            if (! $this->startStep($run, $next, $steps)) {
                $this->failRun($run, "Step {$next} could not be started.");

                return;
            }

            if ($budget <= 0) {
                return;
            }
        }
    }

    /**
     * Build the ordered step map exclusively from the immutable config_snapshot.
     *
     * @return SupportCollection<int, array<string, mixed>>
     */
    private function snapshotSteps(ExecutionRun $run): SupportCollection
    {
        $raw = (array) data_get($run->config_snapshot, 'workflow.steps', []);

        return collect($raw)
            ->filter(fn ($step) => is_array($step))
            ->values()
            ->mapWithKeys(function (array $step, int $index) {
                $position = (int) ($step['position'] ?? ($index + 1));

                return [$position => $step];
            });
    }

    /**
     * @param  SupportCollection<int, array<string, mixed>>  $steps
     */
    private function startStep(ExecutionRun $run, int $position, SupportCollection $steps): bool
    {
        $step = $steps->get($position);

        if (! $step) {
            return false;
        }

        $run->forceFill(['current_step' => $position])->save();

        if (($step['type'] ?? 'action') === 'delay') {
            $seconds = max(1, (int) ($step['delay_seconds'] ?? 60));
            $run->forceFill([
                'available_at' => now()->addSeconds($seconds),
            ])->save();

            $this->event($run, 'step_started', null, "Waiting {$seconds}s.", ['step' => $position, 'delay_seconds' => $seconds]);

            return true;
        }

        $actionType = $step['action_type'] ?? null;

        if (! $actionType) {
            $this->event($run, 'step_failed', null, 'The step has no action configured.', ['step' => $position]);

            return false;
        }

        $targetType = TargetType::tryFrom((string) ($step['target_type'] ?? '')) ?? TargetType::Manual;
        $targetConfig = is_array($step['target_config'] ?? null) ? $step['target_config'] : [];
        $resolution = $this->targets->resolve($run->organization, $targetType, $targetConfig);

        if ($resolution->isEmpty()) {
            $this->event($run, 'step_no_targets', null, 'No AC matched this step target.', ['step' => $position]);

            return true;
        }

        $parameters = is_array($step['parameters'] ?? null) ? $step['parameters'] : [];
        $stepId = isset($step['id']) && WorkflowStep::whereKey($step['id'])->exists() ? (int) $step['id'] : null;

        DB::transaction(function () use ($run, $stepId, $position, $actionType, $parameters, $resolution, $targetType, $targetConfig) {
            $existing = $run->items()->where('step_position', $position)->exists();

            if (! $existing) {
                foreach ($resolution->acUnits as $ac) {
                    ExecutionItem::create([
                        'organization_id' => $run->organization_id,
                        'execution_run_id' => $run->id,
                        'workflow_step_id' => $stepId,
                        'step_position' => $position,
                        'ac_unit_id' => $ac->id,
                        'action_type' => $actionType,
                        'parameters' => $parameters,
                        'target_snapshot' => [
                            'asset_code' => $ac->asset_code,
                            'name' => $ac->name,
                            'location' => $ac->locationLabel(),
                        ],
                        'status' => ExecutionItemStatus::Pending,
                    ]);
                }
            }

            $snapshot = is_array($run->target_snapshot) ? $run->target_snapshot : [];
            $snapshot['steps'][$position] = [
                'type' => $targetType->value,
                'description' => $this->targets->describe($run->organization, $targetType, $targetConfig),
                'targets' => $resolution->snapshot(),
            ];

            $run->forceFill([
                'target_snapshot' => $snapshot,
                'targets_total' => $run->items()->count(),
                'available_at' => null,
            ])->save();
        });

        $this->event($run, 'step_started', null, null, [
            'step' => $position,
            'targets' => $resolution->count(),
        ]);

        return true;
    }

    private function reconcileStep(ExecutionRun $run, int $position): void
    {
        $items = $run->items()
            ->where('step_position', $position)
            ->whereNotNull('ac_command_id')
            ->whereNotIn('status', $this->terminalValues())
            ->with(['command', 'acUnit.stateSnapshot'])
            ->get();

        foreach ($items as $item) {
            $this->reconcileItem($item);
        }
    }

    private function stepSatisfied(ExecutionRun $run, int $position): bool
    {
        $policy = $run->stepCompletion();
        $items = $run->items()->where('step_position', $position)->get();

        if ($items->isEmpty()) {
            return true;
        }

        foreach ($items as $item) {
            if (! $this->itemSatisfiesStep($item, $policy)) {
                return false;
            }
        }

        return true;
    }

    private function itemSatisfiesStep(ExecutionItem $item, StepCompletion $policy): bool
    {
        $status = $item->status;

        if (in_array($status, $this->terminalValues(), true)) {
            return true;
        }

        return match ($policy) {
            StepCompletion::Dispatched => $status !== ExecutionItemStatus::Pending,
            StepCompletion::Delivered => in_array($status, [
                ExecutionItemStatus::Delivered,
                ExecutionItemStatus::AwaitingConfirmation,
                ExecutionItemStatus::Confirmed,
            ], true),
            StepCompletion::Confirmed => $status === ExecutionItemStatus::Confirmed,
        };
    }

    private function stepHasBlockingFailure(ExecutionRun $run, int $position): bool
    {
        // Pending confirmation or offline expiration is not treated as a hard failure for stop_on_failure.
        return $run->items()
            ->where('step_position', $position)
            ->where('status', ExecutionItemStatus::Failed->value)
            ->exists();
    }

    public function refreshCounters(ExecutionRun $run): void
    {
        $counts = $run->items()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $run->forceFill([
            'count_confirmed' => (int) ($counts[ExecutionItemStatus::Confirmed->value] ?? 0),
            'count_failed' => (int) ($counts[ExecutionItemStatus::Failed->value] ?? 0),
            'count_expired' => (int) ($counts[ExecutionItemStatus::Expired->value] ?? 0),
            'count_skipped' => (int) ($counts[ExecutionItemStatus::Skipped->value] ?? 0),
            'count_cancelled' => (int) ($counts[ExecutionItemStatus::Cancelled->value] ?? 0),
            'count_pending' => (int) ($counts[ExecutionItemStatus::Pending->value] ?? 0)
                + (int) ($counts[ExecutionItemStatus::Queued->value] ?? 0),
            'count_awaiting_delivery' => (int) ($counts[ExecutionItemStatus::AwaitingDelivery->value] ?? 0),
            'count_awaiting_confirmation' => (int) ($counts[ExecutionItemStatus::AwaitingConfirmation->value] ?? 0),
            'count_delivered' => (int) ($counts[ExecutionItemStatus::Delivered->value] ?? 0),
        ])->save();
    }

    private function finalizeIfResolved(ExecutionRun $run): void
    {
        $run->refresh();

        if ($run->status === ExecutionRunStatus::Cancelled) {
            return;
        }

        $unresolved = $run->items()
            ->whereNotIn('status', $this->terminalValues())
            ->exists();

        if ($unresolved) {
            return;
        }

        if ($run->isWorkflow() && $run->current_step < $run->total_steps) {
            return;
        }

        $counts = $run->fresh();

        if (($counts->count_failed > 0 || $counts->count_expired > 0) && $counts->count_confirmed === 0) {
            $status = ExecutionRunStatus::Failed;
        } elseif ($counts->count_failed > 0 || $counts->count_expired > 0 || $counts->count_skipped > 0 || $counts->count_cancelled > 0) {
            $status = ExecutionRunStatus::PartiallyCompleted;
        } else {
            $status = ExecutionRunStatus::Completed;
        }

        $run->forceFill([
            'status' => $status,
            'dispatch_completed_at' => $run->dispatch_completed_at ?? now(),
            'completed_at' => now(),
        ])->save();

        $this->event($run, 'run_completed', null, null, [
            'confirmed' => $run->count_confirmed,
            'failed' => $run->count_failed,
            'expired' => $run->count_expired,
            'skipped' => $run->count_skipped,
        ]);

        $this->activity->record(
            $run->organization,
            null,
            \App\Enums\EventSource::System,
            'operations_run_completed',
            sprintf('%s %s: %s.', $run->isBulk() ? 'Bulk action' : 'Workflow', $run->run_uid, $run->outcomeLabel()),
            $status === ExecutionRunStatus::Completed ? 'success' : 'warning',
        );

        if ($run->count_failed > 0 || $run->count_expired > 0) {
            $this->notifications->notify(
                $run->organization,
                'operation_failure',
                NotificationSeverity::Warning,
                'Automation finished with issues',
                sprintf(
                    '%s finished: %d confirmed, %d failed, %d not delivered.',
                    $run->isBulk() ? 'Bulk action' : 'Workflow',
                    $run->count_confirmed,
                    $run->count_failed,
                    $run->count_expired,
                ),
                null,
                null,
                null,
                route('operations.runs.show', $run),
            );
        }
    }

    public function cancel(ExecutionRun $run, ?User $actor): ExecutionRun
    {
        if ($run->status->isTerminal()) {
            return $run;
        }

        DB::transaction(function () use ($run, $actor) {
            $run->items()->whereIn('status', [
                ExecutionItemStatus::Pending->value,
                ExecutionItemStatus::Queued->value,
                ExecutionItemStatus::AwaitingDelivery->value,
            ])->update([
                'status' => ExecutionItemStatus::Cancelled->value,
                'failure_code' => 'cancelled',
                'failure_message' => 'The run was cancelled before the device confirmed this target.',
                'updated_at' => now(),
            ]);

            $commandIds = $run->items()->whereNotNull('ac_command_id')->pluck('ac_command_id');

            if ($commandIds->isNotEmpty()) {
                AcCommand::whereIn('id', $commandIds)
                    ->whereIn('status', [CommandStatus::Created->value, CommandStatus::Published->value])
                    ->update([
                        'status' => CommandStatus::Expired->value,
                        'failure_code' => 'cancelled_by_operator',
                        'failure_message' => 'The run was cancelled before the device collected this command.',
                        'updated_at' => now(),
                    ]);
            }

            $run->forceFill([
                'status' => ExecutionRunStatus::Cancelled,
                'completed_at' => now(),
                'dispatch_completed_at' => $run->dispatch_completed_at ?? now(),
            ])->save();

            $this->event($run, 'run_cancelled', null, null, ['actor_id' => $actor?->id]);
        });

        $this->refreshCounters($run);

        return $run->fresh();
    }

    public function retryItem(ExecutionItem $item, ?User $actor): void
    {
        $item->loadMissing(['run', 'command', 'acUnit']);

        if (! in_array($item->status, [ExecutionItemStatus::Failed, ExecutionItemStatus::Expired], true)) {
            throw ValidationException::withMessages([
                'item' => sprintf('Only failed or expired targets can be retried (current status: %s).', $item->status->label()),
            ]);
        }

        if ($item->ac_command_id && $item->command && ! $item->command->status->isTerminal()) {
            throw ValidationException::withMessages([
                'item' => 'This target already has an in-flight command.',
            ]);
        }

        if ($this->isObsoleteForAc($item, $item->acUnit)) {
            throw ValidationException::withMessages([
                'item' => 'A newer desired state is already active on this AC. Retry was blocked to prevent replaying an obsolete command.',
            ]);
        }

        $run = $item->run;

        $item->update([
            'status' => ExecutionItemStatus::Pending,
            'ac_command_id' => null,
            'next_retry_at' => null,
            'failure_code' => null,
            'failure_message' => null,
        ]);

        $run->forceFill([
            'status' => ExecutionRunStatus::Running,
            'completed_at' => null,
        ])->save();

        $this->event($run, 'item_retry_requested', $item, 'Operator requested manual retry.', [
            'actor_id' => $actor?->id,
            'ac_unit_id' => $item->ac_unit_id,
        ]);

        $this->dispatchItem($run, $item->fresh(), 'manual_retry', $actor);
        $this->refreshCounters($run);
    }

    private function finishDispatch(ExecutionRun $run): void
    {
        if ($run->dispatch_completed_at === null) {
            $run->forceFill(['dispatch_completed_at' => now()])->save();
        }
    }

    private function failRun(ExecutionRun $run, string $reason): void
    {
        $run->forceFill([
            'status' => ExecutionRunStatus::Failed,
            'failure_reason' => mb_substr($reason, 0, 255),
            'completed_at' => now(),
        ])->save();

        $this->event($run, 'run_failed', null, $reason);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reportedPayload(?AcStateSnapshot $snapshot): ?array
    {
        if (! $snapshot) {
            return null;
        }

        return [
            'power' => $snapshot->power_state?->value,
            'temperature_setpoint_c' => $snapshot->temperature_setpoint_c,
            'observed_at' => $snapshot->observed_at?->toIso8601String(),
        ];
    }

    /**
     * Compare the requested desired state with reported truth.
     *
     * @return bool|null true = matches, false = contradicts, null = not comparable
     */
    private function reportedMatches(array $desired, ?AcStateSnapshot $snapshot): ?bool
    {
        if (! $snapshot) {
            return null;
        }

        $compared = false;

        if (isset($desired['power'])) {
            $actual = $snapshot->power_state;

            if ($actual === PowerState::KnownOn || $actual === PowerState::KnownOff) {
                $compared = true;
                $expected = strtolower((string) $desired['power']) === 'on' ? PowerState::KnownOn : PowerState::KnownOff;

                if ($actual !== $expected) {
                    return false;
                }
            }
        }

        if (isset($desired['temperature_setpoint_c']) && $snapshot->temperature_setpoint_c !== null) {
            $compared = true;

            if ((int) $desired['temperature_setpoint_c'] !== (int) $snapshot->temperature_setpoint_c) {
                return false;
            }
        }

        return $compared ? true : null;
    }

    /**
     * @return list<string>
     */
    private function terminalValues(): array
    {
        return [
            ExecutionItemStatus::Confirmed->value,
            ExecutionItemStatus::Failed->value,
            ExecutionItemStatus::Expired->value,
            ExecutionItemStatus::Skipped->value,
            ExecutionItemStatus::Cancelled->value,
        ];
    }

    private function idempotencyKey(ExecutionRun $run, ExecutionItem $item, int $attemptNo): string
    {
        return sprintf('exec-%s-s%d-i%d-a%d', $run->run_uid, $item->step_position, $item->id, $attemptNo);
    }

    private function event(ExecutionRun $run, string $type, ?ExecutionItem $item = null, ?string $message = null, array $metadata = []): ExecutionEvent
    {
        return ExecutionEvent::create([
            'organization_id' => $run->organization_id,
            'execution_run_id' => $run->id,
            'execution_item_id' => $item?->id,
            'actor_id' => $metadata['actor_id'] ?? null,
            'event_type' => $type,
            'message' => $message ? mb_substr($message, 0, 490) : null,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
