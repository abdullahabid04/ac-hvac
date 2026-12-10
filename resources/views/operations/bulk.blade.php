@extends('layouts.app')

@section('page-title', 'Bulk action')
@section('page-subtitle', 'Send one desired-state action to a group, a filter result or a manual selection')

@section('content')
    @php
        $initialTarget = old('target_type', request('target_type', 'filter'));
        $initialGroup = (int) old('group_id', request('group_id', 0));
        $actionItems = $actions->map(function ($action) {
            $setpoint = $action->parameters()['temperature_setpoint_c'] ?? null;

            return [
                'id' => $action->id,
                'name' => $action->name,
                'description' => $action->description,
                'action_type' => $action->action_type,
                'type_label' => $action->type()->label(),
                'temperature_setpoint_c' => $setpoint,
                'label' => $action->name.' · '.$action->type()->label().($setpoint !== null ? " ({$setpoint}°C)" : ''),
            ];
        })->values()->all();
        $resolvedInitialActionId = ($initialActionId ?? 0) > 0
            ? (int) $initialActionId
            : (int) ($actions->first()?->id ?? 0);
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> Operations</a>
    </div>

    <div x-data="operationsTargetPreview({
            previewUrl: '{{ route('operations.targets.preview') }}',
            actionStoreUrl: '{{ route('operations.actions.store') }}',
            targetType: '{{ $initialTarget }}',
            actions: @js($actionItems),
            selectedActionId: '{{ $resolvedInitialActionId ?: '' }}',
            groupId: '{{ $initialGroup ?: '' }}',
            selectedIds: @js($selectedIds),
            filters: @js($filters),
            buildings: @js($buildings->map(fn ($b) => ['id' => $b->id, 'site_id' => $b->site_id, 'name' => $b->name])->values()),
            floors: @js($floors->map(fn ($f) => ['id' => $f->id, 'building_id' => $f->building_id, 'name' => $f->name])->values()),
            spaces: @js($spaces->map(fn ($s) => ['id' => $s->id, 'floor_id' => $s->floor_id, 'name' => $s->name])->values())
        })">

        <form method="POST" action="{{ route('operations.bulk.store') }}" class="grid gap-4 xl:grid-cols-[1fr_360px]">
            @csrf

            {{-- Left column: Targets & Live Target Preview --}}
            <div class="space-y-4">
                <div class="card overflow-hidden">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">Targets</h2>
                            <p class="card-subtitle">Dynamic targets are resolved again when the run starts; manual selections are validated as chosen</p>
                        </div>
                    </div>

                    <div class="space-y-3 p-4">
                        <div>
                            <label class="label" for="bulk-target-type">Target source</label>
                            <select id="bulk-target-type" name="target_type" class="select" x-model="targetType" @change="schedulePreview(0)" required>
                                @foreach ($targetTypes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Saved group --}}
                        <div x-show="targetType === 'group'" x-cloak>
                            <label class="label" for="bulk-group">Saved group</label>
                            <select id="bulk-group" name="group_id" class="select" x-model="groupId" @change="schedulePreview(0)">
                                <option value="">Choose a group…</option>
                                @foreach ($groups as $group)
                                    <option value="{{ $group->id }}" @selected($initialGroup === $group->id)>
                                        {{ $group->name }} · {{ $group->members_count }} member(s)
                                    </option>
                                @endforeach
                            </select>
                            @if ($groups->isEmpty())
                                <p class="mt-1 text-[10px] text-muted">No active group yet. <a href="{{ route('operations.groups.index') }}" class="font-semibold text-blue-700">Create one</a>.</p>
                            @endif
                        </div>

                        {{-- Manual selection --}}
                        <div x-show="targetType === 'manual'" x-cloak>
                            <label class="label" for="bulk-acs">Air conditioners</label>
                            <select id="bulk-acs" name="ac_unit_ids[]" multiple size="10" class="select h-auto py-1.5 text-[12px]" x-model="selectedIds" @change="schedulePreview(0)">
                                @foreach ($acs as $ac)
                                    <option value="{{ $ac->id }}" @selected(in_array($ac->id, $selectedIds, true))>
                                        {{ $ac->asset_code }} · {{ $ac->name }}{{ $ac->status !== 'active' ? ' ('.$ac->status.')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[10px] text-muted">Only the ACs you pick are targeted. Nothing is auto-expanded from the list.</p>
                        </div>

                        {{-- Filter --}}
                        <div x-show="targetType === 'filter'" x-cloak class="space-y-3">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label" for="bulk-filter-q">Search</label>
                                    <input id="bulk-filter-q" type="search" name="filters[q]" x-model="filters.q" @input="schedulePreview(250)" class="input" placeholder="Name or asset ID">
                                </div>
                                <div>
                                    <label class="label" for="bulk-filter-status">AC status</label>
                                    <select id="bulk-filter-status" name="filters[status]" x-model="filters.status" @change="schedulePreview(0)" class="select">
                                        <option value="active">Active only</option>
                                        <option value="">Any status</option>
                                        <option value="inactive">Inactive only</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="label" for="bulk-filter-state">Reported state</label>
                                    <select id="bulk-filter-state" name="filters[state]" x-model="filters.state" @change="schedulePreview(0)" class="select">
                                        <option value="">Any</option>
                                        @foreach (['on' => 'ON', 'off' => 'OFF', 'unknown' => 'Unknown', 'stale' => 'Stale'] as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="label" for="bulk-filter-connectivity">Connectivity</label>
                                    <select id="bulk-filter-connectivity" name="filters[connectivity]" x-model="filters.connectivity" @change="schedulePreview(0)" class="select">
                                        <option value="">Any</option>
                                        @foreach (['online' => 'Online', 'offline' => 'Offline', 'unknown' => 'Unknown'] as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="label" for="bulk-filter-site">Site</label>
                                    <select id="bulk-filter-site" name="filters[site_id]" x-model="filters.site_id" @change="onSiteChange()" class="select">
                                        <option value="">Any site</option>
                                        @foreach ($sites as $site)
                                            <option value="{{ $site->id }}">{{ $site->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="label" for="bulk-filter-building">Building</label>
                                    <select id="bulk-filter-building" name="filters[building_id]" x-model="filters.building_id" @change="onBuildingChange()" class="select">
                                        <option value="">Any building</option>
                                        <template x-for="b in filteredBuildings" :key="b.id">
                                            <option :value="String(b.id)" x-text="b.name"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="label" for="bulk-filter-floor">Floor</label>
                                    <select id="bulk-filter-floor" name="filters[floor_id]" x-model="filters.floor_id" @change="onFloorChange()" class="select">
                                        <option value="">Any floor</option>
                                        <template x-for="f in filteredFloors" :key="f.id">
                                            <option :value="String(f.id)" x-text="f.name"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="label" for="bulk-filter-space">Space</label>
                                    <select id="bulk-filter-space" name="filters[space_id]" x-model="filters.space_id" @change="schedulePreview(0)" class="select">
                                        <option value="">Any space</option>
                                        <template x-for="s in filteredSpaces" :key="s.id">
                                            <option :value="String(s.id)" x-text="s.name"></option>
                                        </template>
                                    </select>
                                </div>
                            </div>
                        </div>

                        @include('operations.partials._target-preview')
                    </div>
                </div>
            </div>

            {{-- Right column: Action Selection (above), Before You Start / Submit, Quick Links --}}
            <div class="space-y-4">
                <div class="card overflow-hidden">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">Action</h2>
                            <p class="card-subtitle">Select or create the desired-state action</p>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" @click="openCreateAction()">
                            <x-icon name="plus" :size="12" /> Create action
                        </button>
                    </div>

                    <div class="space-y-3 p-4">
                        <template x-if="actions.length === 0">
                            <div class="rounded-lg border border-warning/40 bg-warning/5 p-3">
                                <p class="text-[12px] font-semibold text-ink">No actions available</p>
                                <p class="mt-1 text-[11px] text-muted">Create an action such as Turn ON, Turn OFF or Set 22°C to start a bulk run.</p>
                                <button type="button" class="btn btn-primary btn-sm mt-2.5" @click="openCreateAction()">
                                    <x-icon name="plus" :size="12" /> Create action
                                </button>
                            </div>
                        </template>

                        <template x-if="actions.length > 0">
                            <div class="space-y-2.5">
                                <div>
                                    <label class="label" for="action-definition">Selected action</label>
                                    <select id="action-definition" name="action_definition_id" class="select" x-model="selectedActionId" required>
                                        <option value="">Choose an action…</option>
                                        <template x-for="action in actions" :key="action.id">
                                            <option :value="String(action.id)" x-text="action.label"></option>
                                        </template>
                                    </select>
                                </div>

                                <template x-if="selectedAction">
                                    <div class="rounded-lg border border-line bg-surface-soft/70 px-3 py-2 text-[11px]">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-ink" x-text="selectedAction.name"></span>
                                            <span class="badge"
                                                  :class="selectedAction.action_type === 'turn_on' ? 'badge-online' : (selectedAction.action_type === 'turn_off' ? 'badge-unknown' : 'badge-info')"
                                                  x-text="selectedAction.type_label + (selectedAction.temperature_setpoint_c !== null ? ' · ' + selectedAction.temperature_setpoint_c + '°C' : '')"></span>
                                        </div>
                                        <p class="mt-1 text-[10.5px] text-muted" x-show="selectedAction.description" x-text="selectedAction.description"></p>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <p class="text-[10px] leading-relaxed text-muted">
                            Each AC’s capability profile validates the request at dispatch time. Offline ACs remain queued until they reconnect.
                        </p>
                    </div>
                </div>

                <div class="card card-pad">
                    <h2 class="card-title">Before you start</h2>
                    <ul class="mt-3 space-y-2 text-[11px] leading-relaxed text-muted">
                        <li class="flex gap-2"><x-icon name="check" :size="13" class="mt-0.5 shrink-0 text-blue-600" /> The run keeps an immutable snapshot of every target it resolves.</li>
                        <li class="flex gap-2"><x-icon name="check" :size="13" class="mt-0.5 shrink-0 text-blue-600" /> The latest desired power always wins; obsolete conflicting ON/OFF commands are superseded, never replayed.</li>
                        <li class="flex gap-2"><x-icon name="check" :size="13" class="mt-0.5 shrink-0 text-blue-600" /> Devices are contacted in bounded batches, so one large run cannot overload the server.</li>
                        <li class="flex gap-2"><x-icon name="check" :size="13" class="mt-0.5 shrink-0 text-blue-600" /> A target stays queued until the device reports back; being offline is not a failure.</li>
                    </ul>

                    <button type="submit" class="btn btn-primary mt-4 w-full" :disabled="!canStartBulk">
                        <x-icon name="sparkles" :size="14" /> Start bulk action
                    </button>
                    <p class="mt-2 text-center text-[9.5px] text-muted" x-show="canStartBulk">You will be taken to the live run monitor.</p>
                    <p class="mt-2 text-center text-[9.5px] text-muted" x-show="!canStartBulk" x-cloak
                       x-text="!selectedActionId ? 'Select or create an action to continue.' : 'Select at least one matching AC target to continue.'"></p>
                </div>

                <div class="card card-pad">
                    <h2 class="card-title">Need help deciding?</h2>
                    <div class="mt-3 flex flex-col gap-2">
                        <a href="{{ route('operations.runs.index') }}" class="btn btn-secondary btn-sm justify-start"><x-icon name="analytics" :size="13" /> Past runs</a>
                        <a href="{{ route('operations.schedules.index') }}" class="btn btn-secondary btn-sm justify-start"><x-icon name="clock" :size="13" /> Schedule this instead</a>
                        <a href="{{ route('operations.groups.index') }}" class="btn btn-secondary btn-sm justify-start"><x-icon name="building" :size="13" /> Manage groups</a>
                    </div>
                </div>
            </div>
        </form>

        {{-- Compact inline Create Action modal --}}
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/45 p-4 backdrop-blur-[1px] sm:items-center"
             x-show="createActionOpen" x-cloak x-transition.opacity
             @keydown.escape.window="closeCreateAction()"
             @click.self="closeCreateAction()"
             role="dialog" aria-modal="true" aria-labelledby="inline-action-modal-title">
            <div class="w-full max-w-md rounded-xl border border-line bg-white p-4 shadow-xl" x-show="createActionOpen" x-transition>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="inline-action-modal-title" class="card-title">Create action</h2>
                        <p class="card-subtitle">Saved and selected immediately for this bulk operation.</p>
                    </div>
                    <button type="button" class="btn btn-icon btn-ghost" @click="closeCreateAction()" aria-label="Close create action modal">
                        <x-icon name="close" :size="16" />
                    </button>
                </div>

                <form @submit.prevent="submitCreateAction()" class="mt-4 space-y-3">
                    <template x-if="createActionError">
                        <div class="rounded-lg border border-danger/30 bg-danger/5 px-3 py-2 text-[11px] text-danger" x-text="createActionError"></div>
                    </template>

                    <div>
                        <label class="label" for="inline-action-name">Name</label>
                        <input id="inline-action-name" type="text" x-model="newAction.name" class="input" required maxlength="120" placeholder="e.g. Cooling start — 22°C">
                    </div>

                    <div>
                        <label class="label" for="inline-action-type">Action type</label>
                        <select id="inline-action-type" x-model="newAction.action_type" class="select" required>
                            @foreach ($actionTypes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div x-show="newAction.action_type === 'set_temperature'" x-cloak>
                        <label class="label" for="inline-action-setpoint">Target temperature</label>
                        <div class="flex items-center gap-2">
                            <input id="inline-action-setpoint" type="number" x-model.number="newAction.temperature_setpoint_c" min="10" max="35" step="1" class="input"
                                   :required="newAction.action_type === 'set_temperature'">
                            <span class="text-[12px] font-semibold text-muted">°C</span>
                        </div>
                        <p class="mt-1 text-[10px] text-muted">Allowed range 10°C–35°C; final limits are enforced per AC capability profile.</p>
                    </div>

                    <div>
                        <label class="label" for="inline-action-description">Description <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                        <textarea id="inline-action-description" x-model="newAction.description" rows="2" class="textarea" maxlength="500" placeholder="Short note about when to use this action"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" class="btn btn-secondary" @click="closeCreateAction()" :disabled="creatingAction">Cancel</button>
                        <button type="submit" class="btn btn-primary" :disabled="creatingAction">
                            <x-icon name="plus" :size="13" />
                            <span x-text="creatingAction ? 'Creating…' : 'Create & select'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
