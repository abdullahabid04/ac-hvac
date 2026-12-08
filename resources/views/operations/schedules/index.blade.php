@extends('layouts.app')

@section('page-title', 'Schedules')
@section('page-subtitle', 'Timezone-aware recurring runs, executed by the Laravel scheduler from cron')

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
        $weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> Operations</a>
        <p class="text-[10.5px] text-muted">Scheduler tick: every minute · times stored in UTC, shown in the schedule timezone</p>
    </div>

    <div class="card overflow-hidden" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }} }">
        <div class="card-header">
            <div>
                <h2 class="card-title">All schedules</h2>
                <p class="card-subtitle">{{ $schedules->total() }} schedule(s) · {{ $schedules->where('status', 'active')->count() }} active on this page</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm" @click="open = ! open"><x-icon name="plus" :size="13" /> New schedule</button>
        </div>

        {{-- Create form (reuses shared _form partial with cascading location filters & live target preview) --}}
        <div class="border-b border-divider bg-[#f8fbfe] p-4" x-show="open" x-cloak x-transition>
            @include('operations.schedules._form', [
                'schedule' => new \App\Models\Schedule([
                    'run_type' => 'action',
                    'target_type' => 'group',
                    'recurrence' => 'once',
                    'time_of_day' => '09:00',
                    'timezone' => $tz,
                    'misfire_policy' => 'run_once',
                    'misfire_grace_minutes' => 60,
                    'overlap_policy' => 'skip',
                ]),
                'formAction' => route('operations.schedules.store'),
                'method' => 'POST',
                'submitLabel' => 'Create schedule',
            ])
        </div>

        @if ($schedules->isEmpty())
            <x-empty-state icon="clock" title="No schedules yet" message="Schedule a bulk action or a workflow to run at a specific time, daily, weekly or monthly.">
                <button type="button" class="btn btn-primary btn-sm" @click="open = true"><x-icon name="plus" :size="13" /> Create the first schedule</button>
            </x-empty-state>
        @else
            <div class="table-scroll">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Schedule</th>
                            <th>Runs</th>
                            <th>Repeats</th>
                            <th>Next run</th>
                            <th>Status</th>
                            <th class="w-[90px]"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($schedules as $schedule)
                            <tr>
                                <td>
                                    <a href="{{ route('operations.schedules.show', $schedule) }}" class="font-semibold text-ink hover:text-blue-700">{{ $schedule->name }}</a>
                                    <span class="block text-[10px] text-muted">{{ $schedule->isActionSchedule() ? ($schedule->actionDefinition?->name ?? 'Action') : ($schedule->workflow?->name ?? 'Workflow') }}</span>
                                </td>
                                <td class="text-[11px]">
                                    @if ($schedule->isActionSchedule())
                                        Action · {{ $schedule->target()?->label() ?? '—' }}
                                    @else
                                        Workflow
                                    @endif
                                </td>
                                <td class="text-[11px]">
                                    {{ $schedule->recurrence()->label() }}
                                    <span class="block text-[10px] text-muted">{{ $schedule->time_of_day }} {{ $schedule->timezone }}</span>
                                </td>
                                <td class="whitespace-nowrap text-[11px]">
                                    @if ($schedule->next_run_at)
                                        <span class="font-medium text-ink">{{ $schedule->next_run_at->copy()->setTimezone($schedule->timezone ?: $tz)->format('d M Y H:i') }}</span>
                                        <span class="block text-[10px] text-muted">{{ $schedule->next_run_at->diffForHumans() }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $schedule->isActive() ? 'badge-online' : 'badge-unknown' }}">{{ $schedule->statusLabel() }}</span>
                                </td>
                                <td>
                                    <a href="{{ route('operations.schedules.show', $schedule) }}" class="btn btn-ghost btn-sm">Open <x-icon name="chevron-right" :size="12" /></a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($schedules->hasPages())
        <div class="mt-4">{{ $schedules->links() }}</div>
    @endif

    <p class="mt-3 text-[9.5px] leading-relaxed text-muted">
        Idempotency is enforced in the database: each occurrence key can create at most one run, even if cron fires twice. A missed run is recorded as an occurrence; it is never silently dropped.
    </p>
@endsection
