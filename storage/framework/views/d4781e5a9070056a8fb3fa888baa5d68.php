<?php $__env->startSection('title', 'جامعة إب - استيراد الكوادر من ملفات Excel'); ?>

<?php $__env->startSection('content'); ?>
<div class="flex-1 flex flex-col gap-3 min-h-0 overflow-y-auto pb-4">

    
    <div class="bg-white border border-slate-200 p-2.5 px-3 rounded-lg shadow-xs flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-extrabold text-slate-800 flex items-center gap-2">
            <i class="fa-solid fa-file-import text-primary"></i>
            استيراد الكادر (Excel / CSV)
        </span>

        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
            <a href="<?php echo e(route('employees.import.template')); ?>" class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-3 py-1.5 rounded-md text-xs flex items-center gap-1.5 transition">
                <i class="fa-solid fa-download"></i>
                <span>تنزيل القالب</span>
            </a>
            <a href="<?php echo e(route('employees.index')); ?>" class="bg-white hover:bg-slate-100 text-slate-700 font-bold px-3 py-1.5 rounded-md text-xs border border-slate-300 flex items-center gap-1.5 transition">
                <span>رجوع</span>
            </a>
        </div>
    </div>

    
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-3">
        <form method="POST" action="<?php echo e(route('employees.import.preview')); ?>" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-4 gap-2.5 items-end text-xs">
            <?php echo csrf_field(); ?>

            <div class="md:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">الملف <span class="text-rose-600">*</span></label>
                <input type="file" name="excel_file" required accept=".xlsx,.xlsm,.csv,.txt"
                       class="<?php echo \Illuminate\Support\Arr::toCssClasses(['w-full bg-slate-50 border border-slate-300 rounded-md p-1 text-xs file:py-1 file:px-3 file:bg-primary file:text-white file:border-0 file:rounded file:font-bold', 'border-rose-500' => $errors->has('excel_file')]); ?>">
                <?php $__errorArgs = ['excel_file'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">السجلات المطابقة</label>
                <select name="mode" class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 font-bold text-slate-700 focus:border-primary focus:outline-none">
                    <option value="skip_existing" <?php if(old('mode', $preview['mode'] ?? 'skip_existing') === 'skip_existing'): echo 'selected'; endif; ?>>تخطي الموجود</option>
                    <option value="update_existing" <?php if(old('mode', $preview['mode'] ?? '') === 'update_existing'): echo 'selected'; endif; ?>>تحديث الموجود</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">التصنيف الافتراضي</label>
                <select name="default_staff_type" class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 font-bold text-slate-700 focus:border-primary focus:outline-none">
                    <option value="">حسب الملف</option>
                    <option value="academic" <?php if(old('default_staff_type') === 'academic'): echo 'selected'; endif; ?>>أكاديمي</option>
                    <option value="administrative" <?php if(old('default_staff_type') === 'administrative'): echo 'selected'; endif; ?>>إداري</option>
                    <option value="dual" <?php if(old('default_staff_type') === 'dual'): echo 'selected'; endif; ?>>مزدوج</option>
                    <option value="hourly" <?php if(old('default_staff_type') === 'hourly'): echo 'selected'; endif; ?>>متعاقد</option>
                </select>
            </div>

            <div class="md:col-span-4 flex justify-end pt-2 border-t border-slate-100">
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded-md text-xs flex items-center gap-1.5 cursor-pointer transition">
                    <i class="fa-solid fa-magnifying-glass-chart"></i>
                    <span>فحص ومعاينة</span>
                </button>
            </div>
        </form>
    </div>

    
    <?php if(!empty($preview)): ?>
        <?php
            $stats = $preview['stats'];
            $canCommit = ($stats['valid_create'] + $stats['valid_update']) > 0;
        ?>

        <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="font-bold text-slate-800 ml-2">
                        نتيجة فحص: <span class="font-mono text-primary"><?php echo e($uploadedFilename ?? 'Excel'); ?></span>
                    </span>
                    <span class="px-2.5 py-1 rounded bg-slate-100 border border-slate-200 font-bold">الإجمالي: <span class="font-mono"><?php echo e($stats['total']); ?></span></span>
                    <span class="px-2.5 py-1 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold">إضافة جديدة: <span class="font-mono"><?php echo e($stats['valid_create']); ?></span></span>
                    <span class="px-2.5 py-1 rounded bg-blue-50 text-blue-800 border border-blue-200 font-bold">تحديث قائم: <span class="font-mono"><?php echo e($stats['valid_update']); ?></span></span>
                    <span class="px-2.5 py-1 rounded bg-amber-50 text-amber-800 border border-amber-200 font-bold">تخطي: <span class="font-mono"><?php echo e($stats['skipped']); ?></span></span>
                    <span class="px-2.5 py-1 rounded bg-rose-50 text-rose-800 border border-rose-200 font-bold">أخطاء: <span class="font-mono"><?php echo e($stats['errors']); ?></span></span>
                </div>

                <?php if($canCommit): ?>
                    <form method="POST" action="<?php echo e(route('employees.import.commit')); ?>" onsubmit="return confirm('تأكيد حفظ السجلات الصالحة في قاعدة البيانات؟')">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="import_token" value="<?php echo e($preview['token']); ?>">
                        <button type="submit" class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-5 py-2 rounded-md text-xs flex items-center gap-2 shadow-sm cursor-pointer transition">
                            <i class="fa-solid fa-check-double text-emerald-200"></i>
                            <span>اعتماد وحفظ السجلات الصالحة (<?php echo e($stats['valid_create'] + $stats['valid_update']); ?>)</span>
                        </button>
                    </form>
                <?php else: ?>
                    <span class="text-xs font-bold text-rose-700 bg-rose-50 border border-rose-200 px-3 py-1.5 rounded">
                        لا توجد سجلات صالحة للحفظ؛ يرجى تصحيح الأخطاء وإعادة الرفع.
                    </span>
                <?php endif; ?>
            </div>

            <!-- بطاقات المعاينة للهاتف -->
            <div class="md:hidden space-y-2.5">
                <?php $__currentLoopData = $preview['rows']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $p = $row['payload'];
                        $act = $row['action'];
                        $badge = match($act) {
                            'create' => ['bg-emerald-50 text-emerald-800 border-emerald-200', 'إضافة جديدة'],
                            'update' => ['bg-blue-50 text-blue-800 border-blue-200', 'تحديث'],
                            'skip' => ['bg-amber-50 text-amber-800 border-amber-200', 'تخطي'],
                            default => ['bg-rose-50 text-rose-800 border-rose-200', 'مرفوض'],
                        };
                    ?>
                    <div class="border border-slate-200 rounded-lg p-2.5 bg-slate-50/40 text-xs space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-extrabold text-slate-900 truncate"><?php echo e($p['full_name_ar'] ?: '—'); ?></span>
                            <span class="px-2 py-0.5 rounded border text-[10px] font-bold shrink-0 <?php echo e($badge[0]); ?>"><?php echo e($badge[1]); ?> (#<?php echo e($row['line']); ?>)</span>
                        </div>
                        <div class="grid grid-cols-2 gap-1.5 text-[11px] text-slate-700">
                            <div><span class="text-slate-400">الرقم:</span> <strong class="font-mono"><?php echo e($p['employee_number'] ?? 'تلقائي'); ?></strong></div>
                            <div><span class="text-slate-400">التصنيف:</span> <strong><?php echo e(!empty($p['subtypes']) ? implode(' + ', $p['subtypes']) : '—'); ?></strong></div>
                            <div class="col-span-2"><span class="text-slate-400">الجهة:</span> <strong><?php echo e(collect([$p['faculty'], $p['department']])->filter()->implode(' / ') ?: 'الجامعة'); ?></strong></div>
                        </div>
                        <div class="text-[11px] <?php echo e(!empty($row['errors']) ? 'text-rose-700 font-bold' : 'text-emerald-700'); ?>">
                            <?php echo e(!empty($row['errors']) ? implode(' • ', $row['errors']) : 'سجل سليم وجاهز'); ?>

                        </div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>

            <div class="hidden md:block overflow-x-auto max-h-[430px] border border-slate-200 rounded-md">
                <table class="w-full text-right text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 sticky top-0 text-[11px]">
                        <tr>
                            <th class="p-2 text-center w-14">السطر</th>
                            <th class="p-2 text-center w-28">الإجراء</th>
                            <th class="p-2 font-mono">الرقم الوظيفي</th>
                            <th class="p-2">الاسم الكامل</th>
                            <th class="p-2">التصنيف (ISA)</th>
                            <th class="p-2">الكلية / القسم</th>
                            <th class="p-2">الرتبة / المسمى</th>
                            <th class="p-2">ملاحظات التحقق</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php $__currentLoopData = $preview['rows']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php
                                $p = $row['payload'];
                                $act = $row['action'];
                                $badge = match($act) {
                                    'create' => ['bg-emerald-50 text-emerald-800 border-emerald-200', 'إضافة جديدة'],
                                    'update' => ['bg-blue-50 text-blue-800 border-blue-200', 'تحديث'],
                                    'skip' => ['bg-amber-50 text-amber-800 border-amber-200', 'تخطي'],
                                    default => ['bg-rose-50 text-rose-800 border-rose-200', 'مرفوض'],
                                };
                            ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-2 text-center font-mono text-slate-500"><?php echo e($row['line']); ?></td>
                                <td class="p-2 text-center">
                                    <span class="px-2 py-0.5 rounded border text-[10.5px] font-bold <?php echo e($badge[0]); ?>"><?php echo e($badge[1]); ?></span>
                                </td>
                                <td class="p-2 font-mono text-slate-700"><?php echo e($p['employee_number'] ?? 'تلقائي'); ?></td>
                                <td class="p-2 font-bold text-slate-900"><?php echo e($p['full_name_ar'] ?: '—'); ?></td>
                                <td class="p-2 text-slate-700"><?php echo e(!empty($p['subtypes']) ? implode(' + ', $p['subtypes']) : '—'); ?></td>
                                <td class="p-2 text-slate-700"><?php echo e(collect([$p['faculty'], $p['department']])->filter()->implode(' / ') ?: 'الجامعة'); ?></td>
                                <td class="p-2 text-slate-700"><?php echo e(collect([$p['academic_rank'], $p['job_title']])->filter()->implode(' / ') ?: '—'); ?></td>
                                <td class="p-2 text-rose-700 font-medium">
                                    <?php echo e(!empty($row['errors']) ? implode(' • ', $row['errors']) : 'سجل سليم وجاهز'); ?>

                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/import.blade.php ENDPATH**/ ?>