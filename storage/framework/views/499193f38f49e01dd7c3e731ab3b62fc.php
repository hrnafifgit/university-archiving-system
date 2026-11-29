<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>خلاصة طلب التعديل - <?php echo e($req->reference_code); ?></title>
    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
    <style>
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            @page { size: A4; margin: 10mm; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 p-4 sm:p-8 font-['Cairo',sans-serif]">
<?php
    $catLabels = \App\Support\StaffConstants::CHANGE_REQUEST_CATEGORIES;
    $statusLabels = \App\Support\StaffConstants::CHANGE_REQUEST_STATUSES;
    $isOverdue = in_array($req->status, ['pending', 'in_review'], true)
        && $req->submitted_at
        && \Carbon\Carbon::parse($req->submitted_at)->lt(now()->subHours(48));
    $elapsedHours = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours($req->resolved_at ?? now()) : 0;
?>

<div class="max-w-3xl mx-auto mb-4 flex items-center justify-between gap-2 no-print text-xs">
    <a href="<?php echo e(route('change_requests.index')); ?>" class="px-3 py-1.5 rounded bg-white border border-slate-300 text-slate-700 font-bold hover:bg-slate-50">
        ← العودة لسجل الطلبات
    </a>
    <button type="button" onclick="window.print()" class="px-4 py-1.5 rounded bg-primary text-white font-bold hover:bg-primary-dark cursor-pointer shadow-xs">
        <i class="fa-solid fa-print ml-1"></i> طباعة النموذج الرسمي
    </button>
</div>

<div class="max-w-3xl mx-auto bg-white border border-slate-300 rounded-lg p-6 sm:p-8 shadow-sm space-y-6">

    
    <div class="flex items-center justify-between border-b-2 border-primary pb-4 gap-4">
        <div class="flex items-center gap-3">
            <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'w-14 h-14 shrink-0']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'w-14 h-14 shrink-0']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $attributes = $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $component = $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
            <div>
                <div class="text-xs font-bold text-slate-600">الجمهورية اليمنية</div>
                <div class="text-base font-black text-primary">جامعة إب — الشؤون الإدارية والأكاديمية</div>
                <div class="text-xs font-bold text-slate-500">وثيقة مراجعة واعتماد طلب تعديل بيانات كادر</div>
            </div>
        </div>
        <div class="text-left font-mono text-xs bg-slate-50 border border-slate-200 rounded px-3 py-2 shrink-0">
            <div>رقم الطلب: <strong><?php echo e($req->reference_code); ?></strong></div>
            <div>الحالة: <strong><?php echo e($statusLabels[$req->status] ?? $req->status); ?></strong></div>
            <div>المدة: <strong><?php echo e($elapsedHours); ?> ساعة</strong> <?php if($isOverdue): ?><span class="text-rose-600">(متجاوز SLA)</span><?php endif; ?></div>
        </div>
    </div>

    
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-slate-50 border border-slate-200 rounded-lg p-3.5">
        <div><span class="text-slate-500">اسم الكادر:</span> <strong class="text-slate-900"><?php echo e($req->employee?->full_name_ar ?? '—'); ?></strong></div>
        <div><span class="text-slate-500">الرقم الوظيفي:</span> <strong class="font-mono"><?php echo e($req->employee?->employee_number ?? '—'); ?></strong></div>
        <div><span class="text-slate-500">الوحدة التنظيمية:</span> <strong><?php echo e($req->employee?->current_unit?->unit_name_ar ?? 'غير محدد'); ?></strong></div>
        <div><span class="text-slate-500">فئة التعديل:</span> <strong><?php echo e($catLabels[$req->change_category] ?? $req->change_category); ?></strong></div>
        <div><span class="text-slate-500">نوع الطلب:</span> <strong><?php echo e($req->request_type_label); ?></strong></div>
        <div><span class="text-slate-500">الجهة المختصة:</span> <strong><?php echo e($req->competent_authority_label); ?></strong></div>
        <div><span class="text-slate-500">قناة الطلب:</span> <strong><?php echo e($req->request_channel_label); ?></strong></div>
        <div><span class="text-slate-500">مقدم الطلب:</span> <strong class="font-mono"><?php echo e($req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—'); ?> (<?php echo e($req->requestedBy?->roles->first()?->role_name_ar ?? 'مستخدم'); ?>)</strong></div>
        <div><span class="text-slate-500">تاريخ التقديم:</span> <strong class="font-mono"><?php echo e($req->submitted_at?->format('Y-m-d H:i') ?? '—'); ?></strong></div>
        <div><span class="text-slate-500">المرحلة الحالية:</span> <strong class="text-primary"><?php echo e($req->current_stage_label); ?></strong></div>
    </div>

    
    <div>
        <h2 class="text-xs font-extrabold text-slate-800 mb-2">تفاصيل الحقول والتعديلات المطلوبة</h2>
        <table class="w-full text-right text-xs border border-slate-300 border-collapse">
            <thead class="bg-slate-100 text-slate-800 font-bold">
                <tr>
                    <th class="p-2 border border-slate-300 w-1/4">الحقل / البيان</th>
                    <th class="p-2 border border-slate-300 w-3/8">القيمة السابقة</th>
                    <th class="p-2 border border-slate-300 w-3/8">القيمة المقترحة الجديدة</th>
                </tr>
            </thead>
            <tbody>
                <?php $__empty_1 = true; $__currentLoopData = (array) $req->requested_values; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field => $newVal): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php $oldVal = ((array) $req->old_values)[$field] ?? '—'; ?>
                    <tr>
                        <td class="p-2 border border-slate-300 font-mono font-bold bg-slate-50"><?php echo e($field); ?></td>
                        <td class="p-2 border border-slate-300 text-slate-600"><?php echo e(is_array($oldVal) ? json_encode($oldVal, JSON_UNESCAPED_UNICODE) : $oldVal); ?></td>
                        <td class="p-2 border border-slate-300 font-bold text-primary"><?php echo e(is_array($newVal) ? json_encode($newVal, JSON_UNESCAPED_UNICODE) : $newVal); ?></td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <tr>
                        <td colspan="3" class="p-4 text-center text-slate-400">لا توجد حقول مهيكلة مسجلة.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php if($req->notes): ?>
            <div class="mt-2 p-2.5 bg-amber-50/60 border border-amber-200 rounded text-xs">
                <strong>ملاحظات الطلب:</strong> <?php echo e($req->notes); ?>

            </div>
        <?php endif; ?>
        <?php if($req->rejection_reason): ?>
            <div class="mt-2 p-2.5 bg-rose-50 border border-rose-200 rounded text-xs text-rose-800">
                <strong>سبب الرفض:</strong> <?php echo e($req->rejection_reason); ?>

            </div>
        <?php endif; ?>
    </div>

    
    <div>
        <h2 class="text-xs font-extrabold text-slate-800 mb-2">مسار المراجعة والتوقيعات الرقمية (Audit Timeline)</h2>
        <div class="space-y-2">
            <?php $__empty_1 = true; $__currentLoopData = $req->approvals->sortBy('acted_at'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $app): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="border border-slate-200 rounded-lg p-2.5 flex items-center justify-between gap-2 text-xs">
                    <div>
                        <span class="font-bold text-slate-900"><?php echo e(strtoupper($app->approval_level)); ?></span>
                        <span class="mx-1 text-slate-300">|</span>
                        <span class="font-bold <?php echo e($app->action === 'approved' ? 'text-emerald-700' : 'text-rose-700'); ?>">
                            <?php echo e($app->action); ?>

                        </span>
                        <?php if($app->notes): ?>
                            <div class="text-[11px] text-slate-600 mt-0.5"><?php echo e($app->notes); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="text-left font-mono text-[11px] text-slate-600 shrink-0">
                        <div>التوقيع: <strong><?php echo e($app->digital_signature ?: ($app->approver?->username ?? '—')); ?></strong></div>
                        <div><?php echo e($app->acted_at?->format('Y-m-d H:i') ?? '—'); ?></div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="p-4 text-center text-xs text-slate-400 border border-dashed border-slate-300 rounded-lg">
                    لم تُسجل قرارات مراجعة على هذا الطلب بعد.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="pt-4 border-t border-slate-200 flex items-center justify-between text-[11px] text-slate-500 font-mono">
        <span>طُبع من منظومة جامعة إب للأرشفة الذكية</span>
        <span><?php echo e(now()->format('Y-m-d H:i:s')); ?></span>
    </div>
</div>
</body>
</html>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/change_requests/print.blade.php ENDPATH**/ ?>