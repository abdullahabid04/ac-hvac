<?php $__env->startSection('page-title', $run->isBulk() ? ($run->actionDefinition?->name ?? 'Bulk action') : ($run->workflow?->name ?? 'Workflow run')); ?>
<?php $__env->startSection('page-subtitle', ucfirst($run->run_type).' run · '.$run->run_uid); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $tz = $organization->timezone ?: 'UTC';
        $isTerminal = $run->status->isTerminal();
        $percent = $run->progressPercent();
        $snapshot = is_array($run->config_snapshot) ? $run->config_snapshot : [];
        $actionSnapshot = is_array($snapshot['action'] ?? null) ? $snapshot['action'] : null;
        $workflowSnapshot = is_array($snapshot['workflow'] ?? null) ? $snapshot['workflow'] : null;
        $awaiting = $run->count_pending + $run->count_awaiting_delivery + $run->count_delivered + $run->count_awaiting_confirmation;
    ?>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2"
         x-data="{
             autoRefresh: <?php echo e($isTerminal ? 'false' : 'true'); ?>,
             init() {
                 if (this.autoRefresh) {
                     this.timer = setInterval(() => {
                         if (this.autoRefresh && !document.hidden) window.location.reload();
                     }, 10000);
                 }
             }
         }">
        <a href="<?php echo e(route('operations.runs.index')); ?>" class="btn btn-ghost btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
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
<?php endif; ?> All runs</a>

        <div class="flex flex-wrap items-center gap-2">
            <?php if(! $isTerminal): ?>
                <button type="button" class="btn btn-ghost btn-sm h-[34px]" @click="autoRefresh = !autoRefresh">
                    <?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'refresh','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'refresh','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> <span x-text="autoRefresh ? 'Live refresh: ON' : 'Live refresh: Paused'"></span>
                </button>
            <?php endif; ?>
            <span class="badge <?php echo e($run->status->badgeClass()); ?>"><?php echo e($run->status->label()); ?></span>
            <?php if(! $isTerminal): ?>
                <form method="POST" action="<?php echo e(route('operations.runs.cancel', $run)); ?>" onsubmit="return confirm('Cancel this run? Confirmed targets are left untouched.')">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="btn btn-danger btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'close','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'close','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> Cancel run</button>
                </form>
            <?php endif; ?>
            <?php if($run->schedule): ?>
                <a href="<?php echo e(route('operations.schedules.show', $run->schedule)); ?>" class="btn btn-secondary btn-sm h-[34px]"><?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'clock','size' => 13]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'clock','size' => 13]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> <?php echo e($run->schedule->name); ?></a>
            <?php endif; ?>
        </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Targets</p>
            <p class="mt-1 text-[22px] font-bold text-ink"><?php echo e($run->targets_total); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted">Resolved for this run</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Confirmed</p>
            <p class="mt-1 text-[22px] font-bold text-ink"><?php echo e($run->count_confirmed); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted">Device reported the change</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Awaiting device</p>
            <p class="mt-1 text-[22px] font-bold text-ink"><?php echo e($awaiting); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted">Queued or not yet collected</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Failed</p>
            <p class="mt-1 text-[22px] font-bold text-ink"><?php echo e($run->count_failed); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted">Rejected or errored</p>
        </div>
        <div class="card card-pad">
            <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Not delivered</p>
            <p class="mt-1 text-[22px] font-bold text-ink"><?php echo e($run->count_expired); ?></p>
            <p class="mt-0.5 text-[10.5px] text-muted">Expired before the device saw it</p>
        </div>
    </div>

    <div class="mb-4 card card-pad">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="card-title">Progress</h2>
                <p class="card-subtitle"><?php echo e($run->outcomeLabel()); ?></p>
            </div>
            <span class="text-[13px] font-bold tabular-nums text-ink"><?php echo e($percent); ?>%</span>
        </div>
        <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-divider">
            <div class="h-full rounded-full <?php echo e($run->count_failed > 0 ? 'bg-warning' : 'bg-blue-500'); ?>" style="width: <?php echo e($percent); ?>%"></div>
        </div>
        <p class="mt-2 text-[10.5px] text-muted">
            The run stays open while any target is still waiting for delivery or confirmation. Being offline never fails a target by itself.
        </p>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_340px]">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Targets</h2>
                        <p class="card-subtitle"><?php echo e($items->total()); ?> item(s) · newest attempt details open in place</p>
                    </div>
                </div>

                <?php if($items->isEmpty()): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'ac','title' => 'No targets in this run','message' => 'The run resolved no air conditioners. Check the group, filter or selection that was used.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'ac','title' => 'No targets in this run','message' => 'The run resolved no air conditioners. Check the group, filter or selection that was used.']); ?>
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
                                    <th>AC</th>
                                    <th>Step</th>
                                    <th>Request</th>
                                    <th>Status</th>
                                    <th>Device</th>
                                    <th>Attempts</th>
                                    <th>Updated</th>
                                    <th class="w-[80px]"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $__currentLoopData = $items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php
                                        $step = $steps[$item->step_position] ?? null;
                                        $stepLabel = $step
                                            ? (($step['type'] ?? 'action') === 'delay'
                                                ? 'Wait '.($step['delay_seconds'] ?? 0).'s'
                                                : ($step['name'] ?: ($step['action_name'] ?? ($step['action_type'] ? \App\Enums\ActionType::tryFrom((string) $step['action_type'])?->label() : null) ?? 'Action')))
                                            : null;
                                        $canRetry = in_array($item->status, [\App\Enums\ExecutionItemStatus::Failed, \App\Enums\ExecutionItemStatus::Expired], true);
                                    ?>
                                    <tr>
                                        <td>
                                            <?php if($item->acUnit): ?>
                                                <a href="<?php echo e(route('acs.show', $item->acUnit)); ?>" class="font-semibold text-ink hover:text-blue-700"><?php echo e($item->acUnit->asset_code); ?></a>
                                                <span class="block max-w-[200px] truncate text-[10px] text-muted"><?php echo e($item->acUnit->name); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">AC #<?php echo e($item->ac_unit_id); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-[11px]">
                                            <?php if($run->isWorkflow()): ?>
                                                <span class="font-medium text-ink">#<?php echo e($item->step_position); ?></span>
                                                <span class="block max-w-[150px] truncate text-[10px] text-muted"><?php echo e($stepLabel ?? '—'); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap text-[11px] font-medium"><?php echo e($item->requestLabel()); ?></td>
                                        <td><span class="badge <?php echo e($item->status->badgeClass()); ?>"><?php echo e($item->status->label()); ?></span></td>
                                        <td class="text-[10.5px]">
                                            <?php if($item->device): ?>
                                                <span class="block max-w-[130px] truncate"><?php echo e($item->device->name ?? 'Device #'.$item->device->id); ?></span>
                                                <div class="mt-0.5 flex items-center gap-1.5">
                                                    <?php if (isset($component)) { $__componentOriginalb254a181568b9eef85fcdb4bf6b8eccf = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalb254a181568b9eef85fcdb4bf6b8eccf = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.connectivity-badge','data' => ['status' => $item->device->connectivity()]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('connectivity-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['status' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->device->connectivity())]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalb254a181568b9eef85fcdb4bf6b8eccf)): ?>
<?php $attributes = $__attributesOriginalb254a181568b9eef85fcdb4bf6b8eccf; ?>
<?php unset($__attributesOriginalb254a181568b9eef85fcdb4bf6b8eccf); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalb254a181568b9eef85fcdb4bf6b8eccf)): ?>
<?php $component = $__componentOriginalb254a181568b9eef85fcdb4bf6b8eccf; ?>
<?php unset($__componentOriginalb254a181568b9eef85fcdb4bf6b8eccf); ?>
<?php endif; ?>
                                                </div>
                                                <span class="block text-muted"><?php echo e($item->command?->status?->label() ?? 'No command'); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">No device bound</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="tabular-nums text-[11px]">
                                            <span class="font-semibold"><?php echo e($item->attempt_count); ?></span>
                                            <?php if($item->next_retry_at): ?>
                                                <span class="block text-[10px] text-muted">next retry <?php echo e($item->next_retry_at->copy()->setTimezone($tz)->format('H:i:s')); ?></span>
                                            <?php endif; ?>
                                            <?php if($item->attempts->isNotEmpty()): ?>
                                                <details class="mt-1">
                                                    <summary class="cursor-pointer text-[10px] font-semibold text-blue-700">History (<?php echo e($item->attempts->count()); ?>)</summary>
                                                    <ul class="mt-1 space-y-1 text-[10px] text-muted">
                                                        <?php $__currentLoopData = $item->attempts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $attempt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                            <li class="rounded border border-divider bg-surface-soft px-1.5 py-1">
                                                                <span class="font-semibold text-ink">#<?php echo e($attempt->attempt_no); ?> · <?php echo e(str_replace('_', ' ', $attempt->trigger)); ?></span>
                                                                <span class="block"><?php echo e(ucfirst($attempt->status)); ?> · <?php echo e($attempt->started_at?->copy()->setTimezone($tz)->format('d M H:i:s')); ?></span>
                                                                <?php if($attempt->failure_message): ?>
                                                                    <span class="block text-danger"><?php echo e($attempt->failure_message); ?></span>
                                                                <?php endif; ?>
                                                            </li>
                                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                    </ul>
                                                </details>
                                            <?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap text-[10.5px] text-muted">
                                            <?php echo e($item->last_attempt_at?->copy()->setTimezone($tz)->format('d M H:i') ?? '—'); ?>

                                            <?php if($item->confirmed_at): ?>
                                                <span class="block text-blue-700">confirmed <?php echo e($item->confirmed_at->copy()->setTimezone($tz)->format('H:i')); ?></span>
                                            <?php elseif($item->delivered_at): ?>
                                                <span class="block">delivered <?php echo e($item->delivered_at->copy()->setTimezone($tz)->format('H:i')); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="flex flex-col items-end gap-1">
                                                <?php if($canRetry): ?>
                                                    <form method="POST" action="<?php echo e(route('operations.runs.items.retry', [$run, $item])); ?>">
                                                        <?php echo csrf_field(); ?>
                                                        <button type="submit" class="btn btn-secondary btn-sm">Retry</button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if($item->failure_code): ?>
                                                    <span class="text-[9.5px] text-danger" title="<?php echo e($item->failure_message); ?>"><?php echo e($item->failure_code); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if($items->hasPages()): ?>
                <div><?php echo e($items->links()); ?></div>
            <?php endif; ?>

            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Run timeline</h2>
                        <p class="card-subtitle">Every state change is recorded with its actor or system cause</p>
                    </div>
                </div>

                <?php if($events->isEmpty()): ?>
                    <p class="px-4 py-6 text-center text-[11.5px] text-muted">No events recorded for this run.</p>
                <?php else: ?>
                    <ul class="divide-y divide-divider">
                        <?php $__currentLoopData = $events; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $event): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li class="flex items-start justify-between gap-3 px-4 py-2.5">
                                <div class="min-w-0">
                                    <p class="text-[12px] font-medium text-ink"><?php echo e(ucfirst(str_replace('_', ' ', $event->event_type))); ?></p>
                                    <?php if($event->message): ?>
                                        <p class="text-[10.5px] text-muted"><?php echo e($event->message); ?></p>
                                    <?php endif; ?>
                                    <p class="text-[10px] text-muted"><?php echo e($event->actor?->name ?? 'System'); ?></p>
                                </div>
                                <span class="whitespace-nowrap text-[10px] text-muted"><?php echo e(\App\Support\Format::datetime($event->created_at, $tz)); ?></span>
                            </li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h2 class="card-title">Run details</h2>
                <dl class="mt-3 space-y-2 text-[11px]">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Type</dt>
                        <dd class="font-medium text-ink"><?php echo e($run->isBulk() ? 'Bulk action' : 'Workflow'); ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Source</dt>
                        <dd class="font-medium text-ink"><?php echo e($run->sourceLabel()); ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Started by</dt>
                        <dd class="font-medium text-ink"><?php echo e($run->creator?->name ?? 'Scheduler'); ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Created</dt>
                        <dd class="font-medium text-ink"><?php echo e(\App\Support\Format::datetime($run->created_at, $tz)); ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Started</dt>
                        <dd class="font-medium text-ink"><?php echo e(\App\Support\Format::datetime($run->started_at, $tz)); ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Completed</dt>
                        <dd class="font-medium text-ink"><?php echo e(\App\Support\Format::datetime($run->completed_at, $tz)); ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Failure policy</dt>
                        <dd class="font-medium text-ink"><?php echo e($run->failurePolicy()->label()); ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Completion rule</dt>
                        <dd class="font-medium text-ink"><?php echo e($run->stepCompletion()->label()); ?></dd>
                    </div>
                </dl>

                <?php if($run->failure_reason): ?>
                    <div class="mt-3 rounded-lg border border-warning/40 bg-warning/5 p-2.5">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Stopped because</p>
                        <p class="mt-0.5 text-[11px] text-ink"><?php echo e($run->failure_reason); ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card card-pad">
                <h2 class="card-title">Configuration snapshot</h2>
                <p class="card-subtitle">Frozen when the run started; later edits do not rewrite it.</p>
                <dl class="mt-3 space-y-2 text-[11px]">
                    <?php if($actionSnapshot): ?>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Action</dt>
                            <dd class="text-right font-medium text-ink"><?php echo e($actionSnapshot['name'] ?? '—'); ?></dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Desired state</dt>
                            <dd class="text-right font-mono text-[10px] text-ink">
                                <?php $__currentLoopData = ($actionSnapshot['desired_state'] ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php echo e($key); ?>=<?php echo e(is_scalar($value) ? $value : json_encode($value)); ?><?php if(! $loop->last): ?>, <?php endif; ?>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </dd>
                        </div>
                    <?php endif; ?>
                    <?php if($workflowSnapshot): ?>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Workflow</dt>
                            <dd class="text-right font-medium text-ink"><?php echo e($workflowSnapshot['name'] ?? '—'); ?> v<?php echo e($workflowSnapshot['version'] ?? '—'); ?></dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Steps</dt>
                            <dd class="font-medium text-ink"><?php echo e($run->total_steps); ?></dd>
                        </div>
                    <?php endif; ?>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Target source</dt>
                        <dd class="font-medium text-ink"><?php echo e($run->target()?->label() ?? '—'); ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted"><?php echo e($run->isWorkflow() ? 'Snapshot steps' : 'Snapshot targets'); ?></dt>
                        <dd class="font-medium text-ink"><?php echo e($run->isWorkflow() ? $run->total_steps : count(is_array($run->target_snapshot) ? $run->target_snapshot : [])); ?></dd>
                    </div>
                </dl>

                <?php if($run->isWorkflow() && $steps): ?>
                    <div class="mt-3 border-t border-divider pt-3">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">Steps</p>
                        <ol class="mt-2 space-y-1.5">
                            <?php $__currentLoopData = $steps; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $position => $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <li class="flex items-start gap-2 text-[10.5px]">
                                    <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-blue-50 text-[9px] font-bold text-blue-700"><?php echo e($position); ?></span>
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium text-ink">
                                            <?php echo e(($step['type'] ?? 'action') === 'delay' ? 'Wait '.($step['delay_seconds'] ?? 0).'s' : ($step['name'] ?: ($step['action_name'] ?? (\App\Enums\ActionType::tryFrom((string) ($step['action_type'] ?? ''))?->label() ?? 'Action')))); ?>

                                        </span>
                                        <?php if(($step['type'] ?? 'action') !== 'delay'): ?>
                                            <span class="block text-muted">target: <?php echo e($step['target_type'] ?? '—'); ?></span>
                                        <?php endif; ?>
                                    </span>
                                </li>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </ol>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views/operations/runs/show.blade.php ENDPATH**/ ?>