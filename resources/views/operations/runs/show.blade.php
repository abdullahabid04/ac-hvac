@extends('layouts.app')

@section('page-title', $run->isBulk() ? ($run->actionDefinition?->name ?? 'Bulk action') : ($run->workflow?->name ?? 'Workflow run'))
@section('page-subtitle', ucfirst($run->run_type).' run · '.$run->run_uid)

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
        $isTerminal = $run->status->isTerminal();
        $percent = $run->progressPercent();
        $snapshot = is_array($run->config_snapshot) ? $run->config_snapshot : [];
        $actionSnapshot = is_array($snapshot['action'] ?? null) ? $snapshot['action'] : null;
        $workflowSnapshot = is_array($snapshot['workflow'] ?? null) ? $snapshot['workflow'] : null;
        $awaiting = $run->count_pending + $run->count_awaiting_delivery + $run->count_delivered + $run->count_awaiting_confirmation;
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2"
         x-data="{
             autoRefresh: {{ $isTerminal ? 'false' : 'true' }},
             init() {
                 if (this.autoRefresh) {
                     this.timer = setInterval(() => {
                         if (this.autoRefresh && !document.hidden) window.location.reload();
                     }, 10000);
                 }
             }
         }">
        <a href="{{ route('operations.runs.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> All runs</a>

        <div class="flex flex-wrap items-center gap-2">
            @if (! $isTerminal)
                <button type="button" class="btn btn-ghost btn-sm h-[34px]" @click="autoRefresh = !autoRefresh">
                    <x-icon name="refresh" :size="13" /> <span x-text="autoRefresh ? 'Live refresh: ON' : 'Live refresh: Paused'"></span>
                </button>
            @endif
            <span class="badge {{ $run->status->badgeClass() }}">{{ $run->status->label() }}</span>
            @if (! $isTerminal)
                <form method="POST" action="{{ route('operations.runs.cancel', $run) }}" onsubmit="return confirm('Cancel this run? Confirmed targets are left untouched.')">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm h-[34px]"><x-icon name="close" :size="13" /> Cancel run</button>
                </form>
            @endif
            @if ($run->schedule)
                <a href="{{ route('operations.schedules.show', $run->schedule) }}" class="btn btn-secondary btn-sm h-[34px]"><x-icon name="clock" :size="13" /> {{ $run->schedule->name }}</a>
            @endif
        </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Targets</p>
            <p class="mt-1 text-[22px] font-bold text-ink">{{ $run->targets_total }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Resolved for this run</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Confirmed</p>
            <p class="mt-1 text-[22px] font-bold text-ink">{{ $run->count_confirmed }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Device reported the change</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Awaiting device</p>
            <p class="mt-1 text-[22px] font-bold text-ink">{{ $awaiting }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Queued or not yet collected</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Failed</p>
            <p class="mt-1 text-[22px] font-bold text-ink">{{ $run->count_failed }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Rejected or errored</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Not delivered</p>
            <p class="mt-1 text-[22px] font-bold text-ink">{{ $run->count_expired }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Expired before the device saw it</p>
        </div>
    </div>

    <div class="mb-4 card card-pad">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="card-title">Progress</h2>
                <p class="card-subtitle">{{ $run->outcomeLabel() }}</p>
            </div>
            <span class="text-[13px] font-bold tabular-nums text-ink">{{ $percent }}%</span>
        </div>
        <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-divider">
            <div class="h-full rounded-full {{ $run->count_failed > 0 ? 'bg-warning' : 'bg-blue-500' }}" style="width: {{ $percent }}%"></div>
        </div>
        <p class="mt-2 text-[10.5px] text-muted">
            The run stays open while any target is still waiting for delivery or confirmation. Being offline never fails a target by itself.
        </p>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_340px]">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Targets</h2>
                        <p class="card-subtitle">{{ $items->total() }} item(s) · newest attempt details open in place</p>
                    </div>
                </div>

                @if ($items->isEmpty())
                    <x-empty-state icon="ac" title="No targets in this run" message="The run resolved no air conditioners. Check the group, filter or selection that was used." />
                @else
                    <div class="table-scroll">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>AC</th>
                                    <th>Step</th>
                                    <th>Request</th>
                                    <th>Status</th>
                                    <th>Device</th>
                                    <th>Attempts</th>
                                    <th>Updated</th>
                                    <th class="w-[80px]"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($items as $item)
                                    @php
                                        $step = $steps[$item->step_position] ?? null;
                                        $stepLabel = $step
                                            ? (($step['type'] ?? 'action') === 'delay'
                                                ? 'Wait '.($step['delay_seconds'] ?? 0).'s'
                                                : ($step['name'] ?: ($step['action_name'] ?? ($step['action_type'] ? \App\Enums\ActionType::tryFrom((string) $step['action_type'])?->label() : null) ?? 'Action')))
                                            : null;
                                        $canRetry = in_array($item->status, [\App\Enums\ExecutionItemStatus::Failed, \App\Enums\ExecutionItemStatus::Expired], true);
                                    @endphp
                                    <tr>
                                        <td>
                                            @if ($item->acUnit)
                                                <a href="{{ route('acs.show', $item->acUnit) }}" class="font-semibold text-ink hover:text-blue-700">{{ $item->acUnit->asset_code }}</a>
                                                <span class="block max-w-[200px] truncate text-[10px] text-muted">{{ $item->acUnit->name }}</span>
                                            @else
                                                <span class="text-muted">AC #{{ $item->ac_unit_id }}</span>
                                            @endif
                                        </td>
                                        <td class="text-[11px]">
                                            @if ($run->isWorkflow())
                                                <span class="font-medium text-ink">#{{ $item->step_position }}</span>
                                                <span class="block max-w-[150px] truncate text-[10px] text-muted">{{ $stepLabel ?? '—' }}</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap text-[11px] font-medium">{{ $item->requestLabel() }}</td>
                                        <td><span class="badge {{ $item->status->badgeClass() }}">{{ $item->status->label() }}</span></td>
                                        <td class="text-[10.5px]">
                                            @if ($item->device)
                                                <span class="block max-w-[130px] truncate">{{ $item->device->name ?? 'Device #'.$item->device->id }}</span>
                                                <div class="mt-0.5 flex items-center gap-1.5">
                                                    <x-connectivity-badge :status="$item->device->connectivity()" />
                                                </div>
                                                <span class="block text-muted">{{ $item->command?->status?->label() ?? 'No command' }}</span>
                                            @else
                                                <span class="text-muted">No device bound</span>
                                            @endif
                                        </td>
                                        <td class="tabular-nums text-[11px]">
                                            <span class="font-semibold">{{ $item->attempt_count }}</span>
                                            @if ($item->next_retry_at)
                                                <span class="block text-[10px] text-muted">next retry {{ $item->next_retry_at->copy()->setTimezone($tz)->format('H:i:s') }}</span>
                                            @endif
                                            @if ($item->attempts->isNotEmpty())
                                                <details class="mt-1">
                                                    <summary class="cursor-pointer text-[10px] font-semibold text-blue-700">History ({{ $item->attempts->count() }})</summary>
                                                    <ul class="mt-1 space-y-1 text-[10px] text-muted">
                                                        @foreach ($item->attempts as $attempt)
                                                            <li class="rounded border border-divider bg-surface-soft px-1.5 py-1">
                                                                <span class="font-semibold text-ink">#{{ $attempt->attempt_no }} · {{ str_replace('_', ' ', $attempt->trigger) }}</span>
                                                                <span class="block">{{ ucfirst($attempt->status) }} · {{ $attempt->started_at?->copy()->setTimezone($tz)->format('d M H:i:s') }}</span>
                                                                @if ($attempt->failure_message)
                                                                    <span class="block text-danger">{{ $attempt->failure_message }}</span>
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap text-[10.5px] text-muted">
                                            {{ $item->last_attempt_at?->copy()->setTimezone($tz)->format('d M H:i') ?? '—' }}
                                            @if ($item->confirmed_at)
                                                <span class="block text-blue-700">confirmed {{ $item->confirmed_at->copy()->setTimezone($tz)->format('H:i') }}</span>
                                            @elseif ($item->delivered_at)
                                                <span class="block">delivered {{ $item->delivered_at->copy()->setTimezone($tz)->format('H:i') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="flex flex-col items-end gap-1">
                                                @if ($canRetry)
                                                    <form method="POST" action="{{ route('operations.runs.items.retry', [$run, $item]) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-secondary btn-sm">Retry</button>
                                                    </form>
                                                @endif
                                                @if ($item->failure_code)
                                                    <span class="text-[9.5px] text-danger" title="{{ $item->failure_message }}">{{ $item->failure_code }}</span>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($items->hasPages())
                <div>{{ $items->links() }}</div>
            @endif

            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Run timeline</h2>
                        <p class="card-subtitle">Every state change is recorded with its actor or system cause</p>
                    </div>
                </div>

                @if ($events->isEmpty())
                    <p class="px-4 py-6 text-center text-[11.5px] text-muted">No events recorded for this run.</p>
                @else
                    <ul class="divide-y divide-divider">
                        @foreach ($events as $event)
                            <li class="flex items-start justify-between gap-3 px-4 py-2.5">
                                <div class="min-w-0">
                                    <p class="text-[12px] font-medium text-ink">{{ ucfirst(str_replace('_', ' ', $event->event_type)) }}</p>
                                    @if ($event->message)
                                        <p class="text-[10.5px] text-muted">{{ $event->message }}</p>
                                    @endif
                                    <p class="text-[10px] text-muted">{{ $event->actor?->name ?? 'System' }}</p>
                                </div>
                                <span class="whitespace-nowrap text-[10px] text-muted">{{ \App\Support\Format::datetime($event->created_at, $tz) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h2 class="card-title">Run details</h2>
                <dl class="mt-3 space-y-2 text-[11px]">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Type</dt>
                        <dd class="font-medium text-ink">{{ $run->isBulk() ? 'Bulk action' : 'Workflow' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Source</dt>
                        <dd class="font-medium text-ink">{{ $run->sourceLabel() }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Started by</dt>
                        <dd class="font-medium text-ink">{{ $run->creator?->name ?? 'Scheduler' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Created</dt>
                        <dd class="font-medium text-ink">{{ \App\Support\Format::datetime($run->created_at, $tz) }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Started</dt>
                        <dd class="font-medium text-ink">{{ \App\Support\Format::datetime($run->started_at, $tz) }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Completed</dt>
                        <dd class="font-medium text-ink">{{ \App\Support\Format::datetime($run->completed_at, $tz) }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Failure policy</dt>
                        <dd class="font-medium text-ink">{{ $run->failurePolicy()->label() }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Completion rule</dt>
                        <dd class="font-medium text-ink">{{ $run->stepCompletion()->label() }}</dd>
                    </div>
                </dl>

                @if ($run->failure_reason)
                    <div class="mt-3 rounded-lg border border-warning/40 bg-warning/5 p-2.5">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Stopped because</p>
                        <p class="mt-0.5 text-[11px] text-ink">{{ $run->failure_reason }}</p>
                    </div>
                @endif
            </div>

            <div class="card card-pad">
                <h2 class="card-title">Configuration snapshot</h2>
                <p class="card-subtitle">Frozen when the run started; later edits do not rewrite it.</p>
                <dl class="mt-3 space-y-2 text-[11px]">
                    @if ($actionSnapshot)
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Action</dt>
                            <dd class="text-right font-medium text-ink">{{ $actionSnapshot['name'] ?? '—' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Desired state</dt>
                            <dd class="text-right font-mono text-[10px] text-ink">
                                @foreach (($actionSnapshot['desired_state'] ?? []) as $key => $value)
                                    {{ $key }}={{ is_scalar($value) ? $value : json_encode($value) }}@if (! $loop->last), @endif
                                @endforeach
                            </dd>
                        </div>
                    @endif
                    @if ($workflowSnapshot)
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Workflow</dt>
                            <dd class="text-right font-medium text-ink">{{ $workflowSnapshot['name'] ?? '—' }} v{{ $workflowSnapshot['version'] ?? '—' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Steps</dt>
                            <dd class="font-medium text-ink">{{ $run->total_steps }}</dd>
                        </div>
                    @endif
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Target source</dt>
                        <dd class="font-medium text-ink">{{ $run->target()?->label() ?? '—' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">{{ $run->isWorkflow() ? 'Snapshot steps' : 'Snapshot targets' }}</dt>
                        <dd class="font-medium text-ink">{{ $run->isWorkflow() ? $run->total_steps : count(is_array($run->target_snapshot) ? $run->target_snapshot : []) }}</dd>
                    </div>
                </dl>

                @if ($run->isWorkflow() && $steps)
                    <div class="mt-3 border-t border-divider pt-3">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Steps</p>
                        <ol class="mt-2 space-y-1.5">
                            @foreach ($steps as $position => $step)
                                <li class="flex items-start gap-2 text-[10.5px]">
                                    <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-blue-50 text-[9px] font-bold text-blue-700">{{ $position }}</span>
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium text-ink">
                                            {{ ($step['type'] ?? 'action') === 'delay' ? 'Wait '.($step['delay_seconds'] ?? 0).'s' : ($step['name'] ?: ($step['action_name'] ?? (\App\Enums\ActionType::tryFrom((string) ($step['action_type'] ?? ''))?->label() ?? 'Action'))) }}
                                        </span>
                                        @if (($step['type'] ?? 'action') !== 'delay')
                                            <span class="block text-muted">target: {{ $step['target_type'] ?? '—' }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
