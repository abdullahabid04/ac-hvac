<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames((['title', 'subtitle' => null]));

foreach ($attributes->all() as $__key => $__value) {
    if (in_array($__key, $__propNames)) {
        $$__key = $$__key ?? $__value;
    } else {
        $__newAttributes[$__key] = $__value;
    }
}

$attributes = new \Illuminate\View\ComponentAttributeBag($__newAttributes);

unset($__propNames);
unset($__newAttributes);

foreach (array_filter((['title', 'subtitle' => null]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<div <?php echo e($attributes->merge(['class' => 'mb-4 flex flex-wrap items-start justify-between gap-3'])); ?>>
    <div class="min-w-0">
        <h1 class="page-title"><?php echo e($title); ?></h1>
        <?php if($subtitle): ?>
            <p class="page-subtitle"><?php echo e($subtitle); ?></p>
        <?php endif; ?>
    </div>
    <?php if(isset($actions)): ?>
        <div class="flex flex-wrap items-center gap-2">
            <?php echo e($actions); ?>

        </div>
    <?php endif; ?>
</div>
<?php /**PATH D:\PROJECTS\WebApps\ac-hvac\resources\views\components\page-header.blade.php ENDPATH**/ ?>