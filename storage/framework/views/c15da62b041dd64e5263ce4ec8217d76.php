<?php $__env->startSection('page-title', 'Execution runs'); ?>
<?php $__env->startSection('page-subtitle', 'Server acceptance, device delivery and physical confirmation, tracked separately for every target'); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $tz = $organization->timezone ?: 'UTC';
        $runName = fn ($run) => $run->isBulk()
            ? ($run->actionDefinition?->name ?? 'Bulk action')
            : ($run->workflow?->name ?? 'Workflow');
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

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Active runs</p>
            <p class="mt-1 text-[22px] font-bold text-ink"><?php echo e($activeCount); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted">Pending or still dispatching</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Awaiting device</p>
            <p class="mt-1 text-[22px] font-bold text-ink"><?php echo e($awaitingDelivery); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted">Queued or awaiting delivery</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Runs on this page</p>
            <p class="mt-1 text-[22px] font-bold text-ink"><?php echo e($runs->count()); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted">of <?php echo e($runs->total()); ?> matching</p>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="card-header">
            <div>
                <h2 class="card-title">All runs</h2>
                <p class="card-subtitle">Filters apply to the run list only; they never change stored results</p>
            </div>
            <form method="GET" action="<?php echo e(route('operations.runs.index')); ?>" class="flex flex-wrap items-center gap-2">
                <select name="status" class="select h-[34px] w-[150px] text-[12px]">
                    <option value="">Any status</option>
                    <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($value); ?>" <?php if($statusFilter === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
                <select name="type" class="select h-[34px] w-[130px] text-[12px]">
                    <option value="">Any type</option>
                    <option value="bulk" <?php if($typeFilter === 'bulk'): echo 'selected'; endif; ?>>Bulk</option>
                    <option value="workflow" <?php if($typeFilter === 'workflow'): echo 'selected'; endif; ?>>Workflow</option>
                </select>
                <select name="source" class="select h-[34px] w-[130px] text-[12px]">
                    <option value="">Any source</option>
                    <option value="manual" <?php if($sourceFilter === 'manual'): echo 'selected'; endif; ?>>Manual</option>
                    <option value="schedule" <?php if($sourceFilter === 'schedule'): echo 'selected'; endif; ?>>Schedule</option>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm h-[34px]">Filter</button>
                <?php if($statusFilter !== '' || $typeFilter !== '' || $sourceFilter !== ''): ?>
                    <a href="<?php echo e(route('operations.runs.index')); ?>" class="btn btn-ghost btn-sm h-[34px]">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if($runs->isEmpty()): ?>
            <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'command','title' => 'No runs match','message' => 'Start a bulk action or adjust the filters above. Runs are created for every bulk action, workflow execution and scheduled occurrence.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'command','title' => 'No runs match','message' => 'Start a bulk action or adjust the filters above. Runs are created for every bulk action, workflow execution and scheduled occurrence.']); ?>
                <a href="<?php echo e(route('operations.bulk.create')); ?>" class="btn btn-primary btn-sm mt-1"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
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
                            <th>Run</th>
                            <th>Type</th>
                            <th>Source</th>
                            <th>Targets</th>
                            <th>Progress</th>
                            <th>Outcome</th>
                            <th>Status</th>
                            <th>Started</th>
                            <th class="w-[80px]"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__currentLoopData = $runs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $run): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php $percent = $run->progressPercent(); ?>
                            <tr>
                                <td>
                                    <a href="<?php echo e(route('operations.runs.show', $run)); ?>" class="font-semibold text-blue-700 hover:underline"><?php echo e($runName($run)); ?></a>
                                    <span class="block text-[10px] text-muted"><?php echo e($run->run_uid); ?></span>
                                </td>
                                <td><span class="badge badge-unknown"><?php echo e($run->isBulk() ? 'Bulk' : 'Workflow'); ?></span></td>
                                <td class="text-[11px]">
                                    <?php echo e($run->sourceLabel()); ?>

                                    <?php if($run->schedule): ?>
                                        <span class="block max-w-[140px] truncate text-[10px] text-muted"><?php echo e($run->schedule->name); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="tabular-nums"><?php echo e($run->targets_total); ?></td>
                                <td class="min-w-[110px]">
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-[60px] overflow-hidden rounded-full bg-divider">
                                            <div class="h-full rounded-full bg-blue-500" style="width: <?php echo e($percent); ?>%"></div>
                                        </div>
                                        <span class="text-[10.5px] tabular-nums text-muted"><?php echo e($percent); ?>%</span>
                                    </div>
                                </td>
                                <td class="max-w-[200px] truncate text-[11px] text-muted"><?php echo e($run->outcomeLabel()); ?></td>
                                <td><span class="badge <?php echo e($run->status->badgeClass()); ?>"><?php echo e($run->status->label()); ?></span></td>
                                <td class="whitespace-nowrap text-[11px] text-muted"><?php echo e($run->created_at?->copy()->setTimezone($tz)->format('d M Y H:i')); ?></td>
                                <td>
                                    <a href="<?php echo e(route('operations.runs.show', $run)); ?>" class="btn btn-ghost btn-sm">Open <?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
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

    <?php if($runs->hasPages()): ?>
        <div class="mt-4"><?php echo e($runs->links()); ?></div>
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views\operations\runs\index.blade.php ENDPATH**/ ?>