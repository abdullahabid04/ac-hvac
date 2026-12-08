<?php $__env->startSection('page-title', 'Schedules'); ?>
<?php $__env->startSection('page-subtitle', 'Timezone-aware recurring runs, executed by the Laravel scheduler from cron'); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $tz = $organization->timezone ?: 'UTC';
        $weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    ?>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="<?php echo e(route('operations.index')); ?>" class="btn btn-ghost btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'arrow-left','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'arrow-left','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> Operations</a>
        <p class="text-[10.5px] text-muted">Scheduler tick: every minute · times stored in UTC, shown in the schedule timezone</p>
    </div>

    <div class="card overflow-hidden" x-data="{ open: <?php echo e($errors->any() ? 'true' : 'false'); ?>, runType: '<?php echo e(old('run_type', 'action')); ?>', targetType: '<?php echo e(old('target_type', 'group')); ?>', recurrence: '<?php echo e(old('recurrence', 'once')); ?>' }">
        <div class="card-header">
            <div>
                <h2 class="card-title">All schedules</h2>
                <p class="card-subtitle"><?php echo e($schedules->total()); ?> schedule(s) · <?php echo e($schedules->where('status', 'active')->count()); ?> active on this page</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm" @click="open = ! open"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'plus','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'plus','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> New schedule</button>
        </div>

        
        <form method="POST" action="<?php echo e(route('operations.schedules.store')); ?>" class="space-y-3 border-b border-divider bg-[#f8fbfe] p-4" x-show="open" x-cloak x-transition>
            <?php echo csrf_field(); ?>

            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <label class="label" for="schedule-name">Name</label>
                    <input id="schedule-name" type="text" name="name" value="<?php echo e(old('name')); ?>" class="input" required maxlength="120" placeholder="e.g. Weekday morning start">
                </div>
                <div class="md:col-span-2">
                    <label class="label" for="schedule-description">Description <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                    <input id="schedule-description" type="text" name="description" value="<?php echo e(old('description')); ?>" class="input" maxlength="500">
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
                        <?php $__currentLoopData = $actions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($action->id); ?>" <?php if((int) old('action_definition_id') === $action->id): echo 'selected'; endif; ?>><?php echo e($action->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div x-show="runType === 'workflow'" x-cloak>
                    <label class="label" for="schedule-workflow">Workflow</label>
                    <select id="schedule-workflow" name="workflow_id" class="select">
                        <option value="">Choose a workflow…</option>
                        <?php $__currentLoopData = $workflows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $workflow): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($workflow->id); ?>" <?php if((int) old('workflow_id') === $workflow->id): echo 'selected'; endif; ?>><?php echo e($workflow->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div class="space-y-3 rounded-lg border border-line bg-white p-3" x-show="runType === 'action'" x-cloak>
                <div class="grid gap-3 md:grid-cols-3">
                    <div>
                        <label class="label" for="schedule-target">Target type</label>
                        <select id="schedule-target" name="target_type" class="select" x-model="targetType">
                            <?php $__currentLoopData = $targetTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($value); ?>"><?php echo e($label); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div x-show="targetType === 'group'" x-cloak>
                        <label class="label" for="schedule-group">Saved group</label>
                        <select id="schedule-group" name="group_id" class="select">
                            <option value="">Choose a group…</option>
                            <?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($group->id); ?>" <?php if((int) old('group_id') === $group->id): echo 'selected'; endif; ?>><?php echo e($group->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div x-show="targetType === 'manual'" x-cloak>
                    <label class="label" for="schedule-acs">Air conditioners</label>
                    <select id="schedule-acs" name="ac_unit_ids[]" multiple size="7" class="select h-auto py-1.5 text-[12px]">
                        <?php $__currentLoopData = \App\Models\AcUnit::where('organization_id', $organization->id)->orderBy('asset_code')->get(['id', 'name', 'asset_code']); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ac): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($ac->id); ?>" <?php if(in_array($ac->id, array_map('intval', (array) old('ac_unit_ids', [])), true)): echo 'selected'; endif; ?>><?php echo e($ac->asset_code); ?> · <?php echo e($ac->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div x-show="targetType === 'filter'" x-cloak class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label class="label" for="schedule-filter-q">Search</label>
                        <input id="schedule-filter-q" type="search" name="filters[q]" value="<?php echo e(old('filters.q')); ?>" class="input" placeholder="Name or asset ID">
                    </div>
                    <div>
                        <label class="label" for="schedule-filter-state">Reported state</label>
                        <select id="schedule-filter-state" name="filters[state]" class="select">
                            <option value="">Any</option>
                            <option value="on" <?php if(old('filters.state') === 'on'): echo 'selected'; endif; ?>>ON</option>
                            <option value="off" <?php if(old('filters.state') === 'off'): echo 'selected'; endif; ?>>OFF</option>
                            <option value="unknown" <?php if(old('filters.state') === 'unknown'): echo 'selected'; endif; ?>>Unknown</option>
                            <option value="stale" <?php if(old('filters.state') === 'stale'): echo 'selected'; endif; ?>>Stale</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="schedule-filter-connectivity">Connectivity</label>
                        <select id="schedule-filter-connectivity" name="filters[connectivity]" class="select">
                            <option value="">Any</option>
                            <option value="online" <?php if(old('filters.connectivity') === 'online'): echo 'selected'; endif; ?>>Online</option>
                            <option value="offline" <?php if(old('filters.connectivity') === 'offline'): echo 'selected'; endif; ?>>Offline</option>
                            <option value="unknown" <?php if(old('filters.connectivity') === 'unknown'): echo 'selected'; endif; ?>>Unknown</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="schedule-filter-status">AC status</label>
                        <select id="schedule-filter-status" name="filters[status]" class="select">
                            <option value="active" <?php if(old('filters.status', 'active') === 'active'): echo 'selected'; endif; ?>>Active only</option>
                            <option value="" <?php if(old('filters.status') === ''): echo 'selected'; endif; ?>>Any status</option>
                            <option value="inactive" <?php if(old('filters.status') === 'inactive'): echo 'selected'; endif; ?>>Inactive only</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid gap-3 md:grid-cols-4">
                <div>
                    <label class="label" for="schedule-recurrence">Repeats</label>
                    <select id="schedule-recurrence" name="recurrence" class="select" x-model="recurrence" required>
                        <?php $__currentLoopData = $recurrences; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>"><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div x-show="recurrence === 'once'" x-cloak>
                    <label class="label" for="schedule-date">Date</label>
                    <input id="schedule-date" type="date" name="run_date" value="<?php echo e(old('run_date')); ?>" class="input" min="<?php echo e(now($tz)->toDateString()); ?>">
                </div>
                <div>
                    <label class="label" for="schedule-time">Time of day</label>
                    <input id="schedule-time" type="time" name="time_of_day" value="<?php echo e(old('time_of_day', '09:00')); ?>" class="input" required>
                </div>
                <div>
                    <label class="label" for="schedule-timezone">Timezone</label>
                    <select id="schedule-timezone" name="timezone" class="select" required>
                        <?php $__currentLoopData = $timezones; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $zone): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($zone); ?>" <?php if(old('timezone', $tz) === $zone): echo 'selected'; endif; ?>><?php echo e($zone); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div x-show="recurrence === 'weekly'" x-cloak>
                    <label class="label" for="schedule-dow">Day of week</label>
                    <select id="schedule-dow" name="day_of_week" class="select">
                        <?php $__currentLoopData = $weekdays; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $day): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($index); ?>" <?php if((int) old('day_of_week', 1) === $index): echo 'selected'; endif; ?>><?php echo e($day); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div x-show="recurrence === 'monthly'" x-cloak>
                    <label class="label" for="schedule-dom">Day of month</label>
                    <input id="schedule-dom" type="number" name="day_of_month" value="<?php echo e(old('day_of_month', 1)); ?>" min="1" max="31" class="input">
                </div>
            </div>

            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <label class="label" for="schedule-misfire">If a run is missed</label>
                    <select id="schedule-misfire" name="misfire_policy" class="select" required>
                        <?php $__currentLoopData = $misfirePolicies; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php if(old('misfire_policy', 'run_once') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="label" for="schedule-grace">Grace window (minutes)</label>
                    <input id="schedule-grace" type="number" name="misfire_grace_minutes" value="<?php echo e(old('misfire_grace_minutes', 60)); ?>" min="0" max="1440" class="input" required>
                </div>
                <div>
                    <label class="label" for="schedule-overlap">If the previous run is still active</label>
                    <select id="schedule-overlap" name="overlap_policy" class="select" required>
                        <option value="skip" <?php if(old('overlap_policy', 'skip') === 'skip'): echo 'selected'; endif; ?>>Skip this occurrence</option>
                        <option value="allow" <?php if(old('overlap_policy') === 'allow'): echo 'selected'; endif; ?>>Start anyway</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2">
                <button type="button" class="btn btn-secondary" @click="open = false">Close</button>
                <button type="submit" class="btn btn-primary"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'calendar','size' => 14]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'calendar','size' => 14]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> Create schedule</button>
            </div>
        </form>

        <?php if($schedules->isEmpty()): ?>
            <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'clock','title' => 'No schedules yet','message' => 'Schedule a bulk action or a workflow to run at a specific time, daily, weekly or monthly.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'clock','title' => 'No schedules yet','message' => 'Schedule a bulk action or a workflow to run at a specific time, daily, weekly or monthly.']); ?>
                <button type="button" class="btn btn-primary btn-sm" @click="open = true"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'plus','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'plus','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> Create the first schedule</button>
             <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
        <?php else: ?>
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
                        <?php $__currentLoopData = $schedules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $schedule): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr>
                                <td>
                                    <a href="<?php echo e(route('operations.schedules.show', $schedule)); ?>" class="font-semibold text-ink hover:text-blue-700"><?php echo e($schedule->name); ?></a>
                                    <span class="block text-[10px] text-muted"><?php echo e($schedule->isActionSchedule() ? ($schedule->actionDefinition?->name ?? 'Action') : ($schedule->workflow?->name ?? 'Workflow')); ?></span>
                                </td>
                                <td class="text-[11px]">
                                    <?php if($schedule->isActionSchedule()): ?>
                                        Action · <?php echo e($schedule->target()?->label() ?? '—'); ?>

                                    <?php else: ?>
                                        Workflow
                                    <?php endif; ?>
                                </td>
                                <td class="text-[11px]">
                                    <?php echo e($schedule->recurrence()->label()); ?>

                                    <span class="block text-[10px] text-muted"><?php echo e($schedule->time_of_day); ?> <?php echo e($schedule->timezone); ?></span>
                                </td>
                                <td class="whitespace-nowrap text-[11px]">
                                    <?php if($schedule->next_run_at): ?>
                                        <span class="font-medium text-ink"><?php echo e($schedule->next_run_at->copy()->setTimezone($schedule->timezone ?: $tz)->format('d M Y H:i')); ?></span>
                                        <span class="block text-[10px] text-muted"><?php echo e($schedule->next_run_at->diffForHumans()); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?php echo e($schedule->isActive() ? 'badge-online' : 'badge-unknown'); ?>"><?php echo e($schedule->statusLabel()); ?></span>
                                </td>
                                <td>
                                    <a href="<?php echo e(route('operations.schedules.show', $schedule)); ?>" class="btn btn-ghost btn-sm">Open <?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'chevron-right','size' => 12]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'chevron-right','size' => 12]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?></a>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if($schedules->hasPages()): ?>
        <div class="mt-4"><?php echo e($schedules->links()); ?></div>
    <?php endif; ?>

    <p class="mt-3 text-[9.5px] leading-relaxed text-muted">
        Idempotency is enforced in the database: each occurrence key can create at most one run, even if cron fires twice. A missed run is recorded as an occurrence; it is never silently dropped.
    </p>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views\operations\schedules\index.blade.php ENDPATH**/ ?>