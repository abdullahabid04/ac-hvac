<?php $__env->startSection('page-title', $workflow->name); ?>
<?php $__env->startSection('page-subtitle', 'Workflow v'.$workflow->version.' · '.$workflow->steps->count().' step(s)'); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $tz = $organization->timezone ?: 'UTC';
        $stepCount = $workflow->steps->count();
    ?>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="<?php echo e(route('operations.workflows.index')); ?>" class="btn btn-ghost btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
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
<?php endif; ?> All workflows</a>

        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="<?php echo e(route('operations.workflows.run', $workflow)); ?>" onsubmit="return confirm('Start this workflow now?')">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn btn-primary btn-sm h-[34px]" <?php if($stepCount === 0): echo 'disabled'; endif; ?>><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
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
<?php endif; ?> Run now</button>
            </form>
            <form method="POST" action="<?php echo e(route('operations.workflows.destroy', $workflow)); ?>" onsubmit="return confirm('Delete this workflow? Existing runs keep their configuration snapshot.')">
                <?php echo csrf_field(); ?>
                <?php echo method_field('DELETE'); ?>
                <button type="submit" class="btn btn-danger btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'trash','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'trash','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> Delete</button>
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
                    <span class="badge <?php echo e($workflow->isActive() ? 'badge-online' : 'badge-unknown'); ?>"><?php echo e($workflow->statusLabel()); ?></span>
                </div>

                <?php if($stepCount === 0): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'list','title' => 'No steps yet','message' => 'Add a delay or an action below. A workflow cannot start until it has at least one step.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'list','title' => 'No steps yet','message' => 'Add a delay or an action below. A workflow cannot start until it has at least one step.']); ?>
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
                    <ol class="divide-y divide-divider">
                        <?php $__currentLoopData = $workflow->steps; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li class="flex items-start justify-between gap-3 px-4 py-3">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-blue-50 text-[11px] font-bold text-blue-700"><?php echo e($step->position); ?></span>
                                    <div class="min-w-0">
                                        <p class="text-[12.5px] font-semibold text-ink"><?php echo e($step->isDelay() ? 'Wait '.$step->humanDelay() : ($step->actionDefinition?->name ?? $step->type()?->label() ?? 'Action')); ?></p>
                                        <p class="mt-0.5 text-[10.5px] text-muted">
                                            <?php if($step->isDelay()): ?>
                                                Delay step
                                            <?php else: ?>
                                                <?php echo e($step->type()?->label() ?? '—'); ?> · target: <?php echo e($step->target()?->label() ?? '—'); ?>

                                                <?php if($step->target() === \App\Enums\TargetType::Group): ?>
                                                    <?php $groupId = (int) ($step->targetConfig()['group_id'] ?? 0); ?>
                                                    <?php if($groupId): ?>
                                                        · <?php echo e($groups->firstWhere('id', $groupId)?->name ?? 'Group #'.$groupId); ?>

                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                <form method="POST" action="<?php echo e(route('operations.workflows.steps.destroy', [$workflow, $step])); ?>">
                                    <?php echo csrf_field(); ?>
                                    <?php echo method_field('DELETE'); ?>
                                    <button type="submit" class="btn btn-ghost btn-sm text-danger">Remove</button>
                                </form>
                            </li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ol>
                <?php endif; ?>
            </div>

            <div class="card overflow-hidden" x-data="{ stepType: 'action', targetType: 'group' }">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Add step</h2>
                        <p class="card-subtitle">Targets are resolved when the step starts, not when it is saved</p>
                    </div>
                </div>

                <form method="POST" action="<?php echo e(route('operations.workflows.steps.store', $workflow)); ?>" class="space-y-3 p-4">
                    <?php echo csrf_field(); ?>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="step-type">Step type</label>
                            <select id="step-type" name="step_type" class="select" x-model="stepType" required>
                                <option value="action">Action</option>
                                <option value="delay">Delay</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="step-name">Label <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                            <input id="step-name" type="text" name="name" value="<?php echo e(old('name')); ?>" class="input" maxlength="120" placeholder="e.g. Cool down the floor">
                        </div>
                    </div>

                    <div x-show="stepType === 'delay'" x-cloak>
                        <label class="label" for="step-delay">Wait for (seconds)</label>
                        <input id="step-delay" type="number" name="delay_seconds" value="<?php echo e(old('delay_seconds', 60)); ?>" min="5" max="86400" step="1" class="input">
                        <p class="mt-1 text-[10px] text-muted">Minimum 5 seconds, maximum 24 hours.</p>
                    </div>

                    <div x-show="stepType === 'action'" x-cloak class="space-y-3">
                        <div>
                            <label class="label" for="step-action">Action</label>
                            <select id="step-action" name="action_definition_id" class="select">
                                <option value="">Choose an action…</option>
                                <?php $__currentLoopData = $actions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($action->id); ?>" <?php if((int) old('action_definition_id') === $action->id): echo 'selected'; endif; ?>><?php echo e($action->name); ?> (<?php echo e($action->type()->label()); ?>)</option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <?php if($actions->isEmpty()): ?>
                                <p class="mt-1 text-[10px] text-danger">Create an action in the catalogue first.</p>
                            <?php endif; ?>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="label" for="step-target">Target type</label>
                                <select id="step-target" name="target_type" class="select" x-model="targetType">
                                    <?php $__currentLoopData = $targetTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option value="<?php echo e($value); ?>"><?php echo e($label); ?></option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                            </div>
                            <div x-show="targetType === 'group'" x-cloak>
                                <label class="label" for="step-group">Saved group</label>
                                <select id="step-group" name="group_id" class="select">
                                    <option value="">Choose a group…</option>
                                    <?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option value="<?php echo e($group->id); ?>" <?php if((int) old('group_id') === $group->id): echo 'selected'; endif; ?>><?php echo e($group->name); ?></option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                            </div>
                        </div>

                        <div x-show="targetType === 'manual'" x-cloak>
                            <label class="label" for="step-acs">Air conditioners</label>
                            <select id="step-acs" name="ac_unit_ids[]" multiple size="8" class="select h-auto py-1.5 text-[12px]">
                                <?php $__currentLoopData = $acs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ac): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($ac->id); ?>"><?php echo e($ac->asset_code); ?> · <?php echo e($ac->name); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>

                        <div x-show="targetType === 'filter'" x-cloak class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <label class="label" for="step-filter-q">Search</label>
                                <input id="step-filter-q" type="search" name="filters[q]" class="input" placeholder="Name or asset ID">
                            </div>
                            <div>
                                <label class="label" for="step-filter-state">Reported state</label>
                                <select id="step-filter-state" name="filters[state]" class="select">
                                    <option value="">Any</option>
                                    <option value="on">ON</option>
                                    <option value="off">OFF</option>
                                    <option value="unknown">Unknown</option>
                                    <option value="stale">Stale</option>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="step-filter-connectivity">Connectivity</label>
                                <select id="step-filter-connectivity" name="filters[connectivity]" class="select">
                                    <option value="">Any</option>
                                    <option value="online">Online</option>
                                    <option value="offline">Offline</option>
                                    <option value="unknown">Unknown</option>
                                </select>
                            </div>
                            <div>
                                <label class="label" for="step-filter-status">AC status</label>
                                <select id="step-filter-status" name="filters[status]" class="select">
                                    <option value="active">Active only</option>
                                    <option value="">Any status</option>
                                    <option value="inactive">Inactive only</option>
                                </select>
                            </div>
                        </div>
                    </div>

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
<?php endif; ?> Add step</button>
                </form>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h2 class="card-title">Workflow settings</h2>

                <form method="POST" action="<?php echo e(route('operations.workflows.update', $workflow)); ?>" class="mt-3 space-y-3">
                    <?php echo csrf_field(); ?>
                    <?php echo method_field('PUT'); ?>
                    <div>
                        <label class="label" for="workflow-name">Name</label>
                        <input id="workflow-name" type="text" name="name" value="<?php echo e($workflow->name); ?>" class="input" required maxlength="120">
                    </div>
                    <div>
                        <label class="label" for="workflow-description">Description</label>
                        <textarea id="workflow-description" name="description" rows="2" class="textarea" maxlength="500"><?php echo e($workflow->description); ?></textarea>
                    </div>
                    <div>
                        <label class="label" for="workflow-failure-policy">On failure</label>
                        <select id="workflow-failure-policy" name="failure_policy" class="select" required>
                            <?php $__currentLoopData = $failurePolicies; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($value); ?>" <?php if($workflow->failure_policy === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="workflow-completion">Step completion means</label>
                        <select id="workflow-completion" name="step_completion" class="select" required>
                            <?php $__currentLoopData = $stepCompletions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($value); ?>" <?php if($workflow->step_completion === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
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
                <?php if($workflow->schedules->isEmpty()): ?>
                    <div class="px-4 py-5 text-center">
                        <p class="text-[11px] text-muted">No schedule uses this workflow yet.</p>
                        <a href="<?php echo e(route('operations.schedules.index')); ?>" class="btn btn-secondary btn-sm mt-2">Create a schedule</a>
                    </div>
                <?php else: ?>
                    <ul class="divide-y divide-divider">
                        <?php $__currentLoopData = $workflow->schedules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $schedule): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li class="flex items-center justify-between gap-2 px-4 py-2.5">
                                <a href="<?php echo e(route('operations.schedules.show', $schedule)); ?>" class="truncate text-[12px] font-medium text-ink hover:text-blue-700"><?php echo e($schedule->name); ?></a>
                                <span class="badge <?php echo e($schedule->isActive() ? 'badge-online' : 'badge-unknown'); ?>"><?php echo e($schedule->statusLabel()); ?></span>
                            </li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                <?php endif; ?>
            </div>

            <p class="text-[9.5px] leading-relaxed text-muted">
                A workflow run keeps an immutable snapshot of these steps. Editing the workflow later changes future runs only.
            </p>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views\operations\workflows\show.blade.php ENDPATH**/ ?>