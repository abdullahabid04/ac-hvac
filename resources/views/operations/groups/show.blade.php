@extends('layouts.app')

@section('page-title', $group->name)
@section('page-subtitle', 'AC group · '.count($memberIds).' member(s) · resolved fresh at the start of every run')

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
        $isActive = $group->status === \App\Models\AcGroup::STATUS_ACTIVE;
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.groups.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> All groups</a>

        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('operations.groups.status', $group) }}">
                @csrf
                <input type="hidden" name="status" value="{{ $isActive ? \App\Models\AcGroup::STATUS_INACTIVE : \App\Models\AcGroup::STATUS_ACTIVE }}">
                <button type="submit" class="btn btn-secondary btn-sm h-[34px]">
                    <x-icon name="power" :size="13" /> {{ $isActive ? 'Deactivate group' : 'Activate group' }}
                </button>
            </form>
            @if ($group->status !== \App\Models\AcGroup::STATUS_ARCHIVED)
                <form method="POST" action="{{ route('operations.groups.status', $group) }}" onsubmit="return confirm('Archive this group? It will no longer be selectable for new runs.')">
                    @csrf
                    <input type="hidden" name="status" value="{{ \App\Models\AcGroup::STATUS_ARCHIVED }}">
                    <button type="submit" class="btn btn-secondary btn-sm h-[34px]">Archive</button>
                </form>
            @endif
            <form method="POST" action="{{ route('operations.groups.destroy', $group) }}" onsubmit="return confirm('Delete this group? Existing runs and schedules keep their own snapshot.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm h-[34px]"><x-icon name="trash" :size="13" /> Delete</button>
            </form>
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_340px]">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Members</h2>
                        <p class="card-subtitle">Only active ACs can be dispatched; inactive members are skipped with a reason</p>
                    </div>
                    <span class="badge {{ $isActive ? 'badge-online' : 'badge-unknown' }}">{{ $group->statusLabel() }}</span>
                </div>

                @if (! $isActive)
                    <div class="mx-4 mt-3 rounded-lg border border-warning/40 bg-warning/5 px-3 py-2 text-[11px] text-ink">
                        This group is currently <strong>{{ $group->statusLabel() }}</strong>. Activate it before targeting it in bulk runs, workflows or schedules.
                    </div>
                @endif

                @if ($group->acUnits->isEmpty())
                    <x-empty-state icon="ac" title="This group has no members" message="Add air conditioners from the panel on the right. Empty groups cannot start a run." />
                @else
                    <div x-data="{ selected: [] }">
                        <div class="flex items-center justify-between border-b border-divider bg-surface-soft/50 px-4 py-2 text-[11px]" x-show="selected.length > 0" x-cloak>
                            <span class="font-medium text-ink" x-text="selected.length + ' member(s) selected'"></span>
                            <form method="POST" action="{{ route('operations.groups.members.remove-many', $group) }}">
                                @csrf
                                <template x-for="id in selected" :key="id">
                                    <input type="hidden" name="ac_unit_ids[]" :value="id">
                                </template>
                                <button type="submit" class="btn btn-danger btn-sm">Remove selected</button>
                            </form>
                        </div>
                        <div class="table-scroll">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th class="w-[36px]">
                                            <input type="checkbox" aria-label="Select all members"
                                                   @change="selected = $event.target.checked ? @js($memberIds) : []"
                                                   :checked="selected.length === {{ count($memberIds) }} && selected.length > 0">
                                        </th>
                                        <th>AC</th>
                                        <th>Location</th>
                                        <th>Reported</th>
                                        <th>Connectivity</th>
                                        <th class="w-[90px]"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($group->acUnits as $ac)
                                        <tr>
                                            <td>
                                                <input type="checkbox" :value="{{ $ac->id }}" x-model.number="selected" aria-label="Select {{ $ac->asset_code }}">
                                            </td>
                                            <td>
                                                <a href="{{ route('acs.show', $ac) }}" class="font-semibold text-ink hover:text-blue-700">{{ $ac->asset_code }}</a>
                                                <span class="block text-[10px] text-muted">{{ $ac->name }}{{ $ac->status !== 'active' ? ' · '.$ac->status : '' }}</span>
                                            </td>
                                            <td class="max-w-[240px] truncate text-[11px]">{{ $ac->locationLabel() }}</td>
                                            <td><x-status-badge :state="$ac->powerState()" /></td>
                                            <td><x-connectivity-badge :status="$ac->connectivity()" /></td>
                                            <td>
                                                <form method="POST" action="{{ route('operations.groups.members.destroy', [$group, $ac]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-ghost btn-sm text-danger">Remove</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>

            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Group history</h2>
                        <p class="card-subtitle">Membership and metadata changes</p>
                    </div>
                </div>

                @if ($group->events->isEmpty())
                    <p class="px-4 py-6 text-center text-[11.5px] text-muted">No recorded changes yet.</p>
                @else
                    <ul class="divide-y divide-divider">
                        @foreach ($group->events as $event)
                            <li class="flex items-start justify-between gap-3 px-4 py-2.5">
                                <div class="min-w-0">
                                    <p class="text-[12px] font-medium text-ink">{{ $event->label() }}</p>
                                    <p class="text-[10px] text-muted">
                                        {{ $event->actor?->name ?? 'System' }}
                                        @if ($event->acUnit)
                                            · {{ $event->acUnit->asset_code }}
                                        @endif
                                    </p>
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
                <h2 class="card-title">Group settings</h2>

                <form method="POST" action="{{ route('operations.groups.update', $group) }}" class="mt-3 space-y-3">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="label" for="group-name">Name</label>
                        <input id="group-name" type="text" name="name" value="{{ $group->name }}" class="input" required maxlength="120">
                    </div>
                    <div>
                        <label class="label" for="group-description">Description</label>
                        <textarea id="group-description" name="description" rows="2" class="textarea" maxlength="500">{{ $group->description }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-full">Save changes</button>
                </form>
            </div>

            <div class="card card-pad">
                <h2 class="card-title">Add members</h2>
                <p class="card-subtitle">Only ACs that belong to {{ $organization->name }} can be added.</p>

                @if ($acs->isEmpty())
                    <p class="mt-3 text-[11px] text-muted">Every AC in this organization is already a member.</p>
                @else
                    <form method="POST" action="{{ route('operations.groups.members.store', $group) }}" class="mt-3 space-y-3">
                        @csrf
                        <div>
                            <label class="label" for="group-add-members">Air conditioners</label>
                            <select id="group-add-members" name="ac_unit_ids[]" multiple size="10" class="select h-auto py-1.5 text-[12px]" required>
                                @foreach ($acs as $ac)
                                    <option value="{{ $ac->id }}">{{ $ac->asset_code }} · {{ $ac->name }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[10px] text-muted">Hold Ctrl/Cmd to add several at once.</p>
                        </div>
                        <button type="submit" class="btn btn-secondary w-full"><x-icon name="plus" :size="13" /> Add selected</button>
                    </form>
                @endif
            </div>

            <div class="card card-pad">
                <h2 class="card-title">Use this group</h2>
                <p class="card-subtitle">The group is re-resolved when a run starts, so membership changes apply to future runs only.</p>
                <div class="mt-3 flex flex-col gap-2">
                    <a href="{{ route('operations.bulk.create', ['group_id' => $group->id, 'target_type' => 'group']) }}" class="btn btn-secondary btn-sm justify-start"><x-icon name="sparkles" :size="13" /> Run a bulk action</a>
                    <a href="{{ route('operations.schedules.index') }}" class="btn btn-secondary btn-sm justify-start"><x-icon name="clock" :size="13" /> Create a schedule</a>
                </div>
            </div>
        </div>
    </div>
@endsection
