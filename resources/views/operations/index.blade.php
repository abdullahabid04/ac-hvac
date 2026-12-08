@extends('layouts.app')

@section('page-title', 'Operations & Automation')
@section('page-subtitle', 'Bulk control, workflows and schedules — every request is validated against the AC capability profile before dispatch')

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
        $runName = fn ($run) => $run->isBulk()
            ? ($run->actionDefinition?->name ?? 'Bulk action')
            : ($run->workflow?->name ?? 'Workflow');
    @endphp

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <a href="{{ route('operations.runs.index', ['status' => 'running']) }}" class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Active runs</p>
            <p class="mt-1 text-[24px] font-bold text-ink">{{ $activeRuns }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Pending or dispatching now</p>
        </a>
        <a href="{{ route('operations.runs.index') }}" class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Awaiting device</p>
            <p class="mt-1 text-[24px] font-bold text-ink">{{ $awaitingDelivery }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Requests queued but not yet collected</p>
        </a>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Completed (7 days)</p>
            <p class="mt-1 text-[24px] font-bold text-ink">{{ $completed7d }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Fully resolved runs</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Needs attention (7 days)</p>
            <p class="mt-1 text-[24px] font-bold text-ink">{{ $failed7d }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Failed or partially completed</p>
        </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <a href="{{ route('operations.groups.index') }}" class="nav-card">
            <span class="icon-tile bg-blue-50 text-blue-600"><x-icon name="building" :size="17" /></span>
            <span class="flex-1">
                <span class="block text-[12px] font-semibold text-ink">AC groups</span>
                <span class="block text-[10px] text-muted">{{ $groupCount }} saved group(s)</span>
            </span>
            <x-icon name="chevron-right" :size="15" class="text-muted" />
        </a>
        <a href="{{ route('operations.actions.index') }}" class="nav-card">
            <span class="icon-tile bg-blue-50 text-blue-600"><x-icon name="command" :size="17" /></span>
            <span class="flex-1">
                <span class="block text-[12px] font-semibold text-ink">Action catalogue</span>
                <span class="block text-[10px] text-muted">{{ $actionCount }} reusable action(s)</span>
            </span>
            <x-icon name="chevron-right" :size="15" class="text-muted" />
        </a>
        <a href="{{ route('operations.workflows.index') }}" class="nav-card">
            <span class="icon-tile bg-blue-50 text-blue-600"><x-icon name="sparkles" :size="17" /></span>
            <span class="flex-1">
                <span class="block text-[12px] font-semibold text-ink">Workflows</span>
                <span class="block text-[10px] text-muted">{{ $workflowCount }} active workflow(s)</span>
            </span>
            <x-icon name="chevron-right" :size="15" class="text-muted" />
        </a>
        <a href="{{ route('operations.schedules.index') }}" class="nav-card">
            <span class="icon-tile bg-blue-50 text-blue-600"><x-icon name="clock" :size="17" /></span>
            <span class="flex-1">
                <span class="block text-[12px] font-semibold text-ink">Schedules</span>
                <span class="block text-[10px] text-muted">{{ $scheduleCount }} active schedule(s)</span>
            </span>
            <x-icon name="chevron-right" :size="15" class="text-muted" />
        </a>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1.4fr_0.6fr]">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Recent runs</h2>
                    <p class="card-subtitle">Server acceptance, device delivery and physical confirmation are tracked separately</p>
                </div>
                <a href="{{ route('operations.runs.index') }}" class="btn btn-secondary btn-sm">View all</a>
            </div>

            @if ($recentRuns->isEmpty())
                <div class="empty-state">
                    <span class="empty-icon"><x-icon name="command" :size="18" /></span>
                    <p class="text-[12.5px] font-semibold text-ink">No operations yet</p>
                    <p class="mt-1 text-[11px] text-muted">Start with a bulk action from the AC inventory, or create a workflow.</p>
                    <a href="{{ route('operations.bulk.create') }}" class="btn btn-primary btn-sm mt-3"><x-icon name="sparkles" :size="13" /> Start bulk action</a>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Run</th>
                                <th>Source</th>
                                <th>Targets</th>
                                <th>Outcome</th>
                                <th>Status</th>
                                <th>Started</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentRuns as $run)
                                <tr>
                                    <td>
                                        <a href="{{ route('operations.runs.show', $run) }}" class="font-semibold text-blue-700 hover:underline">{{ $runName($run) }}</a>
                                        <span class="block text-[10px] text-muted">{{ $run->run_uid }}</span>
                                    </td>
                                    <td><span class="badge badge-unknown">{{ $run->sourceLabel() }}</span></td>
                                    <td class="tabular-nums">{{ $run->targets_total }}</td>
                                    <td class="text-[11px] text-muted">{{ $run->outcomeLabel() }}</td>
                                    <td><span class="badge {{ $run->status->badgeClass() }}">{{ $run->status->label() }}</span></td>
                                    <td class="whitespace-nowrap text-[11px] text-muted">{{ $run->created_at?->copy()->setTimezone($tz)->format('d M H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Next scheduled runs</h2>
                    <p class="card-subtitle">Times shown in {{ $tz }}</p>
                </div>
            </div>

            @if ($nextSchedules->isEmpty())
                <div class="empty-state">
                    <p class="text-[12px] font-semibold text-ink">Nothing scheduled</p>
                    <a href="{{ route('operations.schedules.index') }}" class="btn btn-secondary btn-sm mt-3">Create a schedule</a>
                </div>
            @else
                <ul class="divide-y divide-divider">
                    @foreach ($nextSchedules as $schedule)
                        <li class="flex items-start justify-between gap-2 px-4 py-3">
                            <div class="min-w-0">
                                <a href="{{ route('operations.schedules.show', $schedule) }}" class="block truncate text-[12px] font-semibold text-ink hover:text-blue-700">{{ $schedule->name }}</a>
                                <p class="text-[10px] text-muted">{{ $schedule->recurrence()->label() }} · {{ $schedule->time_of_day }}</p>
                            </div>
                            <span class="whitespace-nowrap text-[10.5px] font-semibold text-blue-700">
                                {{ $schedule->next_run_at?->copy()->setTimezone($schedule->timezone ?: $tz)->format('d M H:i') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
@endsection
