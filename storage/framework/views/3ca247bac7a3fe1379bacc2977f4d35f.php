<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'prefix',
    'colleges',
    'statuses' => null,
    'includeStatus' => true,
    'startDateLabel' => 'تاريخ المباشرة / التعيين *',
    'startDateName' => 'start_date',
]));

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

foreach (array_filter(([
    'prefix',
    'colleges',
    'statuses' => null,
    'includeStatus' => true,
    'startDateLabel' => 'تاريخ المباشرة / التعيين *',
    'startDateName' => 'start_date',
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 bg-slate-50 border border-slate-200 rounded-lg p-3">
    <div>
        <label class="block text-[11px] font-bold text-slate-700 mb-1">الجهة / الكلية / المركز</label>
        <select id="<?php echo e($prefix); ?>_faculty_select"
                onchange="filterDeptSelect('<?php echo e($prefix); ?>_faculty_select', '<?php echo e($prefix); ?>_dept_select');"
                class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs text-slate-800 font-bold focus:border-primary focus:outline-none">
            <option value="">-- اختر الجهة العليا --</option>
            <?php $__currentLoopData = $colleges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($col->organizational_unit_id); ?>"><?php echo e($col->unit_name_ar); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
    </div>

    <div>
        <label class="block text-[11px] font-bold text-slate-700 mb-1">القسم / الوحدة الإدارية *</label>
        <select id="<?php echo e($prefix); ?>_dept_select"
                name="organizational_unit_id"
                data-canonical-name="organizational_unit_id"
                data-required="true"
                class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs text-slate-800 font-bold focus:border-primary focus:outline-none">
            <option value="">-- اختر القسم / الجهة المباشرة --</option>
            <?php $__currentLoopData = $colleges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($col->organizational_unit_id); ?>" data-parent="<?php echo e($col->organizational_unit_id); ?>" data-self="1">
                    <?php echo e($col->unit_name_ar); ?> (عام)
                </option>
                <?php $__currentLoopData = $col->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dept): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($dept->organizational_unit_id); ?>" data-parent="<?php echo e($col->organizational_unit_id); ?>">
                        <?php echo e($col->unit_name_ar); ?> — <?php echo e($dept->unit_name_ar); ?>

                    </option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
    </div>

    <?php if($includeStatus && $statuses): ?>
        <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">الحالة الوظيفية *</label>
            <select id="<?php echo e($prefix); ?>_status_select"
                    name="employment_status_id"
                    data-canonical-name="employment_status_id"
                    data-required="true"
                    class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs text-slate-800 font-bold focus:border-primary focus:outline-none">
                <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $st): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($st->employment_status_id); ?>"><?php echo e($st->status_name_ar); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1"><?php echo e($startDateLabel); ?></label>
            <input type="date"
                   id="<?php echo e($prefix); ?>_start_date"
                   name="<?php echo e($startDateName); ?>"
                   data-canonical-name="<?php echo e($startDateName); ?>"
                   data-required="true"
                   value="<?php echo e(old($startDateName, date('Y-m-d'))); ?>"
                   class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs font-mono text-slate-800 focus:border-primary focus:outline-none">
        </div>
    <?php else: ?>
        <div class="md:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ بداية العقد *</label>
                <input type="date"
                       id="<?php echo e($prefix); ?>_contract_start"
                       name="contract_start_date"
                       data-canonical-name="contract_start_date"
                       data-required="true"
                       value="<?php echo e(old('contract_start_date', date('Y-m-d'))); ?>"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs font-mono text-slate-800 focus:border-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ انتهاء العقد</label>
                <input type="date"
                       id="<?php echo e($prefix); ?>_contract_end"
                       name="contract_end_date"
                       data-canonical-name="contract_end_date"
                       value="<?php echo e(old('contract_end_date')); ?>"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs font-mono text-slate-800 focus:border-primary focus:outline-none">
            </div>
        </div>
    <?php endif; ?>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\employees\partials\_unit_cascade.blade.php ENDPATH**/ ?>