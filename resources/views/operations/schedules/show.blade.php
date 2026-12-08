@extends('layouts.app')

@section('page-title', $schedule->name)
@section('page-subtitle', ($schedule->isActionSchedule() ? 'Action schedule' : 'Workflow schedule').' · '.$schedule->recurrence()->label().' at '.$schedule->time_of_day.' '.$schedule->timezone)

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
        $targetConfig = $schedule->targetConfig();
        $occurrenceBadge = fn ($status) => match ($status) {
            'dispatched' => 'badge-online',
            'failed' => 'badge-danger',
            'missed', 'skipped_overlap' => 'badge-warning',
            default => 'badge-info',
        };
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.schedules.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> All schedules</a>

        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('operations.schedules.run', $schedule) }}">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm h-[34px]"><x-icon name="sparkles" :size="13" /> Run now</button>
            </form>
            <form method="POST" action="{{ route('operations.schedules.status', $schedule) }}">
                @csrf
                <input type="hidden" name="status" value="{{ $schedule->isActive() ? \App\Models\Schedule::STATUS_DISABLED : \App\Models\Schedule::STATUS_ACTIVE }}">
                <button type="submit" class="btn btn-secondary btn-sm h-[34px]">
                    <x-icon name="power" :size="13" /> {{ $schedule->isActive() ? 'Disable' : 'Enable' }}
                </button>
            </form>
            <form method="POST" action="{{ route('operations.schedules.destroy', $schedule) }}" onsubmit="return confirm('Delete this schedule? Runs already started are not affected.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm h-[34px]"><x-icon name="trash" :size="13" /> Delete</button>
            </form>
        </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Next run</p>
            <p class="mt-1 text-[15px] font-bold text-ink">
                {{ $schedule->next_run_at?->copy()->setTimezone($schedule->timezone ?: $tz)->format('d M Y H:i') ?? '—' }}
            </p>
            <p class="mt-0.5 text-[10.5px] text-muted">{{ $schedule->next_run_at?->diffForHumans() ?? 'No further occurrence' }}</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Last run</p>
            <p class="mt-1 text-[15px] font-bold text-ink">{{ $schedule->last_run_at?->copy()->setTimezone($tz)->format('d M Y H:i') ?? '—' }}</p>
            <p class="mt-0.5 text-[10.5px] text-muted">{{ $schedule->last_dispatched_at?->diffForHumans() ?? 'Never dispatched' }}</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Status</p>
            <p class="mt-1"><span class="badge {{ $schedule->isActive() ? 'badge-online' : 'badge-unknown' }}">{{ $schedule->statusLabel() }}</span></p>
            <p class="mt-1.5 text-[10.5px] text-muted">Missed runs: {{ $schedule->misfirePolicy()->label() }}</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Targets</p>
            <p class="mt-1 text-[13px] font-semibold text-ink">
                @if ($schedule->isActionSchedule())
                    {{ $schedule->target()?->label() ?? '—' }}
                @else
                    Workflow steps resolve their own targets
                @endif
            </p>
            <p class="mt-0.5 text-[10.5px] text-muted">
                @if ($schedule->isActionSchedule() && $schedule->target() === \App\Enums\TargetType::Group)
                    {{ \App\Models\AcGroup::find($targetConfig['group_id'] ?? 0)?->name ?? 'Group removed' }}
                @elseif ($schedule->isActionSchedule() && $schedule->target() === \App\Enums\TargetType::Manual)
                    {{ count($targetConfig['ac_unit_ids'] ?? []) }} manually selected AC(s)
                @elseif ($schedule->isActionSchedule())
                    Re-resolved from filters on every run
                @endif
            </p>
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_380px]">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Occurrences</h2>
                        <p class="card-subtitle">One row per scheduled instant; the unique key prevents duplicate runs</p>
                    </div>
                </div>

                @if ($occurrences->isEmpty())
                    <x-empty-state icon="calendar" title="No occurrences yet" message="The first occurrence is created when the scheduler reaches the next run time." />
                @else
                    <div class="table-scroll">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Scheduled for</th>
                                    <th>Status</th>
                                    <th>Run</th>
                                    <th>Note</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($occurrences as $occurrence)
                                    <tr>
                                        <td class="whitespace-nowrap text-[11px]">{{ $occurrence->scheduled_for?->copy()->setTimezone($schedule->timezone ?: $tz)->format('d M Y H:i') }}</td>
                                        <td><span class="badge {{ $occurrenceBadge($occurrence->status) }}">{{ ucfirst(str_replace('_', ' ', $occurrence->status)) }}</span></td>
                                        <td class="text-[11px]">
                                            @if ($occurrence->run)
                                                <a href="{{ route('operations.runs.show', $occurrence->run) }}" class="font-semibold text-blue-700 hover:underline">{{ $occurrence->run->run_uid }}</a>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="max-w-[280px] truncate text-[10.5px] text-muted">{{ $occurrence->note ?? '—' }}</td>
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
                        <h2 class="card-title">Runs from this schedule</h2>
                        <p class="card-subtitle">Manual “Run now” entries are listed here too</p>
                    </div>
                </div>

                @if ($runs->isEmpty())
                    <p class="px-4 py-6 text-center text-[11.5px] text-muted">No run has been started from this schedule yet.</p>
                @else
                    <div class="table-scroll">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Run</th>
                                    <th>Outcome</th>
                                    <th>Status</th>
                                    <th>Started</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($runs as $run)
                                    <tr>
                                        <td><a href="{{ route('operations.runs.show', $run) }}" class="font-semibold text-blue-700 hover:underline">{{ $run->run_uid }}</a></td>
                                        <td class="text-[11px]">{{ $run->outcomeLabel() }}</td>
                                        <td><span class="badge {{ $run->status->badgeClass() }}">{{ $run->status->label() }}</span></td>
                                        <td class="whitespace-nowrap text-[11px] text-muted">{{ $run->created_at?->copy()->setTimezone($tz)->format('d M H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($occurrences->hasPages())
                <div>{{ $occurrences->links() }}</div>
            @endif
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h2 class="card-title">Schedule settings</h2>
                <p class="card-subtitle">Timing changes recalculate the next run immediately.</p>
                <div class="mt-3">
                    @include('operations.schedules._form', [
                        'formAction' => route('operations.schedules.update', $schedule),
                        'method' => 'PUT',
                        'submitLabel' => 'Save schedule',
                    ])
                </div>
            </div>

            <p class="text-[9.5px] leading-relaxed text-muted">
                The scheduler runs from cron every minute. A run that starts late is recorded with its lateness, and the misfire policy decides whether it runs or is skipped.
            </p>
        </div>
    </div>
@endsection
