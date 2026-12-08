<?php $__env->startSection('page-title', $schedule->name); ?>
<?php $__env->startSection('page-subtitle', ($schedule->isActionSchedule() ? 'Action schedule' : 'Workflow schedule').' · '.$schedule->recurrence()->label().' at '.$schedule->time_of_day.' '.$schedule->timezone); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $tz = $organization->timezone ?: 'UTC';
        $targetConfig = $schedule->targetConfig();
        $occurrenceBadge = fn ($status) => match ($status) {
            'dispatched' => 'badge-online',
            'failed' => 'badge-danger',
            'missed', 'skipped_overlap' => 'badge-warning',
            default => 'badge-info',
        };
    ?>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="<?php echo e(route('operations.schedules.index')); ?>" class="btn btn-ghost btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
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
<?php endif; ?> All schedules</a>

        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="<?php echo e(route('operations.schedules.run', $schedule)); ?>">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn btn-primary btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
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
            <form method="POST" action="<?php echo e(route('operations.schedules.status', $schedule)); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="status" value="<?php echo e($schedule->isActive() ? \App\Models\Schedule::STATUS_DISABLED : \App\Models\Schedule::STATUS_ACTIVE); ?>">
                <button type="submit" class="btn btn-secondary btn-sm h-[34px]">
                    <?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'power','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'power','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> <?php echo e($schedule->isActive() ? 'Disable' : 'Enable'); ?>

                </button>
            </form>
            <form method="POST" action="<?php echo e(route('operations.schedules.destroy', $schedule)); ?>" onsubmit="return confirm('Delete this schedule? Runs already started are not affected.')">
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

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Next run</p>
            <p class="mt-1 text-[15px] font-bold text-ink">
                <?php echo e($schedule->next_run_at?->copy()->setTimezone($schedule->timezone ?: $tz)->format('d M Y H:i') ?? '—'); ?>

            </p>
            <p class="mt-0.5 text-[10.5px] text-muted"><?php echo e($schedule->next_run_at?->diffForHumans() ?? 'No further occurrence'); ?></p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Last run</p>
            <p class="mt-1 text-[15px] font-bold text-ink"><?php echo e($schedule->last_run_at?->copy()->setTimezone($tz)->format('d M Y H:i') ?? '—'); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted"><?php echo e($schedule->last_dispatched_at?->diffForHumans() ?? 'Never dispatched'); ?></p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Status</p>
            <p class="mt-1"><span class="badge <?php echo e($schedule->isActive() ? 'badge-online' : 'badge-unknown'); ?>"><?php echo e($schedule->statusLabel()); ?></span></p>
            <p class="mt-1.5 text-[10.5px] text-muted">Missed runs: <?php echo e($schedule->misfirePolicy()->label()); ?></p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Targets</p>
            <p class="mt-1 text-[13px] font-semibold text-ink">
                <?php if($schedule->isActionSchedule()): ?>
                    <?php echo e($schedule->target()?->label() ?? '—'); ?>

                <?php else: ?>
                    Workflow steps resolve their own targets
                <?php endif; ?>
            </p>
            <p class="mt-0.5 text-[10.5px] text-muted">
                <?php if($schedule->isActionSchedule() && $schedule->target() === \App\Enums\TargetType::Group): ?>
                    <?php echo e(\App\Models\AcGroup::find($targetConfig['group_id'] ?? 0)?->name ?? 'Group removed'); ?>

                <?php elseif($schedule->isActionSchedule() && $schedule->target() === \App\Enums\TargetType::Manual): ?>
                    <?php echo e(count($targetConfig['ac_unit_ids'] ?? [])); ?> manually selected AC(s)
                <?php elseif($schedule->isActionSchedule()): ?>
                    Re-resolved from filters on every run
                <?php endif; ?>
            </p>
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_380px]">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Occurrences</h2>
                        <p class="card-subtitle">One row per scheduled instant; the unique key prevents duplicate runs</p>
                    </div>
                </div>

                <?php if($occurrences->isEmpty()): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'calendar','title' => 'No occurrences yet','message' => 'The first occurrence is created when the scheduler reaches the next run time.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'calendar','title' => 'No occurrences yet','message' => 'The first occurrence is created when the scheduler reaches the next run time.']); ?>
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
                                    <th>Scheduled for</th>
                                    <th>Status</th>
                                    <th>Run</th>
                                    <th>Note</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $__currentLoopData = $occurrences; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $occurrence): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <tr>
                                        <td class="whitespace-nowrap text-[11px]"><?php echo e($occurrence->scheduled_for?->copy()->setTimezone($schedule->timezone ?: $tz)->format('d M Y H:i')); ?></td>
                                        <td><span class="badge <?php echo e($occurrenceBadge($occurrence->status)); ?>"><?php echo e(ucfirst(str_replace('_', ' ', $occurrence->status))); ?></span></td>
                                        <td class="text-[11px]">
                                            <?php if($occurrence->run): ?>
                                                <a href="<?php echo e(route('operations.runs.show', $occurrence->run)); ?>" class="font-semibold text-blue-700 hover:underline"><?php echo e($occurrence->run->run_uid); ?></a>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="max-w-[280px] truncate text-[10.5px] text-muted"><?php echo e($occurrence->note ?? '—'); ?></td>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Runs from this schedule</h2>
                        <p class="card-subtitle">Manual “Run now” entries are listed here too</p>
                    </div>
                </div>

                <?php if($runs->isEmpty()): ?>
                    <p class="px-4 py-6 text-center text-[11.5px] text-muted">No run has been started from this schedule yet.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Run</th>
                                    <th>Outcome</th>
                                    <th>Status</th>
                                    <th>Started</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $__currentLoopData = $runs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $run): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <tr>
                                        <td><a href="<?php echo e(route('operations.runs.show', $run)); ?>" class="font-semibold text-blue-700 hover:underline"><?php echo e($run->run_uid); ?></a></td>
                                        <td class="text-[11px]"><?php echo e($run->outcomeLabel()); ?></td>
                                        <td><span class="badge <?php echo e($run->status->badgeClass()); ?>"><?php echo e($run->status->label()); ?></span></td>
                                        <td class="whitespace-nowrap text-[11px] text-muted"><?php echo e($run->created_at?->copy()->setTimezone($tz)->format('d M H:i')); ?></td>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if($occurrences->hasPages()): ?>
                <div><?php echo e($occurrences->links()); ?></div>
            <?php endif; ?>
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h2 class="card-title">Schedule settings</h2>
                <p class="card-subtitle">Timing changes recalculate the next run immediately.</p>
                <div class="mt-3">
                    <?php echo $__env->make('operations.schedules._form', [
                        'formAction' => route('operations.schedules.update', $schedule),
                        'method' => 'PUT',
                        'submitLabel' => 'Save schedule',
                    ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
            </div>

            <p class="text-[9.5px] leading-relaxed text-muted">
                The scheduler runs from cron every minute. A run that starts late is recorded with its lateness, and the misfire policy decides whether it runs or is skipped.
            </p>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views\operations\schedules\show.blade.php ENDPATH**/ ?>