@extends('layouts.app')

@section('page-title', 'Bulk action')
@section('page-subtitle', 'Send one desired-state action to a group, a filter result or a manual selection')

@section('content')
    @php
        $initialTarget = old('target_type', request('target_type', 'filter'));
        $initialGroup = (int) old('group_id', request('group_id', 0));
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> Operations</a>
        <a href="{{ route('operations.actions.index') }}" class="btn btn-secondary btn-sm h-[34px]"><x-icon name="command" :size="13" /> Action catalogue</a>
    </div>

    <form method="POST" action="{{ route('operations.bulk.store') }}" class="grid gap-4 xl:grid-cols-[1fr_360px]"
          x-data="{
              targetType: '{{ $initialTarget }}',
              actionType: '{{ old('action_type', $actions->first()?->action_type ?? 'turn_on') }}'
          }">
        @csrf

        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Action</h2>
                        <p class="card-subtitle">The saved action defines the desired state; each AC’s own profile validates it</p>
                    </div>
                </div>

                <div class="space-y-3 p-4">
                    @if ($actions->isEmpty())
                        <div class="rounded-lg border border-warning/40 bg-warning/5 p-3">
                            <p class="text-[12px] font-semibold text-ink">No actions available</p>
                            <p class="mt-1 text-[11px] text-muted">Create at least one action in the catalogue before starting a bulk run.</p>
                            <a href="{{ route('operations.actions.index') }}" class="btn btn-secondary btn-sm mt-2">Open action catalogue</a>
                        </div>
                    @else
                        <div>
                            <label class="label" for="action-definition">Saved action</label>
                            <select id="action-definition" name="action_definition_id" class="select" required
                                    x-on:change="actionType = $event.target.selectedOptions[0]?.dataset.type ?? 'turn_on'">
                                <option value="">Choose an action…</option>
                                @foreach ($actions as $action)
                                    <option value="{{ $action->id }}" data-type="{{ $action->action_type }}" @selected((int) old('action_definition_id') === $action->id)>
                                        {{ $action->name }} · {{ $action->type()->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <p class="text-[10px] leading-relaxed text-muted">
                            Offline ACs still receive a queued desired state. The server records your intent, marks it as awaiting delivery and never reports a physical change it has not seen.
                        </p>
                    @endif
                </div>
            </div>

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
                        <select id="bulk-target-type" name="target_type" class="select" x-model="targetType" required>
                            @foreach ($targetTypes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Saved group --}}
                    <div x-show="targetType === 'group'" x-cloak>
                        <label class="label" for="bulk-group">Saved group</label>
                        <select id="bulk-group" name="group_id" class="select">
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
                        <select id="bulk-acs" name="ac_unit_ids[]" multiple size="10" class="select h-auto py-1.5 text-[12px]">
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
                                <input id="bulk-filter-q" type="search" name="filters[q]" value="{{ $filters['q'] }}" class="input" placeholder="Name or asset ID">
                            </div>
                            <div>
                                <label class="label" for="bulk-filter-status">AC status</label>
                                <select id="bulk-filter-status" name="filters[status]" class="select">
                                    <option value="active" @selected($filters['status'] === 'active')>Active only</option>
                                    <option value="" @selected($filters['status'] === '')>Any status</option>
                                    <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive only</option>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="bulk-filter-state">Reported state</label>
                                <select id="bulk-filter-state" name="filters[state]" class="select">
                                    <option value="">Any</option>
                                    @foreach (['on' => 'ON', 'off' => 'OFF', 'unknown' => 'Unknown', 'stale' => 'Stale'] as $value => $label)
                                        <option value="{{ $value }}" @selected($filters['state'] === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="label" for="bulk-filter-connectivity">Connectivity</label>
                                <select id="bulk-filter-connectivity" name="filters[connectivity]" class="select">
                                    <option value="">Any</option>
                                    @foreach (['online' => 'Online', 'offline' => 'Offline', 'unknown' => 'Unknown'] as $value => $label)
                                        <option value="{{ $value }}" @selected($filters['connectivity'] === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="label" for="bulk-filter-site">Site</label>
                                <select id="bulk-filter-site" name="filters[site_id]" class="select">
                                    <option value="">Any site</option>
                                    @foreach ($sites as $site)
                                        <option value="{{ $site->id }}" @selected((int) $filters['site_id'] === $site->id)>{{ $site->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="label" for="bulk-filter-building">Building</label>
                                <select id="bulk-filter-building" name="filters[building_id]" class="select">
                                    <option value="">Any building</option>
                                    @foreach ($buildings as $building)
                                        <option value="{{ $building->id }}" @selected((int) $filters['building_id'] === $building->id)>{{ $building->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="label" for="bulk-filter-floor">Floor</label>
                                <select id="bulk-filter-floor" name="filters[floor_id]" class="select">
                                    <option value="">Any floor</option>
                                    @foreach ($floors as $floor)
                                        <option value="{{ $floor->id }}" @selected((int) $filters['floor_id'] === $floor->id)>{{ $floor->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="label" for="bulk-filter-space">Space</label>
                                <select id="bulk-filter-space" name="filters[space_id]" class="select">
                                    <option value="">Any space</option>
                                    @foreach ($spaces as $space)
                                        <option value="{{ $space->id }}" @selected((int) $filters['space_id'] === $space->id)>{{ $space->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="rounded-lg border border-blue-100 bg-blue-50/60 p-3">
                            <p class="text-[12px] font-semibold text-ink">Current filter matches: {{ $previewCount }}{{ $previewTruncated ? '+' : '' }}</p>
                            <p class="mt-0.5 text-[10.5px] text-muted">
                                This is a preview only. The filter runs again at start time, so newly added ACs that match are included and removed ACs are not.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h2 class="card-title">Before you start</h2>
                <ul class="mt-3 space-y-2 text-[11px] leading-relaxed text-muted">
                    <li class="flex gap-2"><x-icon name="check" :size="13" class="mt-0.5 shrink-0 text-blue-600" /> The run keeps an immutable snapshot of every target it resolves.</li>
                    <li class="flex gap-2"><x-icon name="check" :size="13" class="mt-0.5 shrink-0 text-blue-600" /> The latest desired power always wins; obsolete conflicting ON/OFF commands are superseded, never replayed.</li>
                    <li class="flex gap-2"><x-icon name="check" :size="13" class="mt-0.5 shrink-0 text-blue-600" /> Devices are contacted in bounded batches, so one large run cannot overload the server.</li>
                    <li class="flex gap-2"><x-icon name="check" :size="13" class="mt-0.5 shrink-0 text-blue-600" /> A target stays queued until the device reports back; being offline is not a failure.</li>
                </ul>

                <button type="submit" class="btn btn-primary mt-4 w-full" @disabled($actions->isEmpty())>
                    <x-icon name="sparkles" :size="14" /> Start bulk action
                </button>
                <p class="mt-2 text-center text-[9.5px] text-muted">You will be taken to the live run monitor.</p>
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
@endsection
