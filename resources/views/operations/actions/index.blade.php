@extends('layouts.app')

@section('page-title', 'Action Catalogue')
@section('page-subtitle', 'Reusable desired-state actions shared by bulk runs, workflows and schedules')

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
        $typeBadge = fn ($type) => match ($type) {
            \App\Enums\ActionType::TurnOn => 'badge-online',
            \App\Enums\ActionType::TurnOff => 'badge-unknown',
            default => 'badge-info',
        };
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> Operations</a>
        <a href="{{ route('operations.bulk.create') }}" class="btn btn-primary btn-sm h-[34px]"><x-icon name="sparkles" :size="13" /> Start bulk action</a>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_340px]" x-data="{ editing: null }">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Actions</h2>
                    <p class="card-subtitle">Parameters are validated per AC capability profile at dispatch time</p>
                </div>
                <span class="badge badge-info">{{ $actions->count() }} defined</span>
            </div>

            @if ($actions->isEmpty())
                <x-empty-state icon="command" title="No actions defined" message="Create actions such as Turn ON, Turn OFF or Set to 22°C and reuse them everywhere." />
            @else
                <div class="table-scroll">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Action</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Parameters</th>
                                <th>Usage</th>
                                <th>Updated</th>
                                <th class="w-[220px]"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($actions as $action)
                                <tr>
                                    <td>
                                        <span class="block font-semibold text-ink">{{ $action->name }}</span>
                                        @if ($action->description)
                                            <span class="block max-w-[360px] truncate text-[10.5px] text-muted">{{ $action->description }}</span>
                                        @endif
                                    </td>
                                    <td><span class="badge {{ $typeBadge($action->type()) }}">{{ $action->type()->label() }}</span></td>
                                    <td>
                                        <span class="badge {{ $action->isActive() ? 'badge-online' : 'badge-unknown' }}">{{ $action->statusLabel() }}</span>
                                    </td>
                                    <td class="text-[11px]">
                                        @if ($action->type()->requiresSetpoint())
                                            {{ $action->parameters()['temperature_setpoint_c'] ?? '—' }}°C
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="tabular-nums text-[10.5px] text-muted">
                                        {{ $action->workflow_steps_count }} step(s) · {{ $action->schedules_count }} sched · {{ $action->runs_count }} run(s)
                                    </td>
                                    <td class="whitespace-nowrap text-[11px] text-muted">{{ $action->updated_at?->copy()->setTimezone($tz)->format('d M Y') }}</td>
                                    <td>
                                        <div class="flex flex-wrap items-center justify-end gap-1">
                                            <button type="button" class="btn btn-ghost btn-sm"
                                                    @click="editing = @js([
                                                        'id' => $action->id,
                                                        'name' => $action->name,
                                                        'description' => $action->description,
                                                        'action_type' => $action->action_type,
                                                        'temperature_setpoint_c' => $action->parameters()['temperature_setpoint_c'] ?? 22,
                                                    ])">
                                                Edit
                                            </button>
                                            <form method="POST" action="{{ route('operations.actions.duplicate', $action) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-ghost btn-sm">Duplicate</button>
                                            </form>
                                            <form method="POST" action="{{ route('operations.actions.status', $action) }}">
                                                @csrf
                                                <input type="hidden" name="status" value="{{ $action->isActive() ? \App\Models\ActionDefinition::STATUS_INACTIVE : \App\Models\ActionDefinition::STATUS_ACTIVE }}">
                                                <button type="submit" class="btn btn-ghost btn-sm">{{ $action->isActive() ? 'Disable' : 'Enable' }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('operations.actions.destroy', $action) }}" onsubmit="return confirm('Delete this action? Schedules using it will keep their stored parameters.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost btn-sm text-danger">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card card-pad h-fit">
            <h2 class="card-title">New action</h2>
            <p class="card-subtitle">Set temperature actions require a setpoint between 10°C and 35°C.</p>

            <form method="POST" action="{{ route('operations.actions.store') }}" class="mt-4 space-y-3" x-data="{ type: '{{ old('action_type', 'turn_on') }}' }">
                @csrf
                <div>
                    <label class="label" for="action-name">Name</label>
                    <input id="action-name" type="text" name="name" value="{{ old('name') }}" class="input" required maxlength="120" placeholder="e.g. Cooling start — 22°C">
                </div>
                <div>
                    <label class="label" for="action-description">Description <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                    <textarea id="action-description" name="description" rows="2" class="textarea" maxlength="500">{{ old('description') }}</textarea>
                </div>
                <div>
                    <label class="label" for="action-type">Action type</label>
                    <select id="action-type" name="action_type" class="select" x-model="type" required>
                        @foreach ($types as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="type === 'set_temperature'" x-cloak>
                    <label class="label" for="action-setpoint">Target temperature</label>
                    <div class="flex items-center gap-2">
                        <input id="action-setpoint" type="number" name="temperature_setpoint_c" value="{{ old('temperature_setpoint_c', 22) }}" min="10" max="35" step="1" class="input">
                        <span class="text-[12px] font-semibold text-muted">°C</span>
                    </div>
                </div>
                <p class="text-[10px] leading-relaxed text-muted">The AC profile decides the final allowed range; unsupported requests are rejected before anything reaches a device.</p>
                <button type="submit" class="btn btn-primary w-full"><x-icon name="plus" :size="14" /> Create action</button>
            </form>
        </div>

        {{-- Edit modal --}}
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/45 p-4 backdrop-blur-[1px] sm:items-center" x-show="editing" x-cloak x-transition.opacity @keydown.escape.window="editing = null" @click.self="editing = null">
            <div class="w-full max-w-md rounded-xl border border-line bg-white p-4 shadow-xl" x-show="editing" x-transition>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="card-title">Edit action</h2>
                        <p class="card-subtitle">Changes apply to future runs only.</p>
                    </div>
                    <button type="button" class="btn btn-icon btn-ghost" @click="editing = null"><x-icon name="close" :size="16" /></button>
                </div>

                <form method="POST" :action="`{{ url('operations/actions') }}/${editing?.id}`" class="mt-4 space-y-3" x-show="editing">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="label" for="edit-action-name">Name</label>
                        <input id="edit-action-name" type="text" name="name" x-model="editing.name" class="input" required maxlength="120">
                    </div>
                    <div>
                        <label class="label" for="edit-action-description">Description</label>
                        <textarea id="edit-action-description" name="description" rows="2" class="textarea" maxlength="500" x-model="editing.description"></textarea>
                    </div>
                    <div>
                        <label class="label" for="edit-action-type">Action type</label>
                        <select id="edit-action-type" name="action_type" class="select" x-model="editing.action_type" required>
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="editing?.action_type === 'set_temperature'" x-cloak>
                        <label class="label" for="edit-action-setpoint">Target temperature</label>
                        <div class="flex items-center gap-2">
                            <input id="edit-action-setpoint" type="number" name="temperature_setpoint_c" min="10" max="35" step="1" class="input" x-model.number="editing.temperature_setpoint_c">
                            <span class="text-[12px] font-semibold text-muted">°C</span>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" class="btn btn-secondary" @click="editing = null">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save action</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
