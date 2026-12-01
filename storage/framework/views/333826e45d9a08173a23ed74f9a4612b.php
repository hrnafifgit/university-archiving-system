<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>نموذج عقد متعاقد — <?php echo e($employee->full_name_ar); ?></title>
    <style>
        @page { size: A4; margin: 16mm; }
        body { font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif; color: #0f172a; margin: 0; padding: 24px; background: #f8fafc; line-height: 1.7; font-size: 13px; }
        .sheet { max-width: 800px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 28px 34px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06); }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0a6168; padding-bottom: 14px; margin-bottom: 18px; }
        .header h1 { margin: 0; font-size: 18px; color: #0a6168; }
        .header .sub { font-size: 12px; color: #475569; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-weight: 700; font-size: 11px; }
        .badge-active { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .badge-expired { background: #fff1f2; color: #9f1239; border: 1px solid #fecdd3; }
        table { width: 100%; border-collapse: collapse; margin: 14px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: right; }
        th { background: #f1f5f9; width: 32%; color: #334155; font-weight: 700; }
        .clauses { margin-top: 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 16px; }
        .clauses h3 { margin: 0 0 6px; font-size: 13px; color: #0a6168; }
        .signs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 34px; text-align: center; font-weight: 700; }
        .signs .line { margin-top: 42px; border-top: 1px dashed #94a3b8; padding-top: 6px; font-weight: 400; color: #475569; font-size: 11px; }
        .actions { max-width: 800px; margin: 0 auto 12px; display: flex; justify-content: space-between; }
        .btn { background: #0a6168; color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 12px; }
        .btn-sec { background: #e2e8f0; color: #1e293b; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; border: 0; padding: 0; }
            .actions { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="<?php echo e(route('employees.show', $employee->employee_id)); ?>" class="btn btn-sec">العودة لملف المتعاقد</a>
        <button type="button" onclick="window.print()" class="btn">طباعة / حفظ بصيغة PDF</button>
    </div>

    <?php
        $unit = $employee->current_unit;
        $parentUnit = $unit?->parent?->unit_name_ar;
        $wageSystemLabel = $contract->normalized_wage_system === 'monthly' ? 'أجر شهري مقطوع' : 'أجر بالساعة التدريسية/العملية';
        $estimatedMonthlyDue = $contract->estimated_monthly_due;
    ?>

    <div class="sheet">
        <div class="header">
            <div>
                <div class="sub">الجمهورية اليمنية — وزارة التعليم العالي والبحث العلمي</div>
                <h1>جامعة إب — نموذج عقد عمل متعاقد</h1>
                <div class="sub">رقم العقد: <strong><?php echo e($contract->contract_number ?: '—'); ?></strong></div>
            </div>
            <div style="text-align:left">
                <?php if($contract->contract_status === 'active'): ?>
                    <span class="badge badge-active">ساري المفعول</span>
                <?php elseif($contract->contract_status === 'upcoming'): ?>
                    <span class="badge" style="background:#e0f2fe;color:#075985;border:1px solid #bae6fd;">قادم (يبدأ <?php echo e($contract->contract_start_date?->format('Y-m-d')); ?>)</span>
                <?php else: ?>
                    <span class="badge badge-expired">منتهي المفعول</span>
                <?php endif; ?>
                <div class="sub" style="margin-top:6px;">تاريخ الطباعة: <?php echo e(now()->format('Y-m-d')); ?></div>
            </div>
        </div>

        <table>
            <tr>
                <th>الاسم الكامل للطرف الثاني (المتعاقد)</th>
                <td><strong><?php echo e($employee->full_name_ar); ?></strong></td>
            </tr>
            <tr>
                <th>رقم البطاقة الشخصية / الهوية</th>
                <td><?php echo e($employee->national_id ?? '—'); ?></td>
            </tr>
            <tr>
                <th>رقم الهاتف / العنوان</th>
                <td><?php echo e($employee->phone_number ?? '—'); ?><?php echo e($employee->address ? ' — ' . $employee->address : ''); ?></td>
            </tr>
            <tr>
                <th>الجهة / الكلية والقسم</th>
                <td><?php echo e($parentUnit ? $parentUnit . ' / ' : ''); ?><?php echo e($unit?->unit_name_ar ?? 'جامعة إب'); ?></td>
            </tr>
            <tr>
                <th>تصنيف الوظيفة / التخصص</th>
                <td><?php echo e($employee->hourlyContractor?->job_classification ?? 'غير محدد'); ?><?php echo e($employee->exactSpecialization ? ' — ' . $employee->exactSpecialization->specialization_name_ar : ''); ?></td>
            </tr>
            <tr>
                <th>تاريخ التعاقد الأول مع الجامعة</th>
                <td><?php echo e($employee->hourlyContractor?->first_contract_date?->format('Y-m-d') ?? $contract->contract_start_date?->format('Y-m-d') ?? '—'); ?></td>
            </tr>
            <tr>
                <th>نظام الأجر والأجر المعتمد</th>
                <td><?php echo e($wageSystemLabel); ?> — <strong><?php echo e($contract->approved_wage !== null ? number_format((float) $contract->approved_wage, 2) : 'يُحدد وفق اللائحة المالية'); ?></strong></td>
            </tr>
            <tr>
                <th>العبء / الساعات الأسبوعية</th>
                <td><?php echo e($contract->weekly_hours ? $contract->weekly_hours . ' ساعة أسبوعياً' : 'وفق الجدول المعتمد'); ?></td>
            </tr>
            <?php if($estimatedMonthlyDue !== null): ?>
            <tr>
                <th>المستحق الشهري <?php echo e($contract->normalized_wage_system === 'monthly' ? 'المقطوع' : 'التقديري (4 أسابيع)'); ?></th>
                <td><strong><?php echo e(number_format($estimatedMonthlyDue, 2)); ?></strong></td>
            </tr>
            <?php endif; ?>
            <tr>
                <th>مدة سريان العقد</th>
                <td>من تاريخ <strong><?php echo e($contract->contract_start_date?->format('Y-m-d') ?? '—'); ?></strong> إلى تاريخ <strong><?php echo e($contract->contract_end_date?->format('Y-m-d') ?? 'مفتوح / غير محدد'); ?></strong></td>
            </tr>
            <?php if($contract->notes): ?>
            <tr>
                <th>ملاحظات وشروط إضافية</th>
                <td><?php echo e($contract->notes); ?></td>
            </tr>
            <?php endif; ?>
        </table>

        <div class="clauses">
            <h3>أحكام عامة للعقد</h3>
            <p style="margin:0;">
                يلتزم الطرف الثاني بأداء المهام الموكلة إليه في الجهة المحددة أعلاه وفق اللوائح والأنظمة النافذة في جامعة إب، وتُصرف المستحقات المالية بناءً على كشوفات التنفيذ والمتابعة المعتمدة وحالة سريان العقد في النظام الإلكتروني.
            </p>
        </div>

        <div class="signs">
            <div>
                الطرف الثاني (المتعاقد)
                <div class="line">الاسم والتوقيع</div>
            </div>
            <div>
                الجهة المختصة (الموارد البشرية / الأكاديمية)
                <div class="line">المراجعة والتأكيد</div>
            </div>
            <div>
                اعتماد رئاسة الجامعة / الأمانة العامة
                <div class="line">الختم والتوقيع الرسمي</div>
            </div>
        </div>
    </div>
</body>
</html>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\employees\contract_print.blade.php ENDPATH**/ ?>