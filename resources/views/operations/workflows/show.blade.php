@extends('layouts.app')

@section('page-title', $workflow->name)
@section('page-subtitle', 'Workflow v'.$workflow->version.' · '.$workflow->steps->count().' step(s)')

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
        $stepCount = $workflow->steps->count();
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.workflows.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> All workflows</a>

        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('operations.workflows.run', $workflow) }}" onsubmit="return confirm('Start this workflow now?')">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm h-[34px]" @disabled($stepCount === 0 || ! $workflow->isActive())><x-icon name="sparkles" :size="13" /> Run now</button>
            </form>
            <form method="POST" action="{{ route('operations.workflows.duplicate', $workflow) }}">
                @csrf
                <button type="submit" class="btn btn-secondary btn-sm h-[34px]">Duplicate</button>
            </form>
            <form method="POST" action="{{ route('operations.workflows.status', $workflow) }}">
                @csrf
                <input type="hidden" name="status" value="{{ $workflow->isActive() ? \App\Models\Workflow::STATUS_INACTIVE : \App\Models\Workflow::STATUS_ACTIVE }}">
                <button type="submit" class="btn btn-secondary btn-sm h-[34px]">
                    <x-icon name="power" :size="13" /> {{ $workflow->isActive() ? 'Disable' : 'Enable' }}
                </button>
            </form>
            <form method="POST" action="{{ route('operations.workflows.destroy', $workflow) }}" onsubmit="return confirm('Delete this workflow? Existing runs keep their configuration snapshot.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm h-[34px]"><x-icon name="trash" :size="13" /> Delete</button>
            </form>
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_360px]">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Steps</h2>
                        <p class="card-subtitle">Runs advance through these positions in order</p>
                    </div>
                    <span class="badge {{ $workflow->isActive() ? 'badge-online' : 'badge-unknown' }}">{{ $workflow->statusLabel() }}</span>
                </div>

                @if ($stepCount === 0)
                    <x-empty-state icon="list" title="No steps yet" message="Add a delay or an action below. A workflow cannot start until it has at least one step." />
                @else
                    <ol class="divide-y divide-divider">
                        @foreach ($workflow->steps as $step)
                            <li class="flex items-start justify-between gap-3 px-4 py-3">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-blue-50 text-[11px] font-bold text-blue-700">{{ $step->position }}</span>
                                    <div class="min-w-0">
                                        <p class="text-[12.5px] font-semibold text-ink">{{ $step->isDelay() ? 'Wait '.$step->humanDelay() : ($step->actionDefinition?->name ?? $step->type()?->label() ?? 'Action') }}</p>
                                        <p class="mt-0.5 text-[10.5px] text-muted">
                                            @if ($step->isDelay())
                                                Delay step
                                            @else
                                                {{ $step->type()?->label() ?? '—' }} · target: {{ $step->target()?->label() ?? '—' }}
                                                @if ($step->target() === \App\Enums\TargetType::Group)
                                                    @php $groupId = (int) ($step->targetConfig()['group_id'] ?? 0); @endphp
                                                    @if ($groupId)
                                                        · {{ $groups->firstWhere('id', $groupId)?->name ?? 'Group #'.$groupId }}
                                                    @endif
                                                @endif
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1">
                                    @if ($stepCount > 1)
                                        @php
                                            $ids = $workflow->steps->pluck('id')->all();
                                            $idx = $loop->index;
                                            $upIds = $ids;
                                            if ($idx > 0) {
                                                [$upIds[$idx - 1], $upIds[$idx]] = [$upIds[$idx], $upIds[$idx - 1]];
                                            }
                                            $downIds = $ids;
                                            if ($idx < $stepCount - 1) {
                                                [$downIds[$idx], $downIds[$idx + 1]] = [$downIds[$idx + 1], $downIds[$idx]];
                                            }
                                        @endphp
                                        @if ($idx > 0)
                                            <form method="POST" action="{{ route('operations.workflows.steps.reorder', $workflow) }}">
                                                @csrf
                                                @foreach ($upIds as $sid)<input type="hidden" name="step_ids[]" value="{{ $sid }}">@endforeach
                                                <button type="submit" class="btn btn-ghost btn-sm" title="Move step up">↑</button>
                                            </form>
                                        @endif
                                        @if ($idx < $stepCount - 1)
                                            <form method="POST" action="{{ route('operations.workflows.steps.reorder', $workflow) }}">
                                                @csrf
                                                @foreach ($downIds as $sid)<input type="hidden" name="step_ids[]" value="{{ $sid }}">@endforeach
                                                <button type="submit" class="btn btn-ghost btn-sm" title="Move step down">↓</button>
                                            </form>
                                        @endif
                                    @endif
                                    <form method="POST" action="{{ route('operations.workflows.steps.destroy', [$workflow, $step]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-ghost btn-sm text-danger">Remove</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>

            <div class="card overflow-hidden"
                 x-data="operationsTargetPreview({
                     previewUrl: '{{ route('operations.targets.preview') }}',
                     stepType: 'action',
                     targetType: 'group',
                     buildings: @js($buildings->map(fn ($b) => ['id' => $b->id, 'site_id' => $b->site_id, 'name' => $b->name])->values()),
                     floors: @js($floors->map(fn ($f) => ['id' => $f->id, 'building_id' => $f->building_id, 'name' => $f->name])->values()),
                     spaces: @js($spaces->map(fn ($s) => ['id' => $s->id, 'floor_id' => $s->floor_id, 'name' => $s->name])->values())
                 })">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Add step</h2>
                        <p class="card-subtitle">Targets are resolved when the step starts, not when it is saved</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('operations.workflows.steps.store', $workflow) }}" class="space-y-3 p-4">
                    @csrf

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="step-type">Step type</label>
                            <select id="step-type" name="step_type" class="select" x-model="stepType" @change="schedulePreview(0)" required>
                                <option value="action">Action</option>
                                <option value="delay">Delay</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="step-name">Label <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                            <input id="step-name" type="text" name="name" value="{{ old('name') }}" class="input" maxlength="120" placeholder="e.g. Cool down the floor">
                        </div>
                    </div>

                    <div x-show="stepType === 'delay'" x-cloak>
                        <label class="label" for="step-delay">Wait for (seconds)</label>
                        <input id="step-delay" type="number" name="delay_seconds" value="{{ old('delay_seconds', 60) }}" min="5" max="86400" step="1" class="input">
                        <p class="mt-1 text-[10px] text-muted">Minimum 5 seconds, maximum 24 hours.</p>
                    </div>

                    <div x-show="stepType === 'action'" x-cloak class="space-y-3">
                        <div>
                            <label class="label" for="step-action">Action</label>
                            <select id="step-action" name="action_definition_id" class="select">
                                <option value="">Choose an action…</option>
                                @foreach ($actions as $action)
                                    <option value="{{ $action->id }}" @selected((int) old('action_definition_id') === $action->id)>{{ $action->name }} ({{ $action->type()->label() }})</option>
                                @endforeach
                            </select>
                            @if ($actions->isEmpty())
                                <p class="mt-1 text-[10px] text-danger">No active actions yet. <a href="{{ route('operations.bulk.create') }}" class="font-semibold underline">Create one from Bulk Operations</a> first.</p>
                            @endif
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label" for="step-target">Target type</label>
                                <select id="step-target" name="target_type" class="select" x-model="targetType" @change="schedulePreview(0)">
                                    @foreach ($targetTypes as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div x-show="targetType === 'group'" x-cloak>
                                <label class="label" for="step-group">Saved group</label>
                                <select id="step-group" name="group_id" class="select" x-model="groupId" @change="schedulePreview(0)">
                                    <option value="">Choose a group…</option>
                                    @foreach ($groups as $group)
                                        <option value="{{ $group->id }}" @selected((int) old('group_id') === $group->id)>{{ $group->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div x-show="targetType === 'manual'" x-cloak>
                            <label class="label" for="step-acs">Air conditioners</label>
                            <select id="step-acs" name="ac_unit_ids[]" multiple size="8" class="select h-auto py-1.5 text-[12px]" x-model="selectedIds" @change="schedulePreview(0)">
                                @foreach ($acs as $ac)
                                    <option value="{{ $ac->id }}">{{ $ac->asset_code }} · {{ $ac->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div x-show="targetType === 'filter'" x-cloak class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label" for="step-filter-q">Search</label>
                                <input id="step-filter-q" type="search" name="filters[q]" x-model="filters.q" @input="schedulePreview(250)" class="input" placeholder="Name or asset ID">
                            </div>
                            <div>
                                <label class="label" for="step-filter-status">AC status</label>
                                <select id="step-filter-status" name="filters[status]" x-model="filters.status" @change="schedulePreview(0)" class="select">
                                    <option value="active">Active only</option>
                                    <option value="">Any status</option>
                                    <option value="inactive">Inactive only</option>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="step-filter-state">Reported state</label>
                                <select id="step-filter-state" name="filters[state]" x-model="filters.state" @change="schedulePreview(0)" class="select">
                                    <option value="">Any</option>
                                    <option value="on">ON</option>
                                    <option value="off">OFF</option>
                                    <option value="unknown">Unknown</option>
                                    <option value="stale">Stale</option>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="step-filter-connectivity">Connectivity</label>
                                <select id="step-filter-connectivity" name="filters[connectivity]" x-model="filters.connectivity" @change="schedulePreview(0)" class="select">
                                    <option value="">Any</option>
                                    <option value="online">Online</option>
                                    <option value="offline">Offline</option>
                                    <option value="unknown">Unknown</option>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="step-filter-site">Site</label>
                                <select id="step-filter-site" name="filters[site_id]" x-model="filters.site_id" @change="onSiteChange()" class="select">
                                    <option value="">Any site</option>
                                    @foreach ($sites as $site)
                                        <option value="{{ $site->id }}">{{ $site->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="label" for="step-filter-building">Building</label>
                                <select id="step-filter-building" name="filters[building_id]" x-model="filters.building_id" @change="onBuildingChange()" class="select">
                                    <option value="">Any building</option>
                                    <template x-for="b in filteredBuildings" :key="b.id">
                                        <option :value="String(b.id)" x-text="b.name"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="step-filter-floor">Floor</label>
                                <select id="step-filter-floor" name="filters[floor_id]" x-model="filters.floor_id" @change="onFloorChange()" class="select">
                                    <option value="">Any floor</option>
                                    <template x-for="f in filteredFloors" :key="f.id">
                                        <option :value="String(f.id)" x-text="f.name"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="step-filter-space">Space</label>
                                <select id="step-filter-space" name="filters[space_id]" x-model="filters.space_id" @change="schedulePreview(0)" class="select">
                                    <option value="">Any space</option>
                                    <template x-for="s in filteredSpaces" :key="s.id">
                                        <option :value="String(s.id)" x-text="s.name"></option>
                                    </template>
                                </select>
                            </div>
                        </div>

                        @include('operations.partials._target-preview')
                    </div>

                    <button type="submit" class="btn btn-primary w-full"><x-icon name="plus" :size="14" /> Add step</button>
                </form>
            </div>

            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Execution history</h2>
                        <p class="card-subtitle">Recent runs started from this workflow</p>
                    </div>
                </div>
                @if ($runs->isEmpty())
                    <p class="px-4 py-6 text-center text-[11.5px] text-muted">This workflow has not been executed yet.</p>
                @else
                    <div class="table-scroll">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Run</th>
                                    <th>Source</th>
                                    <th>Status</th>
                                    <th>Targets</th>
                                    <th>Started</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($runs as $wfRun)
                                    <tr>
                                        <td><a href="{{ route('operations.runs.show', $wfRun) }}" class="font-semibold text-ink hover:text-blue-700">{{ substr($wfRun->run_uid, 0, 8) }}</a></td>
                                        <td class="text-[11px] text-muted">{{ $wfRun->sourceLabel() }}</td>
                                        <td><span class="badge {{ $wfRun->status->badgeClass() }}">{{ $wfRun->status->label() }}</span></td>
                                        <td class="tabular-nums text-[11px]">{{ $wfRun->count_confirmed }}/{{ $wfRun->targets_total }} confirmed</td>
                                        <td class="whitespace-nowrap text-[10.5px] text-muted">{{ \App\Support\Format::datetime($wfRun->created_at, $tz) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h2 class="card-title">Workflow settings</h2>

                <form method="POST" action="{{ route('operations.workflows.update', $workflow) }}" class="mt-3 space-y-3">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="label" for="workflow-name">Name</label>
                        <input id="workflow-name" type="text" name="name" value="{{ $workflow->name }}" class="input" required maxlength="120">
                    </div>
                    <div>
                        <label class="label" for="workflow-description">Description</label>
                        <textarea id="workflow-description" name="description" rows="2" class="textarea" maxlength="500">{{ $workflow->description }}</textarea>
                    </div>
                    <div>
                        <label class="label" for="workflow-failure-policy">On failure</label>
                        <select id="workflow-failure-policy" name="failure_policy" class="select" required>
                            @foreach ($failurePolicies as $value => $label)
                                <option value="{{ $value }}" @selected($workflow->failure_policy === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="workflow-completion">Step completion means</label>
                        <select id="workflow-completion" name="step_completion" class="select" required>
                            @foreach ($stepCompletions as $value => $label)
                                <option value="{{ $value }}" @selected($workflow->step_completion === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-full">Save changes</button>
                </form>
            </div>

            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Schedules</h2>
                        <p class="card-subtitle">Scheduled occurrences of this workflow</p>
                    </div>
                </div>
                @if ($workflow->schedules->isEmpty())
                    <div class="px-4 py-5 text-center">
                        <p class="text-[11px] text-muted">No schedule uses this workflow yet.</p>
                        <a href="{{ route('operations.schedules.index') }}" class="btn btn-secondary btn-sm mt-2">Create a schedule</a>
                    </div>
                @else
                    <ul class="divide-y divide-divider">
                        @foreach ($workflow->schedules as $schedule)
                            <li class="flex items-center justify-between gap-2 px-4 py-2.5">
                                <a href="{{ route('operations.schedules.show', $schedule) }}" class="truncate text-[12px] font-medium text-ink hover:text-blue-700">{{ $schedule->name }}</a>
                                <span class="badge {{ $schedule->isActive() ? 'badge-online' : 'badge-unknown' }}">{{ $schedule->statusLabel() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <p class="text-[9.5px] leading-relaxed text-muted">
                A workflow run keeps an immutable snapshot of these steps. Editing the workflow later changes future runs only.
            </p>
        </div>
    </div>
@endsection
