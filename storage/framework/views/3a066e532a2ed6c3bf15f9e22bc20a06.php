<?php $__env->startSection('page-title', 'Action Catalogue'); ?>
<?php $__env->startSection('page-subtitle', 'Reusable desired-state actions shared by bulk runs, workflows and schedules'); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $tz = $organization->timezone ?: 'UTC';
        $typeBadge = fn ($type) => match ($type) {
            \App\Enums\ActionType::TurnOn => 'badge-online',
            \App\Enums\ActionType::TurnOff => 'badge-unknown',
            default => 'badge-info',
        };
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
        <a href="<?php echo e(route('operations.bulk.create')); ?>" class="btn btn-primary btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'sparkles','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'sparkles','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> Start bulk action</a>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_340px]" x-data="{ editing: null }">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Actions</h2>
                    <p class="card-subtitle">Parameters are validated per AC capability profile at dispatch time</p>
                </div>
                <span class="badge badge-info"><?php echo e($actions->count()); ?> defined</span>
            </div>

            <?php if($actions->isEmpty()): ?>
                <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'command','title' => 'No actions defined','message' => 'Create actions such as Turn ON, Turn OFF or Set to 22°C and reuse them everywhere.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'command','title' => 'No actions defined','message' => 'Create actions such as Turn ON, Turn OFF or Set to 22°C and reuse them everywhere.']); ?>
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
                            <?php $__currentLoopData = $actions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td>
                                        <span class="block font-semibold text-ink"><?php echo e($action->name); ?></span>
                                        <?php if($action->description): ?>
                                            <span class="block max-w-[360px] truncate text-[10.5px] text-muted"><?php echo e($action->description); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?php echo e($typeBadge($action->type())); ?>"><?php echo e($action->type()->label()); ?></span></td>
                                    <td>
                                        <span class="badge <?php echo e($action->isActive() ? 'badge-online' : 'badge-unknown'); ?>"><?php echo e($action->statusLabel()); ?></span>
                                    </td>
                                    <td class="text-[11px]">
                                        <?php if($action->type()->requiresSetpoint()): ?>
                                            <?php echo e($action->parameters()['temperature_setpoint_c'] ?? '—'); ?>°C
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="tabular-nums text-[10.5px] text-muted">
                                        <?php echo e($action->workflow_steps_count); ?> step(s) · <?php echo e($action->schedules_count); ?> sched · <?php echo e($action->runs_count); ?> run(s)
                                    </td>
                                    <td class="whitespace-nowrap text-[11px] text-muted"><?php echo e($action->updated_at?->copy()->setTimezone($tz)->format('d M Y')); ?></td>
                                    <td>
                                        <div class="flex flex-wrap items-center justify-end gap-1">
                                            <button type="button" class="btn btn-ghost btn-sm"
                                                    @click="editing = <?php echo \Illuminate\Support\Js::from([
                                                        'id' => $action->id,
                                                        'name' => $action->name,
                                                        'description' => $action->description,
                                                        'action_type' => $action->action_type,
                                                        'temperature_setpoint_c' => $action->parameters()['temperature_setpoint_c'] ?? 22,
                                                    ])->toHtml() ?>">
                                                Edit
                                            </button>
                                            <form method="POST" action="<?php echo e(route('operations.actions.duplicate', $action)); ?>">
                                                <?php echo csrf_field(); ?>
                                                <button type="submit" class="btn btn-ghost btn-sm">Duplicate</button>
                                            </form>
                                            <form method="POST" action="<?php echo e(route('operations.actions.status', $action)); ?>">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="status" value="<?php echo e($action->isActive() ? \App\Models\ActionDefinition::STATUS_INACTIVE : \App\Models\ActionDefinition::STATUS_ACTIVE); ?>">
                                                <button type="submit" class="btn btn-ghost btn-sm"><?php echo e($action->isActive() ? 'Disable' : 'Enable'); ?></button>
                                            </form>
                                            <form method="POST" action="<?php echo e(route('operations.actions.destroy', $action)); ?>" onsubmit="return confirm('Delete this action? Schedules using it will keep their stored parameters.')">
                                                <?php echo csrf_field(); ?>
                                                <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="btn btn-ghost btn-sm text-danger">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card card-pad h-fit">
            <h2 class="card-title">New action</h2>
            <p class="card-subtitle">Set temperature actions require a setpoint between 10°C and 35°C.</p>

            <form method="POST" action="<?php echo e(route('operations.actions.store')); ?>" class="mt-4 space-y-3" x-data="{ type: '<?php echo e(old('action_type', 'turn_on')); ?>' }">
                <?php echo csrf_field(); ?>
                <div>
                    <label class="label" for="action-name">Name</label>
                    <input id="action-name" type="text" name="name" value="<?php echo e(old('name')); ?>" class="input" required maxlength="120" placeholder="e.g. Cooling start — 22°C">
                </div>
                <div>
                    <label class="label" for="action-description">Description <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                    <textarea id="action-description" name="description" rows="2" class="textarea" maxlength="500"><?php echo e(old('description')); ?></textarea>
                </div>
                <div>
                    <label class="label" for="action-type">Action type</label>
                    <select id="action-type" name="action_type" class="select" x-model="type" required>
                        <?php $__currentLoopData = $types; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>"><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div x-show="type === 'set_temperature'" x-cloak>
                    <label class="label" for="action-setpoint">Target temperature</label>
                    <div class="flex items-center gap-2">
                        <input id="action-setpoint" type="number" name="temperature_setpoint_c" value="<?php echo e(old('temperature_setpoint_c', 22)); ?>" min="10" max="35" step="1" class="input">
                        <span class="text-[12px] font-semibold text-muted">°C</span>
                    </div>
                </div>
                <p class="text-[10px] leading-relaxed text-muted">The AC profile decides the final allowed range; unsupported requests are rejected before anything reaches a device.</p>
                <button type="submit" class="btn btn-primary w-full"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'plus','size' => 14]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'plus','size' => 14]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> Create action</button>
            </form>
        </div>

        
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/45 p-4 backdrop-blur-[1px] sm:items-center" x-show="editing" x-cloak x-transition.opacity @keydown.escape.window="editing = null" @click.self="editing = null">
            <div class="w-full max-w-md rounded-xl border border-line bg-white p-4 shadow-xl" x-show="editing" x-transition>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="card-title">Edit action</h2>
                        <p class="card-subtitle">Changes apply to future runs only.</p>
                    </div>
                    <button type="button" class="btn btn-icon btn-ghost" @click="editing = null"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'close','size' => 16]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'close','size' => 16]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?></button>
                </div>

                <form method="POST" :action="`<?php echo e(url('operations/actions')); ?>/${editing?.id}`" class="mt-4 space-y-3" x-show="editing">
                    <?php echo csrf_field(); ?>
                    <?php echo method_field('PUT'); ?>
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
                            <?php $__currentLoopData = $types; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($value); ?>"><?php echo e($label); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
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
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views/operations/actions/index.blade.php ENDPATH**/ ?>