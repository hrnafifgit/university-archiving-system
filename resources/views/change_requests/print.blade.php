<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>خلاصة طلب التعديل - {{ $req->reference_code }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @media print {
            @page { size: A4; margin: 0; }
            body { background: #fff !important; padding: 10mm !important; box-sizing: border-box !important; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 p-4 sm:p-8 font-['Cairo',sans-serif]">
@php
    $statusLabels = \App\Support\StaffConstants::CHANGE_REQUEST_STATUSES;
    $isOverdue = in_array($req->status, ['pending', 'in_review'], true)
        && $req->submitted_at
        && \Carbon\Carbon::parse($req->submitted_at)->lt(now()->subHours(48));
    $elapsedHours = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours($req->resolved_at ?? now()) : 0;
@endphp

<div class="max-w-3xl mx-auto mb-4 flex items-center justify-between gap-2 no-print text-xs">
    <x-button :href="route('change_requests.index')" variant="secondary" size="sm" class="px-3 rounded">
        ← العودة لسجل الطلبات
    </x-button>
    <x-button type="button" data-print-trigger onclick="window.uasTriggerPrint ? window.uasTriggerPrint(this) : window.print()" variant="primary" size="sm" class="px-4 rounded shadow-xs" icon="fa-solid fa-print ml-1">
        طباعة النموذج الرسمي
    </x-button>
</div>

<div class="max-w-3xl mx-auto bg-white border border-slate-300 rounded-lg p-6 sm:p-8 shadow-sm space-y-6">

    {{-- الترويسة الرسمية --}}
    <div class="flex items-center justify-between border-b-2 border-primary pb-4 gap-4">
        <div class="flex items-center gap-3">
            <x-university-logo class="w-14 h-14 shrink-0" />
            <div>
                <div class="text-xs font-bold text-slate-600">الجمهورية اليمنية</div>
                <div class="text-base font-black text-primary">جامعة إب — الشؤون الإدارية والأكاديمية</div>
                <div class="text-xs font-bold text-slate-500">وثيقة مراجعة واعتماد طلب تعديل بيانات كادر</div>
            </div>
        </div>
        <div class="text-left font-mono text-xs bg-slate-50 border border-slate-200 rounded px-3 py-2 shrink-0">
            <div>رقم الطلب: <strong>{{ $req->reference_code }}</strong></div>
            <div>الحالة: <strong>{{ $statusLabels[$req->status] ?? $req->status }}</strong></div>
            <div>المدة: <strong>{{ $elapsedHours }} ساعة</strong> @if($isOverdue)<span class="text-rose-600">(متجاوز SLA)</span>@endif</div>
        </div>
    </div>

    {{-- بيانات الكادر ومقدم الطلب --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-slate-50 border border-slate-200 rounded-lg p-3.5">
        <div><span class="text-slate-500">اسم الكادر:</span> <strong class="text-slate-900">{{ $req->employee?->full_name_ar ?? '—' }}</strong></div>
        <div><span class="text-slate-500">الرقم الوظيفي:</span> <strong class="font-mono">{{ $req->employee?->employee_number ?? '—' }}</strong></div>
        <div><span class="text-slate-500">الوحدة التنظيمية:</span> <strong>{{ $req->employee?->current_unit?->unit_name_ar ?? 'غير محدد' }}</strong></div>
        <div><span class="text-slate-500">نوع الطلب:</span> <strong>{{ $req->request_type_label }}</strong></div>
        <div><span class="text-slate-500">مقدم الطلب:</span> <strong class="font-mono">{{ $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—' }} ({{ $req->requestedBy?->roles->first()?->role_name ?? 'مستخدم' }})</strong></div>
        <div><span class="text-slate-500">تاريخ التقديم:</span> <strong class="font-mono">{{ $req->submitted_at?->format('Y-m-d H:i') ?? '—' }}</strong></div>
        <div><span class="text-slate-500">المرحلة الحالية:</span> <strong class="text-primary">{{ $req->current_stage_label }}</strong></div>
    </div>

    {{-- جدول مقارنة البيانات القديمة والمقترحة --}}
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
                @forelse($req->formatted_changes as $chg)
                    <tr>
                        <td class="p-2 border border-slate-300 font-bold bg-slate-50">{{ $chg['label'] }}</td>
                        <td class="p-2 border border-slate-300 text-slate-600">{{ $chg['old'] }}</td>
                        <td class="p-2 border border-slate-300 font-bold text-primary">{{ $chg['new'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="p-4 text-center text-slate-400">لا توجد حقول مهيكلة مسجلة.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @if($req->notes)
            <div class="mt-2 p-2.5 bg-amber-50/60 border border-amber-200 rounded text-xs">
                <strong>ملاحظات الطلب:</strong> {{ $req->notes }}
            </div>
        @endif
    </div>

    {{-- سجل المسار الزمني للموافقات --}}
    <div>
        <h2 class="text-xs font-extrabold text-slate-800 mb-2">مسار المراجعة والقرارات (Audit Timeline)</h2>
        <div class="space-y-2">
            @forelse($req->approvals->sortBy('acted_at') as $app)
                <div class="border border-slate-200 rounded-lg p-2.5 flex items-center justify-between gap-2 text-xs">
                    <div>
                        <span class="font-bold text-slate-900">{{ strtoupper($app->approval_level) }}</span>
                        <span class="mx-1 text-slate-300">|</span>
                        <span class="font-bold {{ $app->action === 'approved' ? 'text-emerald-700' : 'text-rose-700' }}">
                            {{ $app->action }}
                        </span>
                        @if($app->notes)
                            <div class="text-[11px] text-slate-600 mt-0.5">{{ $app->notes }}</div>
                        @endif
                    </div>
                    <div class="text-left font-mono text-[11px] text-slate-600 shrink-0">
                        <div>المعتمد: <strong>{{ $app->approver?->display_name ?? $app->approver?->username ?? '—' }}</strong></div>
                        <div>{{ $app->acted_at?->format('Y-m-d H:i') ?? '—' }}</div>
                    </div>
                </div>
            @empty
                <div class="p-4 text-center text-xs text-slate-400 border border-dashed border-slate-300 rounded-lg">
                    لم تُسجل قرارات مراجعة على هذا الطلب بعد.
                </div>
            @endforelse
        </div>
    </div>

    <div class="pt-4 border-t border-slate-200 flex items-center justify-between text-[11px] text-slate-500 font-mono">
        <span>طُبع من منظومة جامعة إب للأرشفة الذكية</span>
        <span>{{ now()->format('Y-m-d H:i:s') }}</span>
    </div>
</div>
</body>
</html>
