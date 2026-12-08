@extends('layouts.app')

@section('page-title', 'AC Groups')
@section('page-subtitle', 'Reusable target sets for bulk actions, workflows and schedules')

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <form method="GET" action="{{ route('operations.groups.index') }}" class="flex items-center gap-2">
            <div class="relative">
                <x-icon name="search" :size="14" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
                <input type="search" name="q" value="{{ $search }}" class="input h-[34px] w-[240px] pl-8 text-[12px]" placeholder="Search groups…">
            </div>
            <button type="submit" class="btn btn-secondary btn-sm h-[34px]">Search</button>
            @if ($search !== '')
                <a href="{{ route('operations.groups.index') }}" class="btn btn-ghost btn-sm h-[34px]">Reset</a>
            @endif
        </form>

        <div class="flex items-center gap-2">
            <a href="{{ route('operations.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> Operations</a>
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_340px]">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Saved groups</h2>
                    <p class="card-subtitle">Membership is resolved again every time a run starts</p>
                </div>
                <span class="badge badge-info">{{ $groups->total() }} total</span>
            </div>

            @if ($groups->isEmpty())
                <x-empty-state icon="building" title="No groups yet" message="Create a group to target the same set of air conditioners in bulk actions, workflows and schedules." />
            @else
                <div class="table-scroll">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Group</th>
                                <th>Members</th>
                                <th>Status</th>
                                <th>Updated</th>
                                <th class="w-[80px]"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($groups as $group)
                                <tr>
                                    <td>
                                        <a href="{{ route('operations.groups.show', $group) }}" class="font-semibold text-ink hover:text-blue-700">{{ $group->name }}</a>
                                        @if ($group->description)
                                            <span class="block max-w-[420px] truncate text-[10.5px] text-muted">{{ $group->description }}</span>
                                        @endif
                                    </td>
                                    <td class="tabular-nums">{{ $group->members_count }}</td>
                                    <td>
                                        <span class="badge {{ $group->status === \App\Models\AcGroup::STATUS_ACTIVE ? 'badge-online' : 'badge-unknown' }}">{{ $group->statusLabel() }}</span>
                                    </td>
                                    <td class="whitespace-nowrap text-[11px] text-muted">{{ $group->updated_at?->copy()->setTimezone($tz)->format('d M Y') }}</td>
                                    <td>
                                        <a href="{{ route('operations.groups.show', $group) }}" class="btn btn-ghost btn-sm">Open <x-icon name="chevron-right" :size="12" /></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card card-pad h-fit">
            <h2 class="card-title">New group</h2>
            <p class="card-subtitle">Grouping does not change any AC state.</p>

            <form method="POST" action="{{ route('operations.groups.store') }}" class="mt-4 space-y-3">
                @csrf
                <div>
                    <label class="label" for="group-name">Name</label>
                    <input id="group-name" type="text" name="name" value="{{ old('name') }}" class="input" required maxlength="120" placeholder="e.g. Head office — floor 3">
                </div>
                <div>
                    <label class="label" for="group-description">Description <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                    <textarea id="group-description" name="description" rows="2" class="textarea" maxlength="500" placeholder="What this group is used for">{{ old('description') }}</textarea>
                </div>
                <div>
                    <label class="label" for="group-members">Initial members <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                    <select id="group-members" name="ac_unit_ids[]" multiple size="8" class="select h-auto py-1.5 text-[12px]">
                        @foreach ($acs as $ac)
                            <option value="{{ $ac->id }}" @selected(in_array($ac->id, array_map('intval', (array) old('ac_unit_ids', [])), true))>
                                {{ $ac->asset_code }} · {{ $ac->name }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[10px] text-muted">Hold Ctrl/Cmd to select more than one.</p>
                </div>
                <button type="submit" class="btn btn-primary w-full"><x-icon name="plus" :size="14" /> Create group</button>
            </form>
        </div>
    </div>

    @if ($groups->hasPages())
        <div class="mt-4">{{ $groups->links() }}</div>
    @endif
@endsection
