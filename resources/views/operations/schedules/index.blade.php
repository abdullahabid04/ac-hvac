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

    <div class="card overflow-hidden" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }}, runType: '{{ old('run_type', 'action') }}', targetType: '{{ old('target_type', 'group') }}', recurrence: '{{ old('recurrence', 'once') }}' }">
        <div class="card-header">
            <div>
                <h2 class="card-title">All schedules</h2>
                <p class="card-subtitle">{{ $schedules->total() }} schedule(s) · {{ $schedules->where('status', 'active')->count() }} active on this page</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm" @click="open = ! open"><x-icon name="plus" :size="13" /> New schedule</button>
        </div>

        {{-- Create form --}}
        <form method="POST" action="{{ route('operations.schedules.store') }}" class="space-y-3 border-b border-divider bg-[#f8fbfe] p-4" x-show="open" x-cloak x-transition>
            @csrf

            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <label class="label" for="schedule-name">Name</label>
                    <input id="schedule-name" type="text" name="name" value="{{ old('name') }}" class="input" required maxlength="120" placeholder="e.g. Weekday morning start">
                </div>
                <div class="md:col-span-2">
                    <label class="label" for="schedule-description">Description <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                    <input id="schedule-description" type="text" name="description" value="{{ old('description') }}" class="input" maxlength="500">
                </div>
            </div>

            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <label class="label" for="schedule-run-type">Run</label>
                    <select id="schedule-run-type" name="run_type" class="select" x-model="runType" required>
                        <option value="action">A single action</option>
                        <option value="workflow">A workflow</option>
                    </select>
                </div>
                <div x-show="runType === 'action'" x-cloak>
                    <label class="label" for="schedule-action">Action</label>
                    <select id="schedule-action" name="action_definition_id" class="select">
                        <option value="">Choose an action…</option>
                        @foreach ($actions as $action)
                            <option value="{{ $action->id }}" @selected((int) old('action_definition_id') === $action->id)>{{ $action->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="runType === 'workflow'" x-cloak>
                    <label class="label" for="schedule-workflow">Workflow</label>
                    <select id="schedule-workflow" name="workflow_id" class="select">
                        <option value="">Choose a workflow…</option>
                        @foreach ($workflows as $workflow)
                            <option value="{{ $workflow->id }}" @selected((int) old('workflow_id') === $workflow->id)>{{ $workflow->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="space-y-3 rounded-lg border border-line bg-white p-3" x-show="runType === 'action'" x-cloak>
                <div class="grid gap-3 md:grid-cols-3">
                    <div>
                        <label class="label" for="schedule-target">Target type</label>
                        <select id="schedule-target" name="target_type" class="select" x-model="targetType">
                            @foreach ($targetTypes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="targetType === 'group'" x-cloak>
                        <label class="label" for="schedule-group">Saved group</label>
                        <select id="schedule-group" name="group_id" class="select">
                            <option value="">Choose a group…</option>
                            @foreach ($groups as $group)
                                <option value="{{ $group->id }}" @selected((int) old('group_id') === $group->id)>{{ $group->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div x-show="targetType === 'manual'" x-cloak>
                    <label class="label" for="schedule-acs">Air conditioners</label>
                    <select id="schedule-acs" name="ac_unit_ids[]" multiple size="7" class="select h-auto py-1.5 text-[12px]">
                        @foreach (\App\Models\AcUnit::where('organization_id', $organization->id)->orderBy('asset_code')->get(['id', 'name', 'asset_code']) as $ac)
                            <option value="{{ $ac->id }}" @selected(in_array($ac->id, array_map('intval', (array) old('ac_unit_ids', [])), true))>{{ $ac->asset_code }} · {{ $ac->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="targetType === 'filter'" x-cloak class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label class="label" for="schedule-filter-q">Search</label>
                        <input id="schedule-filter-q" type="search" name="filters[q]" value="{{ old('filters.q') }}" class="input" placeholder="Name or asset ID">
                    </div>
                    <div>
                        <label class="label" for="schedule-filter-state">Reported state</label>
                        <select id="schedule-filter-state" name="filters[state]" class="select">
                            <option value="">Any</option>
                            <option value="on" @selected(old('filters.state') === 'on')>ON</option>
                            <option value="off" @selected(old('filters.state') === 'off')>OFF</option>
                            <option value="unknown" @selected(old('filters.state') === 'unknown')>Unknown</option>
                            <option value="stale" @selected(old('filters.state') === 'stale')>Stale</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="schedule-filter-connectivity">Connectivity</label>
                        <select id="schedule-filter-connectivity" name="filters[connectivity]" class="select">
                            <option value="">Any</option>
                            <option value="online" @selected(old('filters.connectivity') === 'online')>Online</option>
                            <option value="offline" @selected(old('filters.connectivity') === 'offline')>Offline</option>
                            <option value="unknown" @selected(old('filters.connectivity') === 'unknown')>Unknown</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="schedule-filter-status">AC status</label>
                        <select id="schedule-filter-status" name="filters[status]" class="select">
                            <option value="active" @selected(old('filters.status', 'active') === 'active')>Active only</option>
                            <option value="" @selected(old('filters.status') === '')>Any status</option>
                            <option value="inactive" @selected(old('filters.status') === 'inactive')>Inactive only</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid gap-3 md:grid-cols-4">
                <div>
                    <label class="label" for="schedule-recurrence">Repeats</label>
                    <select id="schedule-recurrence" name="recurrence" class="select" x-model="recurrence" required>
                        @foreach ($recurrences as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="recurrence === 'once'" x-cloak>
                    <label class="label" for="schedule-date">Date</label>
                    <input id="schedule-date" type="date" name="run_date" value="{{ old('run_date') }}" class="input" min="{{ now($tz)->toDateString() }}">
                </div>
                <div>
                    <label class="label" for="schedule-time">Time of day</label>
                    <input id="schedule-time" type="time" name="time_of_day" value="{{ old('time_of_day', '09:00') }}" class="input" required>
                </div>
                <div>
                    <label class="label" for="schedule-timezone">Timezone</label>
                    <select id="schedule-timezone" name="timezone" class="select" required>
                        @foreach ($timezones as $zone)
                            <option value="{{ $zone }}" @selected(old('timezone', $tz) === $zone)>{{ $zone }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="recurrence === 'weekly'" x-cloak>
                    <label class="label" for="schedule-dow">Day of week</label>
                    <select id="schedule-dow" name="day_of_week" class="select">
                        @foreach ($weekdays as $index => $day)
                            <option value="{{ $index }}" @selected((int) old('day_of_week', 1) === $index)>{{ $day }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="recurrence === 'monthly'" x-cloak>
                    <label class="label" for="schedule-dom">Day of month</label>
                    <input id="schedule-dom" type="number" name="day_of_month" value="{{ old('day_of_month', 1) }}" min="1" max="31" class="input">
                </div>
            </div>

            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <label class="label" for="schedule-misfire">If a run is missed</label>
                    <select id="schedule-misfire" name="misfire_policy" class="select" required>
                        @foreach ($misfirePolicies as $value => $label)
                            <option value="{{ $value }}" @selected(old('misfire_policy', 'run_once') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="schedule-grace">Grace window (minutes)</label>
                    <input id="schedule-grace" type="number" name="misfire_grace_minutes" value="{{ old('misfire_grace_minutes', 60) }}" min="0" max="1440" class="input" required>
                </div>
                <div>
                    <label class="label" for="schedule-overlap">If the previous run is still active</label>
                    <select id="schedule-overlap" name="overlap_policy" class="select" required>
                        <option value="skip" @selected(old('overlap_policy', 'skip') === 'skip')>Skip this occurrence</option>
                        <option value="allow" @selected(old('overlap_policy') === 'allow')>Start anyway</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2">
                <button type="button" class="btn btn-secondary" @click="open = false">Close</button>
                <button type="submit" class="btn btn-primary"><x-icon name="calendar" :size="14" /> Create schedule</button>
            </div>
        </form>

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
