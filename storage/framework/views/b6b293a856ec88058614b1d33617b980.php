
<div class="rounded-xl border border-line bg-surface-soft/70 p-3.5" x-cloak>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <p class="text-[12px] font-semibold text-ink">
                Live Target Preview
                <span class="ml-1.5 badge badge-info" x-show="!previewLoading" x-text="(preview?.count ?? 0) + (preview?.truncated ? '+' : '') + ' AC(s)'"></span>
                <span class="ml-1.5 badge badge-unknown" x-show="previewLoading">Checking…</span>
            </p>
            <p class="mt-0.5 text-[10.5px] text-muted" x-text="preview?.behavior_note || 'Change any selection above to preview matching air conditioners.'"></p>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" @click="refreshPreview()" :disabled="previewLoading">
            <?php if (isset($component)) { $__componentOriginalce262628e3a8d44dc38fd1f3965181bc = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.icon','data' => ['name' => 'refresh','size' => 12]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'refresh','size' => 12]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $attributes = $__attributesOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__attributesOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc)): ?>
<?php $component = $__componentOriginalce262628e3a8d44dc38fd1f3965181bc; ?>
<?php unset($__componentOriginalce262628e3a8d44dc38fd1f3965181bc); ?>
<?php endif; ?> Preview targets
        </button>
    </div>

    <template x-if="previewError">
        <p class="mt-2.5 rounded-lg border border-danger/30 bg-danger/5 px-3 py-2 text-[11px] text-danger" x-text="previewError"></p>
    </template>

    <template x-if="!previewLoading && preview && preview.count === 0">
        <p class="mt-2.5 rounded-lg border border-warning/40 bg-warning/5 px-3 py-2 text-[11px] text-ink" x-text="preview.empty_reason || 'No air conditioners match this target.'"></p>
    </template>

    <template x-if="!previewLoading && preview && preview.count > 0">
        <div class="mt-3 space-y-2">
            <div class="flex flex-wrap gap-2 text-[10.5px]">
                <span class="badge badge-info" x-text="preview.dynamic ? 'Dynamic (re-evaluated at run start)' : 'Fixed manual list'"></span>
                <template x-if="preview.excluded_inactive_count > 0">
                    <span class="badge badge-warning" x-text="preview.excluded_inactive_count + ' inactive (will be skipped)'"></span>
                </template>
                <template x-if="preview.unassigned_device_count > 0">
                    <span class="badge badge-warning" x-text="preview.unassigned_device_count + ' without assigned device'"></span>
                </template>
                <template x-if="preview.ignored_ids && preview.ignored_ids.length > 0">
                    <span class="badge badge-danger" x-text="preview.ignored_ids.length + ' invalid/out-of-org ID(s) ignored'"></span>
                </template>
            </div>

            <div class="max-h-[210px] overflow-y-auto rounded-lg border border-divider bg-white">
                <table class="table text-[11px]">
                    <thead>
                        <tr>
                            <th>AC</th>
                            <th>Location</th>
                            <th>State</th>
                            <th>Connectivity</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="row in preview.targets" :key="row.id">
                            <tr>
                                <td>
                                    <span class="font-semibold text-ink" x-text="row.asset_code"></span>
                                    <span class="block text-[10px] text-muted" x-text="row.name + (row.status !== 'active' ? ' · ' + row.status : '')"></span>
                                </td>
                                <td class="max-w-[180px] truncate text-[10.5px] text-muted" x-text="row.location"></td>
                                <td class="whitespace-nowrap text-[10.5px]" x-text="row.power_state"></td>
                                <td class="whitespace-nowrap">
                                    <span class="badge"
                                          :class="row.connectivity_value === 'online' ? 'badge-online' : (row.connectivity_value === 'offline' ? 'badge-offline' : 'badge-unknown')"
                                          x-text="row.connectivity"></span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <p class="text-[10px] text-muted" x-show="preview.matched > preview.targets.length"
               x-text="'Showing first ' + preview.targets.length + ' of ' + preview.matched + ' matched AC(s).'"></p>
        </div>
    </template>
</div>
<?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views/operations/partials/_target-preview.blade.php ENDPATH**/ ?>