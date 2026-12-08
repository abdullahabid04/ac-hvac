<?php
    /** @var \App\Models\Schedule $schedule */
    $tz = $organization->timezone ?: 'UTC';
    $weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $targetConfig = $schedule->targetConfig();
    $filters = is_array($targetConfig['filters'] ?? null) ? $targetConfig['filters'] : [];
    $selectedIds = array_map('intval', (array) ($targetConfig['ac_unit_ids'] ?? old('ac_unit_ids', [])));
?>

<form method="POST" action="<?php echo e($formAction); ?>" class="space-y-3"
      x-data="{
          runType: '<?php echo e(old('run_type', $schedule->run_type)); ?>',
          targetType: '<?php echo e(old('target_type', $schedule->target_type ?? 'group')); ?>',
          recurrence: '<?php echo e(old('recurrence', $schedule->recurrence)); ?>'
      }">
    <?php echo csrf_field(); ?>
    <?php if($method !== 'POST'): ?>
        <?php echo method_field($method); ?>
    <?php endif; ?>

    <div class="grid gap-3 md:grid-cols-3">
        <div>
            <label class="label" for="schedule-name">Name</label>
            <input id="schedule-name" type="text" name="name" value="<?php echo e(old('name', $schedule->name)); ?>" class="input" required maxlength="120">
        </div>
        <div class="md:col-span-2">
            <label class="label" for="schedule-description">Description</label>
            <input id="schedule-description" type="text" name="description" value="<?php echo e(old('description', $schedule->description)); ?>" class="input" maxlength="500">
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
                    <option value="<?php echo e($action->id); ?>" <?php if((int) old('action_definition_id', $schedule->action_definition_id) === $action->id): echo 'selected'; endif; ?>><?php echo e($action->name); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>
        <div x-show="runType === 'workflow'" x-cloak>
            <label class="label" for="schedule-workflow">Workflow</label>
            <select id="schedule-workflow" name="workflow_id" class="select">
                <option value="">Choose a workflow…</option>
                <?php $__currentLoopData = $workflows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $workflow): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($workflow->id); ?>" <?php if((int) old('workflow_id', $schedule->workflow_id) === $workflow->id): echo 'selected'; endif; ?>><?php echo e($workflow->name); ?></option>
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
                        <option value="<?php echo e($group->id); ?>" <?php if((int) old('group_id', $targetConfig['group_id'] ?? 0) === $group->id): echo 'selected'; endif; ?>><?php echo e($group->name); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
        </div>

        <div x-show="targetType === 'manual'" x-cloak>
            <label class="label" for="schedule-acs">Air conditioners</label>
            <select id="schedule-acs" name="ac_unit_ids[]" multiple size="7" class="select h-auto py-1.5 text-[12px]">
                <?php $__currentLoopData = \App\Models\AcUnit::where('organization_id', $organization->id)->orderBy('asset_code')->get(['id', 'name', 'asset_code']); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ac): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($ac->id); ?>" <?php if(in_array($ac->id, $selectedIds, true)): echo 'selected'; endif; ?>><?php echo e($ac->asset_code); ?> · <?php echo e($ac->name); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>

        <div x-show="targetType === 'filter'" x-cloak class="grid gap-3 md:grid-cols-4">
            <div>
                <label class="label" for="schedule-filter-q">Search</label>
                <input id="schedule-filter-q" type="search" name="filters[q]" value="<?php echo e(old('filters.q', $filters['q'] ?? '')); ?>" class="input" placeholder="Name or asset ID">
            </div>
            <div>
                <label class="label" for="schedule-filter-state">Reported state</label>
                <select id="schedule-filter-state" name="filters[state]" class="select">
                    <option value="">Any</option>
                    <?php $__currentLoopData = ['on' => 'ON', 'off' => 'OFF', 'unknown' => 'Unknown', 'stale' => 'Stale']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($value); ?>" <?php if(old('filters.state', $filters['state'] ?? '') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="label" for="schedule-filter-connectivity">Connectivity</label>
                <select id="schedule-filter-connectivity" name="filters[connectivity]" class="select">
                    <option value="">Any</option>
                    <?php $__currentLoopData = ['online' => 'Online', 'offline' => 'Offline', 'unknown' => 'Unknown']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($value); ?>" <?php if(old('filters.connectivity', $filters['connectivity'] ?? '') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="label" for="schedule-filter-status">AC status</label>
                <select id="schedule-filter-status" name="filters[status]" class="select">
                    <?php $__currentLoopData = ['active' => 'Active only', '' => 'Any status', 'inactive' => 'Inactive only']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($value); ?>" <?php if(old('filters.status', $filters['status'] ?? 'active') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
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
            <input id="schedule-date" type="date" name="run_date" value="<?php echo e(old('run_date', $schedule->run_date?->format('Y-m-d'))); ?>" class="input">
        </div>
        <div>
            <label class="label" for="schedule-time">Time of day</label>
            <input id="schedule-time" type="time" name="time_of_day" value="<?php echo e(old('time_of_day', $schedule->time_of_day)); ?>" class="input" required>
        </div>
        <div>
            <label class="label" for="schedule-timezone">Timezone</label>
            <select id="schedule-timezone" name="timezone" class="select" required>
                <?php $__currentLoopData = $timezones; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $zone): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($zone); ?>" <?php if(old('timezone', $schedule->timezone) === $zone): echo 'selected'; endif; ?>><?php echo e($zone); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>
        <div x-show="recurrence === 'weekly'" x-cloak>
            <label class="label" for="schedule-dow">Day of week</label>
            <select id="schedule-dow" name="day_of_week" class="select">
                <?php $__currentLoopData = $weekdays; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $day): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($index); ?>" <?php if((int) old('day_of_week', $schedule->day_of_week ?? 1) === $index): echo 'selected'; endif; ?>><?php echo e($day); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>
        <div x-show="recurrence === 'monthly'" x-cloak>
            <label class="label" for="schedule-dom">Day of month</label>
            <input id="schedule-dom" type="number" name="day_of_month" value="<?php echo e(old('day_of_month', $schedule->day_of_month ?? 1)); ?>" min="1" max="31" class="input">
        </div>
    </div>

    <div class="grid gap-3 md:grid-cols-3">
        <div>
            <label class="label" for="schedule-misfire">If a run is missed</label>
            <select id="schedule-misfire" name="misfire_policy" class="select" required>
                <?php $__currentLoopData = $misfirePolicies; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($value); ?>" <?php if(old('misfire_policy', $schedule->misfire_policy) === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>
        <div>
            <label class="label" for="schedule-grace">Grace window (minutes)</label>
            <input id="schedule-grace" type="number" name="misfire_grace_minutes" value="<?php echo e(old('misfire_grace_minutes', $schedule->misfire_grace_minutes)); ?>" min="0" max="1440" class="input" required>
        </div>
        <div>
            <label class="label" for="schedule-overlap">If the previous run is still active</label>
            <select id="schedule-overlap" name="overlap_policy" class="select" required>
                <option value="skip" <?php if(old('overlap_policy', $schedule->overlap_policy) === 'skip'): echo 'selected'; endif; ?>>Skip this occurrence</option>
                <option value="allow" <?php if(old('overlap_policy', $schedule->overlap_policy) === 'allow'): echo 'selected'; endif; ?>>Start anyway</option>
            </select>
        </div>
    </div>

    <button type="submit" class="btn btn-primary w-full"><?php echo e($submitLabel); ?></button>
</form>
<?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views\operations\schedules\_form.blade.php ENDPATH**/ ?>