@extends('layouts.app')

@section('page-title', 'Execution runs')
@section('page-subtitle', 'Server acceptance, device delivery and physical confirmation, tracked separately for every target')

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
        $runName = fn ($run) => $run->isBulk()
            ? ($run->actionDefinition?->name ?? 'Bulk action')
            : ($run->workflow?->name ?? 'Workflow');
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> Operations</a>
        <a href="{{ route('operations.bulk.create') }}" class="btn btn-primary btn-sm h-[34px]"><x-icon name="sparkles" :size="13" /> Start bulk action</a>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Active runs</p>
            <p class="mt-1 text-[22px] font-bold text-ink">{{ $activeCount }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Pending or still dispatching</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Awaiting device</p>
            <p class="mt-1 text-[22px] font-bold text-ink">{{ $awaitingDelivery }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">Queued or awaiting delivery</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Runs on this page</p>
            <p class="mt-1 text-[22px] font-bold text-ink">{{ $runs->count() }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">of {{ $runs->total() }} matching</p>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="card-header">
            <div>
                <h2 class="card-title">All runs</h2>
                <p class="card-subtitle">Filters apply to the run list only; they never change stored results</p>
            </div>
            <form method="GET" action="{{ route('operations.runs.index') }}" class="flex flex-wrap items-center gap-2">
                <select name="status" class="select h-[34px] w-[150px] text-[12px]">
                    <option value="">Any status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="type" class="select h-[34px] w-[130px] text-[12px]">
                    <option value="">Any type</option>
                    <option value="bulk" @selected($typeFilter === 'bulk')>Bulk</option>
                    <option value="workflow" @selected($typeFilter === 'workflow')>Workflow</option>
                </select>
                <select name="source" class="select h-[34px] w-[130px] text-[12px]">
                    <option value="">Any source</option>
                    <option value="manual" @selected($sourceFilter === 'manual')>Manual</option>
                    <option value="schedule" @selected($sourceFilter === 'schedule')>Schedule</option>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm h-[34px]">Filter</button>
                @if ($statusFilter !== '' || $typeFilter !== '' || $sourceFilter !== '')
                    <a href="{{ route('operations.runs.index') }}" class="btn btn-ghost btn-sm h-[34px]">Reset</a>
                @endif
            </form>
        </div>

        @if ($runs->isEmpty())
            <x-empty-state icon="command" title="No runs match" message="Start a bulk action or adjust the filters above. Runs are created for every bulk action, workflow execution and scheduled occurrence.">
                <a href="{{ route('operations.bulk.create') }}" class="btn btn-primary btn-sm mt-1"><x-icon name="sparkles" :size="13" /> Start bulk action</a>
            </x-empty-state>
        @else
            <div class="table-scroll">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Run</th>
                            <th>Type</th>
                            <th>Source</th>
                            <th>Targets</th>
                            <th>Progress</th>
                            <th>Outcome</th>
                            <th>Status</th>
                            <th>Started</th>
                            <th class="w-[80px]"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($runs as $run)
                            @php $percent = $run->progressPercent(); @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('operations.runs.show', $run) }}" class="font-semibold text-blue-700 hover:underline">{{ $runName($run) }}</a>
                                    <span class="block text-[10px] text-muted">{{ $run->run_uid }}</span>
                                </td>
                                <td><span class="badge badge-unknown">{{ $run->isBulk() ? 'Bulk' : 'Workflow' }}</span></td>
                                <td class="text-[11px]">
                                    {{ $run->sourceLabel() }}
                                    @if ($run->schedule)
                                        <span class="block max-w-[140px] truncate text-[10px] text-muted">{{ $run->schedule->name }}</span>
                                    @endif
                                </td>
                                <td class="tabular-nums">{{ $run->targets_total }}</td>
                                <td class="min-w-[110px]">
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-[60px] overflow-hidden rounded-full bg-divider">
                                            <div class="h-full rounded-full bg-blue-500" style="width: {{ $percent }}%"></div>
                                        </div>
                                        <span class="text-[10.5px] tabular-nums text-muted">{{ $percent }}%</span>
                                    </div>
                                </td>
                                <td class="max-w-[200px] truncate text-[11px] text-muted">{{ $run->outcomeLabel() }}</td>
                                <td><span class="badge {{ $run->status->badgeClass() }}">{{ $run->status->label() }}</span></td>
                                <td class="whitespace-nowrap text-[11px] text-muted">{{ $run->created_at?->copy()->setTimezone($tz)->format('d M Y H:i') }}</td>
                                <td>
                                    <a href="{{ route('operations.runs.show', $run) }}" class="btn btn-ghost btn-sm">Open <x-icon name="chevron-right" :size="12" /></a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($runs->hasPages())
        <div class="mt-4">{{ $runs->links() }}</div>
    @endif
@endsection
