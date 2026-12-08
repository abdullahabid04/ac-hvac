@php
    /** @var \App\Models\Schedule $schedule */
    $tz = $organization->timezone ?: 'UTC';
    $weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $targetConfig = $schedule->targetConfig();
    $filters = is_array($targetConfig['filters'] ?? null) ? $targetConfig['filters'] : [];
    $selectedIds = array_map('intval', (array) ($targetConfig['ac_unit_ids'] ?? old('ac_unit_ids', [])));
@endphp

<form method="POST" action="{{ $formAction }}" class="space-y-3"
      x-data="operationsTargetPreview({
          previewUrl: '{{ route('operations.targets.preview') }}',
          runType: '{{ old('run_type', $schedule->run_type) }}',
          targetType: '{{ old('target_type', $schedule->target_type ?? 'group') }}',
          recurrence: '{{ old('recurrence', $schedule->recurrence) }}',
          groupId: '{{ old('group_id', $targetConfig['group_id'] ?? '') }}',
          selectedIds: @js($selectedIds),
          filters: @js($filters),
          buildings: @js(($buildings ?? collect())->map(fn ($b) => ['id' => $b->id, 'site_id' => $b->site_id, 'name' => $b->name])->values()),
          floors: @js(($floors ?? collect())->map(fn ($f) => ['id' => $f->id, 'building_id' => $f->building_id, 'name' => $f->name])->values()),
          spaces: @js(($spaces ?? collect())->map(fn ($s) => ['id' => $s->id, 'floor_id' => $s->floor_id, 'name' => $s->name])->values())
      })">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="grid gap-3 md:grid-cols-3">
        <div>
            <label class="label" for="schedule-name">Name</label>
            <input id="schedule-name" type="text" name="name" value="{{ old('name', $schedule->name) }}" class="input" required maxlength="120">
        </div>
        <div class="md:col-span-2">
            <label class="label" for="schedule-description">Description</label>
            <input id="schedule-description" type="text" name="description" value="{{ old('description', $schedule->description) }}" class="input" maxlength="500">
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
                    <option value="{{ $action->id }}" @selected((int) old('action_definition_id', $schedule->action_definition_id) === $action->id)>{{ $action->name }}</option>
                @endforeach
            </select>
        </div>
        <div x-show="runType === 'workflow'" x-cloak>
            <label class="label" for="schedule-workflow">Workflow</label>
            <select id="schedule-workflow" name="workflow_id" class="select">
                <option value="">Choose a workflow…</option>
                @foreach ($workflows as $workflow)
                    <option value="{{ $workflow->id }}" @selected((int) old('workflow_id', $schedule->workflow_id) === $workflow->id)>{{ $workflow->name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="space-y-3 rounded-lg border border-line bg-white p-3" x-show="runType === 'action'" x-cloak>
        <div class="grid gap-3 md:grid-cols-3">
            <div>
                <label class="label" for="schedule-target">Target type</label>
                <select id="schedule-target" name="target_type" class="select" x-model="targetType" @change="schedulePreview(0)">
                    @foreach ($targetTypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="targetType === 'group'" x-cloak>
                <label class="label" for="schedule-group">Saved group</label>
                <select id="schedule-group" name="group_id" class="select" x-model="groupId" @change="schedulePreview(0)">
                    <option value="">Choose a group…</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group->id }}" @selected((int) old('group_id', $targetConfig['group_id'] ?? 0) === $group->id)>{{ $group->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div x-show="targetType === 'manual'" x-cloak>
            <label class="label" for="schedule-acs">Air conditioners</label>
            <select id="schedule-acs" name="ac_unit_ids[]" multiple size="7" class="select h-auto py-1.5 text-[12px]" x-model="selectedIds" @change="schedulePreview(0)">
                @foreach (($acs ?? collect()) as $ac)
                    <option value="{{ $ac->id }}" @selected(in_array($ac->id, $selectedIds, true))>{{ $ac->asset_code }} · {{ $ac->name }}</option>
                @endforeach
            </select>
        </div>

        <div x-show="targetType === 'filter'" x-cloak class="grid gap-3 md:grid-cols-4">
            <div>
                <label class="label" for="schedule-filter-q">Search</label>
                <input id="schedule-filter-q" type="search" name="filters[q]" x-model="filters.q" @input="schedulePreview(250)" class="input" placeholder="Name or asset ID">
            </div>
            <div>
                <label class="label" for="schedule-filter-state">Reported state</label>
                <select id="schedule-filter-state" name="filters[state]" x-model="filters.state" @change="schedulePreview(0)" class="select">
                    <option value="">Any</option>
                    @foreach (['on' => 'ON', 'off' => 'OFF', 'unknown' => 'Unknown', 'stale' => 'Stale'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="schedule-filter-connectivity">Connectivity</label>
                <select id="schedule-filter-connectivity" name="filters[connectivity]" x-model="filters.connectivity" @change="schedulePreview(0)" class="select">
                    <option value="">Any</option>
                    @foreach (['online' => 'Online', 'offline' => 'Offline', 'unknown' => 'Unknown'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="schedule-filter-status">AC status</label>
                <select id="schedule-filter-status" name="filters[status]" x-model="filters.status" @change="schedulePreview(0)" class="select">
                    @foreach (['active' => 'Active only', '' => 'Any status', 'inactive' => 'Inactive only'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="schedule-filter-site">Site</label>
                <select id="schedule-filter-site" name="filters[site_id]" x-model="filters.site_id" @change="onSiteChange()" class="select">
                    <option value="">Any site</option>
                    @foreach (($sites ?? collect()) as $site)
                        <option value="{{ $site->id }}">{{ $site->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="schedule-filter-building">Building</label>
                <select id="schedule-filter-building" name="filters[building_id]" x-model="filters.building_id" @change="onBuildingChange()" class="select">
                    <option value="">Any building</option>
                    <template x-for="b in filteredBuildings" :key="b.id">
                        <option :value="String(b.id)" x-text="b.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="label" for="schedule-filter-floor">Floor</label>
                <select id="schedule-filter-floor" name="filters[floor_id]" x-model="filters.floor_id" @change="onFloorChange()" class="select">
                    <option value="">Any floor</option>
                    <template x-for="f in filteredFloors" :key="f.id">
                        <option :value="String(f.id)" x-text="f.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="label" for="schedule-filter-space">Space</label>
                <select id="schedule-filter-space" name="filters[space_id]" x-model="filters.space_id" @change="schedulePreview(0)" class="select">
                    <option value="">Any space</option>
                    <template x-for="s in filteredSpaces" :key="s.id">
                        <option :value="String(s.id)" x-text="s.name"></option>
                    </template>
                </select>
            </div>
        </div>

        @include('operations.partials._target-preview')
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
            <input id="schedule-date" type="date" name="run_date" value="{{ old('run_date', $schedule->run_date?->format('Y-m-d')) }}" class="input">
        </div>
        <div>
            <label class="label" for="schedule-time">Time of day</label>
            <input id="schedule-time" type="time" name="time_of_day" value="{{ old('time_of_day', $schedule->time_of_day) }}" class="input" required>
        </div>
        <div>
            <label class="label" for="schedule-timezone">Timezone</label>
            <select id="schedule-timezone" name="timezone" class="select" required>
                @foreach ($timezones as $zone)
                    <option value="{{ $zone }}" @selected(old('timezone', $schedule->timezone) === $zone)>{{ $zone }}</option>
                @endforeach
            </select>
        </div>
        <div x-show="recurrence === 'weekly'" x-cloak>
            <label class="label" for="schedule-dow">Day of week</label>
            <select id="schedule-dow" name="day_of_week" class="select">
                @foreach ($weekdays as $index => $day)
                    <option value="{{ $index }}" @selected((int) old('day_of_week', $schedule->day_of_week ?? 1) === $index)>{{ $day }}</option>
                @endforeach
            </select>
        </div>
        <div x-show="recurrence === 'monthly'" x-cloak>
            <label class="label" for="schedule-dom">Day of month</label>
            <input id="schedule-dom" type="number" name="day_of_month" value="{{ old('day_of_month', $schedule->day_of_month ?? 1) }}" min="1" max="31" class="input">
        </div>
    </div>

    <div class="grid gap-3 md:grid-cols-3">
        <div>
            <label class="label" for="schedule-misfire">If a run is missed</label>
            <select id="schedule-misfire" name="misfire_policy" class="select" required>
                @foreach ($misfirePolicies as $value => $label)
                    <option value="{{ $value }}" @selected(old('misfire_policy', $schedule->misfire_policy) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="schedule-grace">Grace window (minutes)</label>
            <input id="schedule-grace" type="number" name="misfire_grace_minutes" value="{{ old('misfire_grace_minutes', $schedule->misfire_grace_minutes) }}" min="0" max="1440" class="input" required>
        </div>
        <div>
            <label class="label" for="schedule-overlap">If the previous run is still active</label>
            <select id="schedule-overlap" name="overlap_policy" class="select" required>
                <option value="skip" @selected(old('overlap_policy', $schedule->overlap_policy) === 'skip')>Skip this occurrence</option>
                <option value="allow" @selected(old('overlap_policy', $schedule->overlap_policy) === 'allow')>Start anyway</option>
            </select>
        </div>
    </div>

    <button type="submit" class="btn btn-primary w-full">{{ $submitLabel }}</button>
</form>
