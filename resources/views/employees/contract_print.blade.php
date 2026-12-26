<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>نموذج عقد متعاقد — {{ $employee->full_name_ar }}</title>
    <style>
        @page { size: A4; margin: 0; }
        body { font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif; color: #0f172a; margin: 0; padding: 24px; background: #f8fafc; line-height: 1.7; font-size: 13px; }
        .sheet { max-width: 800px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 28px 34px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06); }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #14532d; padding-bottom: 14px; margin-bottom: 18px; }
        .header h1 { margin: 0; font-size: 18px; color: #14532d; }
        .header .sub { font-size: 12px; color: #475569; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-weight: 700; font-size: 11px; }
        .badge-active { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .badge-expired { background: #fff1f2; color: #9f1239; border: 1px solid #fecdd3; }
        table { width: 100%; border-collapse: collapse; margin: 14px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: right; }
        th { background: #f1f5f9; width: 32%; color: #334155; font-weight: 700; }
        .clauses { margin-top: 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 16px; }
        .clauses h3 { margin: 0 0 6px; font-size: 13px; color: #14532d; }
        .signs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 34px; text-align: center; font-weight: 700; }
        .signs .line { margin-top: 42px; border-top: 1px dashed #94a3b8; padding-top: 6px; font-weight: 400; color: #475569; font-size: 11px; }
        .actions { max-width: 800px; margin: 0 auto 12px; display: flex; justify-content: space-between; }
        .btn { background: #14532d; color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 12px; }
        .btn-sec { background: #e2e8f0; color: #1e293b; }
        @media print {
            body { background: #fff; padding: 14mm !important; box-sizing: border-box; }
            .sheet { box-shadow: none; border: 0; padding: 0; }
            .actions { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ route('employees.show', $employee->employee_id) }}" class="btn btn-sec">العودة لملف المتعاقد</a>
        <button type="button" data-print-trigger onclick="window.uasSafePrint(this)" class="btn">طباعة / حفظ بصيغة PDF</button>
    </div>

    @php
        $unit = $employee->current_unit;
        $parentUnit = $unit?->hierarchyPath();
    @endphp

    <div class="sheet">
        <div class="header">
            <div>
                <div class="sub">الجمهورية اليمنية — وزارة التعليم العالي والبحث العلمي</div>
                <h1>جامعة إب — نموذج عقد عمل متعاقد</h1>
                <div class="sub">رقم العقد: <strong>{{ $contract->contract_number ?: '—' }}</strong></div>
            </div>
            <div style="text-align:left">
                @if($contract->contract_status === 'active')
                    <span class="badge badge-active">ساري المفعول</span>
                @elseif($contract->contract_status === 'upcoming')
                    <span class="badge" style="background:#e0f2fe;color:#075985;border:1px solid #bae6fd;">قادم (يبدأ {{ $contract->contract_start_date?->format('Y-m-d') }})</span>
                @else
                    <span class="badge badge-expired">منتهي المفعول</span>
                @endif
                <div class="sub" style="margin-top:6px;">تاريخ الطباعة: {{ now()->format('Y-m-d') }}</div>
            </div>
        </div>

        <table>
            <tr>
                <th>الاسم الكامل للطرف الثاني (المتعاقد)</th>
                <td><strong>{{ $employee->full_name_ar }}</strong></td>
            </tr>
            <tr>
                <th>رقم البطاقة الشخصية / الهوية</th>
                <td>{{ $employee->national_id ?? '—' }}</td>
            </tr>
            <tr>
                <th>رقم الهاتف / العنوان</th>
                <td>{{ $employee->phone_number ?? '—' }}{{ $employee->address ? ' — ' . $employee->address : '' }}</td>
            </tr>
            <tr>
                <th>الجهة / الكلية والقسم</th>
                <td>{{ $parentUnit ?: 'جامعة إب' }}</td>
            </tr>
            <tr>
                <th>تصنيف الوظيفة / التخصص</th>
                <td>{{ $employee->hourlyContractor ? \App\Support\StaffConstants::hourlyClassificationLabel($employee->hourlyContractor->job_classification) : 'غير محدد' }}{{ $employee->exactSpecialization ? ' — ' . $employee->exactSpecialization->specialization_name_ar : '' }}</td>
            </tr>
            <tr>
                <th>تاريخ التعاقد الأول مع الجامعة</th>
                <td>{{ $employee->hourlyContractor?->first_contract_date?->format('Y-m-d') ?? $contract->contract_start_date?->format('Y-m-d') ?? '—' }}</td>
            </tr>
            <tr>
                <th>العبء / الساعات الأسبوعية</th>
                <td>{{ $contract->weekly_hours ? $contract->weekly_hours . ' ساعة أسبوعياً' : 'وفق الجدول المعتمد' }}</td>
            </tr>
            <tr>
                <th>مدة سريان العقد</th>
                <td>من تاريخ <strong>{{ $contract->contract_start_date?->format('Y-m-d') ?? '—' }}</strong> إلى تاريخ <strong>{{ $contract->contract_end_date?->format('Y-m-d') ?? 'مفتوح / غير محدد' }}</strong></td>
            </tr>
            @if($contract->notes)
            <tr>
                <th>ملاحظات وشروط إضافية</th>
                <td>{{ $contract->notes }}</td>
            </tr>
            @endif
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
    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            var printing = false;
            var timer = null;
            var nativePrint = window.print.bind(window);
            function setLocked(locked) {
                document.querySelectorAll('[data-print-trigger]').forEach(function (btn) {
                    btn.disabled = locked;
                    btn.setAttribute('aria-busy', locked ? 'true' : 'false');
                    btn.style.opacity = locked ? '0.6' : '';
                    btn.style.pointerEvents = locked ? 'none' : '';
                });
            }
            function unlock() {
                printing = false;
                if (timer) { clearTimeout(timer); timer = null; }
                setLocked(false);
            }
            window.uasSafePrint = function () {
                if (printing) return;
                printing = true;
                setLocked(true);
                try { nativePrint(); } finally {
                    timer = setTimeout(unlock, 2500);
                }
            };
            window.print = window.uasSafePrint;
            window.addEventListener('beforeprint', function () { printing = true; setLocked(true); });
            window.addEventListener('afterprint', unlock);
            window.addEventListener('pageshow', unlock);
        })();
    </script>
</body>
</html>
