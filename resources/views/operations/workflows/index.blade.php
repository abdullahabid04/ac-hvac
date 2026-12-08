@extends('layouts.app')

@section('page-title', 'Workflows')
@section('page-subtitle', 'Ordered multi-step sequences with explicit failure and completion rules')

@section('content')
    @php
        $tz = $organization->timezone ?: 'UTC';
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.index') }}" class="btn btn-ghost btn-sm h-[34px]"><x-icon name="arrow-left" :size="13" /> Operations</a>
        <a href="{{ route('operations.actions.index') }}" class="btn btn-secondary btn-sm h-[34px]"><x-icon name="command" :size="13" /> Action catalogue</a>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_360px]">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Workflows</h2>
                    <p class="card-subtitle">Steps run in order; a step advances only when its completion rule is met</p>
                </div>
                <span class="badge badge-info">{{ $workflows->count() }} defined</span>
            </div>

            @if ($workflows->isEmpty())
                <x-empty-state icon="sparkles" title="No workflows yet" message="A workflow chains several actions, for example: turn everything ON, wait 30 seconds, then set 24°C." />
            @else
                <div class="table-scroll">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Workflow</th>
                                <th>Status</th>
                                <th>Steps</th>
                                <th>Failure policy</th>
                                <th>Last run</th>
                                <th class="w-[90px]"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($workflows as $workflow)
                                @php $lastRun = ($latestRuns ?? collect())->get($workflow->id); @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('operations.workflows.show', $workflow) }}" class="font-semibold text-ink hover:text-blue-700">{{ $workflow->name }}</a>
                                        <span class="block text-[10px] text-muted">v{{ $workflow->version }} · {{ $workflow->schedules_count }} schedule(s)</span>
                                    </td>
                                    <td><span class="badge {{ $workflow->isActive() ? 'badge-online' : 'badge-unknown' }}">{{ $workflow->statusLabel() }}</span></td>
                                    <td class="tabular-nums">{{ $workflow->steps_count }}</td>
                                    <td class="text-[11px]">{{ $workflow->failurePolicy()->label() }}</td>
                                    <td class="text-[11px]">
                                        @if ($lastRun)
                                            <a href="{{ route('operations.runs.show', $lastRun) }}" class="badge {{ $lastRun->status->badgeClass() }}">{{ $lastRun->status->label() }}</a>
                                        @else
                                            <span class="text-muted">Never run</span>
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('operations.workflows.show', $workflow) }}" class="btn btn-ghost btn-sm">Open <x-icon name="chevron-right" :size="12" /></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card card-pad h-fit">
            <h2 class="card-title">New workflow</h2>
            <p class="card-subtitle">Add steps after the workflow is created.</p>

            <form method="POST" action="{{ route('operations.workflows.store') }}" class="mt-4 space-y-3">
                @csrf
                <div>
                    <label class="label" for="workflow-name">Name</label>
                    <input id="workflow-name" type="text" name="name" value="{{ old('name') }}" class="input" required maxlength="120" placeholder="e.g. Morning cooldown">
                </div>
                <div>
                    <label class="label" for="workflow-description">Description <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                    <textarea id="workflow-description" name="description" rows="2" class="textarea" maxlength="500">{{ old('description') }}</textarea>
                </div>
                <div>
                    <label class="label" for="workflow-failure-policy">On failure</label>
                    <select id="workflow-failure-policy" name="failure_policy" class="select" required>
                        @foreach ($failurePolicies as $value => $label)
                            <option value="{{ $value }}" @selected(old('failure_policy', 'continue_and_report') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="workflow-completion">Step completion means</label>
                    <select id="workflow-completion" name="step_completion" class="select" required>
                        @foreach ($stepCompletions as $value => $label)
                            <option value="{{ $value }}" @selected(old('step_completion', 'dispatched') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[10px] leading-relaxed text-muted">“Confirmed” is the strictest rule and can stall while a device is offline. Offline requests stay queued, they are never marked failed just for being offline.</p>
                </div>
                <button type="submit" class="btn btn-primary w-full"><x-icon name="plus" :size="14" /> Create workflow</button>
            </form>
        </div>
    </div>
@endsection
