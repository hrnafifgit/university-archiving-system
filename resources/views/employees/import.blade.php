@extends('layouts.app')

@section('title', 'جامعة إب - استيراد الكوادر من ملفات Excel')

@section('content')
<div class="flex-1 flex flex-col gap-2.5 min-h-0 overflow-y-auto pb-3 lg:pb-4">

    {{-- شريط الإجراءات --}}
    <div class="bg-white border border-slate-200 p-2.5 px-3 rounded-lg shadow-xs flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-extrabold text-slate-800 flex items-center gap-2">
            <i class="fa-solid fa-file-import text-primary"></i>
            استيراد الكادر (Excel / CSV)
        </span>

        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
            <x-button :href="route('employees.import.template')" variant="success" size="sm" class="px-3" icon="fa-solid fa-download">
                تنزيل القالب
            </x-button>
            <x-button :href="route('employees.index')" variant="secondary" size="sm" class="px-3 hover:bg-slate-100">
                رجوع
            </x-button>
        </div>
    </div>

    {{-- نموذج رفع الملف للمعاينة --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-3">
        <form method="POST" action="{{ route('employees.import.preview') }}" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-4 gap-2.5 items-end text-xs">
            @csrf

            <div class="md:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">الملف <span class="text-rose-600">*</span></label>
                <input type="file" name="excel_file" required accept=".xlsx,.csv,.txt"
                       @class(['w-full bg-slate-50 border border-slate-300 rounded-md p-1 text-xs file:py-1 file:px-3 file:bg-primary file:text-white file:border-0 file:rounded file:font-bold', 'border-rose-500' => $errors->has('excel_file')])>
                @error('excel_file')<p class="text-2xs text-rose-600 mt-0.5">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">السجلات المطابقة</label>
                <select name="mode" class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 font-bold text-slate-700 focus:border-primary focus:outline-none">
                    <option value="skip_existing" @selected(old('mode', $preview['mode'] ?? 'skip_existing') === 'skip_existing')>تخطي الموجود</option>
                    <option value="update_existing" @selected(old('mode', $preview['mode'] ?? '') === 'update_existing')>تحديث الموجود</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">التصنيف الافتراضي</label>
                <select name="default_staff_type" class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 font-bold text-slate-700 focus:border-primary focus:outline-none">
                    <option value="">حسب الملف</option>
                    <option value="academic" @selected(old('default_staff_type') === 'academic')>أكاديمي</option>
                    <option value="administrative" @selected(old('default_staff_type') === 'administrative')>إداري</option>
                    <option value="hourly" @selected(old('default_staff_type') === 'hourly')>متعاقد</option>
                </select>
            </div>

            <div class="md:col-span-4 flex justify-end pt-2 border-t border-slate-100">
                <x-button type="submit" variant="primary" size="sm" class="w-full sm:w-auto justify-center px-4" icon="fa-solid fa-magnifying-glass-chart">
                    فحص ومعاينة
                </x-button>
            </div>
        </form>

        <details class="mt-2.5 border-t border-slate-100 pt-2 text-xs">
            <summary class="cursor-pointer font-bold text-slate-600 hover:text-primary flex items-center gap-1.5 select-none">
                <i class="fa-solid fa-table-columns text-primary text-compact"></i>
                <span>ترتيب الأعمدة المدعومة (قالب الكادر الأكاديمي — 44 عموداً A..AR)</span>
            </summary>
            <div class="mt-2 grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-1 text-2xs">
                @foreach(\App\Services\EmployeeImportService::TEMPLATE_HEADERS as $colIdx => $colHeader)
                    <div class="px-2 py-1 rounded bg-slate-50 border border-slate-200 text-slate-700 truncate" title="{{ $colHeader }}">
                        <span class="font-mono text-slate-400 ml-1">{{ $colIdx + 1 }}.</span>{{ $colHeader }}
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-2xs text-slate-500">
                يدعم النظام تلقائياً الملفات ذات صفوف الترويسة المدمجة العلوية (صف 1 وصف 2) ويقرأ صف أسماء الأعمدة أوتوماتيكياً، كما يدرج مؤهلات البكالوريوس والماجستير والدكتوراه وآخر قرار ويربطها بالكادر.
            </p>
        </details>
    </div>

    {{-- نتائج المعاينة والاعتماد --}}
    @if(!empty($preview))
        @php
            $stats = $preview['stats'];
            $canCommit = ($stats['valid_create'] + $stats['valid_update']) > 0;
        @endphp

        <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-3 sm:p-4 space-y-3">
            <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center justify-between gap-2.5 border-b border-slate-200 pb-3">
                <div class="space-y-2 w-full sm:w-auto">
                    <div class="flex flex-wrap items-center gap-2 font-bold text-slate-800 text-xs">
                        <span>نتيجة فحص: <span class="font-mono text-primary">{{ $uploadedFilename ?? 'Excel' }}</span></span>
                        @if(!empty($preview['schema_label']))
                            <span class="px-2 py-0.5 rounded bg-primary/10 border border-primary/20 text-primary text-2xs font-bold">
                                {{ $preview['schema_label'] }}
                            </span>
                        @endif
                        @if(!empty($preview['header_row_line']))
                            <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-600 text-2xs font-mono">
                                صف الترويسة: {{ $preview['header_row_line'] }}
                            </span>
                        @endif
                    </div>
                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-1.5 text-compact">
                        <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 font-bold text-slate-700 flex items-center justify-between gap-2"><span>الإجمالي</span><strong class="font-mono text-slate-900">{{ $stats['total'] }}</strong></span>
                        <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 font-bold text-slate-700 flex items-center justify-between gap-2"><span>إضافة جديدة</span><strong class="font-mono text-primary">{{ $stats['valid_create'] }}</strong></span>
                        <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 font-bold text-slate-700 flex items-center justify-between gap-2"><span>تحديث قائم</span><strong class="font-mono text-slate-900">{{ $stats['valid_update'] }}</strong></span>
                        <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 font-bold text-slate-700 flex items-center justify-between gap-2"><span>تخطي</span><strong class="font-mono text-slate-600">{{ $stats['skipped'] }}</strong></span>
                        <span class="col-span-2 sm:col-span-1 px-2.5 py-1 rounded-md {{ $stats['errors'] > 0 ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-slate-50 text-slate-700 border-slate-200' }} border font-bold flex items-center justify-between gap-2"><span>أخطاء</span><strong class="font-mono">{{ $stats['errors'] }}</strong></span>
                    </div>
                </div>

                @if($canCommit)
                    <form id="excel-import-commit-form" method="POST" action="{{ route('employees.import.commit') }}" data-confirm="تأكيد حفظ السجلات الصالحة في قاعدة البيانات؟" data-total-rows="{{ $stats['total'] }}" data-allow-multi-submit class="w-full sm:w-auto">
                        @csrf
                        <input type="hidden" name="import_token" value="{{ $preview['token'] }}">
                        <x-button id="excel-import-commit-btn" type="submit" variant="success" size="md" class="w-full sm:w-auto justify-center px-5 py-2 text-xs rounded-md shadow-sm gap-2" icon="fa-solid fa-check-double text-emerald-200">
                            اعتماد وحفظ السجلات الصالحة ({{ $stats['valid_create'] + $stats['valid_update'] }})
                        </x-button>
                    </form>
                @else
                    <span class="text-xs font-bold text-rose-700 bg-rose-50 border border-rose-200 px-3 py-1.5 rounded w-full sm:w-auto text-center">
                        لا توجد سجلات صالحة للحفظ؛ يرجى تصحيح الأخطاء وإعادة الرفع.
                    </span>
                @endif
            </div>

            {{-- شريط التقدم المباشر أثناء الاستيراد --}}
            @if($canCommit)
                <div id="excel-import-progress-box" class="hidden rounded-lg border border-primary/25 bg-primary/5 p-3 space-y-2 text-xs" aria-live="polite">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 font-extrabold text-primary min-w-0">
                            <span id="excel-import-spinner" class="w-3.5 h-3.5 rounded-full border-2 border-primary/25 border-t-primary animate-spin shrink-0"></span>
                            <span id="excel-import-status-text" class="truncate">جاري تجهيز عملية الاستيراد...</span>
                        </div>
                        <span class="font-mono font-extrabold text-slate-900 shrink-0">
                            <span id="excel-import-percent">0</span>%
                            <span class="text-slate-500 font-semibold text-2xs mr-1">(<span id="excel-import-processed">0</span> / <span id="excel-import-total">{{ $stats['total'] }}</span>)</span>
                        </span>
                    </div>

                    <div class="w-full h-3 bg-white border border-slate-200 rounded-full overflow-hidden">
                        <div id="excel-import-bar" class="h-full bg-primary transition-[width] duration-300 ease-out rounded-full" style="width: 0%;"></div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-2xs font-bold">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded bg-white border border-slate-200 text-emerald-700">إضافة: <strong id="excel-import-created" class="font-mono">0</strong></span>
                            <span class="px-2 py-0.5 rounded bg-white border border-slate-200 text-blue-700">تحديث: <strong id="excel-import-updated" class="font-mono">0</strong></span>
                            <span class="px-2 py-0.5 rounded bg-white border border-slate-200 text-amber-700">تخطي: <strong id="excel-import-skipped" class="font-mono">0</strong></span>
                            <span class="px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-700">ملاحظات: <strong id="excel-import-warnings" class="font-mono">0</strong></span>
                        </div>
                        <span id="excel-import-current" class="text-slate-600 truncate max-w-full"></span>
                    </div>

                    <div id="excel-import-error-box" class="hidden rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-rose-800 font-bold text-compact"></div>

                    <div id="excel-import-warnings-box" class="hidden rounded-md border border-amber-200 bg-amber-50/70 px-3 py-2 text-amber-900 text-2xs space-y-1">
                        <div class="font-extrabold">ملخص أبرز الملاحظات المعالجة تلقائياً:</div>
                        <ul id="excel-import-warnings-list" class="list-disc list-inside space-y-0.5"></ul>
                    </div>

                    <div id="excel-import-done-actions" class="hidden pt-1 flex flex-wrap items-center justify-end gap-2">
                        <x-button id="excel-import-retry-btn" type="button" variant="secondary" size="sm" class="hidden px-3" icon="fa-solid fa-rotate-right">
                            استكمال الاستيراد
                        </x-button>
                        <x-button id="excel-import-go-employees" :href="route('employees.index')" variant="primary" size="sm" class="px-4" icon="fa-solid fa-users">
                            الانتقال إلى سجل الكادر
                        </x-button>
                    </div>
                </div>
            @endif

            <!-- بطاقات المعاينة للهاتف -->
            <div class="md:hidden space-y-2.5">
                @foreach($preview['rows'] as $row)
                    @php
                        $p = $row['payload'];
                        $act = $row['action'];
                        $badge = match($act) {
                            'create' => ['bg-emerald-50 text-emerald-800 border-emerald-200', 'إضافة جديدة'],
                            'update' => ['bg-blue-50 text-blue-800 border-blue-200', 'تحديث'],
                            'skip' => ['bg-amber-50 text-amber-800 border-amber-200', 'تخطي'],
                            default => ['bg-rose-50 text-rose-800 border-rose-200', 'مرفوض'],
                        };
                        $quals = $p['qualifications'] ?? [];
                        $dec = $p['decision'] ?? null;
                    @endphp
                    <div class="border border-slate-200 rounded-lg p-2.5 bg-slate-50/40 text-xs space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-extrabold text-slate-900 truncate">{{ $p['full_name_ar'] ?: '—' }}</span>
                            <span class="px-2 py-0.5 rounded border text-2xs font-bold shrink-0 {{ $badge[0] }}">{{ $badge[1] }} (#{{ $row['line'] }})</span>
                        </div>
                        <div class="grid grid-cols-2 gap-1.5 text-compact text-slate-700">
                            <div><span class="text-slate-400">الرقم الوظيفي:</span> <strong class="font-mono">{{ $p['employee_number'] ?? '—' }}</strong></div>
                            <div><span class="text-slate-400">الوطني:</span> <strong class="font-mono">{{ $p['national_id'] ?? '—' }}</strong></div>
                            <div class="col-span-2"><span class="text-slate-400">الجهة:</span> <strong>{{ collect([$p['faculty'], $p['department']])->filter()->implode(' / ') ?: 'الجامعة' }}</strong></div>
                            <div><span class="text-slate-400">الرتبة:</span> <strong>{{ collect([$p['initial_academic_rank'] ?? null, $p['academic_rank'] ?? null])->filter()->unique()->implode(' ← ') ?: '—' }}</strong></div>
                            <div><span class="text-slate-400">الوضع:</span> <strong>{{ $p['employment_status'] ?: '—' }}</strong></div>
                            @if(!empty($quals))
                                <div class="col-span-2 flex flex-wrap gap-1 pt-0.5">
                                    @foreach($quals as $q)
                                        <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-2xs font-semibold text-slate-700">
                                            {{ $q['level_name'] }}@if(!empty($q['specialization'])): {{ $q['specialization'] }}@endif @if(!empty($q['university'])) ({{ $q['university'] }})@endif
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                            @if($dec)
                                <div class="col-span-2 text-2xs text-slate-600">
                                    <span class="text-slate-400">آخر قرار:</span>
                                    <strong>{{ collect([$dec['decision_number'] ?? null, $dec['decision_type'] ?? null, $dec['issue_date'] ?? null])->filter()->implode(' · ') }}</strong>
                                </div>
                            @endif
                        </div>
                        <div class="text-compact {{ !empty($row['errors']) ? 'text-rose-700 font-bold' : 'text-emerald-700' }}">
                            {{ !empty($row['errors']) ? implode(' • ', $row['errors']) : 'سجل سليم وجاهز' }}
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto max-h-[460px] border border-slate-200 rounded-md">
                <table class="w-full min-w-[1100px] text-right text-xs border-collapse">
                    <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 sticky top-0 text-compact z-10">
                        <tr>
                            <th class="p-2 text-center w-12">الصف</th>
                            <th class="p-2 text-center w-24">الإجراء</th>
                            <th class="p-2">الاسم</th>
                            <th class="p-2 font-mono">الوظيفي / الوطني</th>
                            <th class="p-2">الميلاد / الهاتف</th>
                            <th class="p-2">الجهة / القسم</th>
                            <th class="p-2">الرتبة / الوضع / الموقف</th>
                            <th class="p-2">المؤهلات (بك / مج / دك)</th>
                            <th class="p-2">آخر قرار</th>
                            <th class="p-2">ملاحظات التحقق</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($preview['rows'] as $row)
                            @php
                                $p = $row['payload'];
                                $act = $row['action'];
                                $badge = match($act) {
                                    'create' => ['bg-emerald-50 text-emerald-800 border-emerald-200', 'إضافة جديدة'],
                                    'update' => ['bg-blue-50 text-blue-800 border-blue-200', 'تحديث'],
                                    'skip' => ['bg-amber-50 text-amber-800 border-amber-200', 'تخطي'],
                                    default => ['bg-rose-50 text-rose-800 border-rose-200', 'مرفوض'],
                                };
                                $quals = $p['qualifications'] ?? [];
                                $dec = $p['decision'] ?? null;
                            @endphp
                            <tr class="hover:bg-slate-50 align-top">
                                <td class="p-2 text-center font-mono text-slate-500">{{ $row['line'] }}</td>
                                <td class="p-2 text-center">
                                    <span class="px-2 py-0.5 rounded border text-2xs-plus font-bold whitespace-nowrap {{ $badge[0] }}">{{ $badge[1] }}</span>
                                </td>
                                <td class="p-2">
                                    <div class="font-bold text-slate-900">{{ $p['full_name_ar'] ?: '—' }}</div>
                                    <div class="text-2xs text-slate-500">{{ $p['gender'] === 'female' ? 'أنثى' : 'ذكر' }} @if(!empty($p['subtypes']))· {{ implode(' + ', $p['subtypes']) }}@endif</div>
                                </td>
                                <td class="p-2 font-mono text-2xs-plus">
                                    <div class="font-bold text-slate-800">{{ $p['employee_number'] ?? '—' }}</div>
                                    <div class="text-slate-500">{{ $p['national_id'] ?? '—' }}</div>
                                </td>
                                <td class="p-2 text-2xs-plus text-slate-700">
                                    <div>{{ collect([$p['date_of_birth'] ?? null, $p['place_of_birth'] ?? null])->filter()->implode(' · ') ?: '—' }}</div>
                                    @if(!empty($p['phone_number']))
                                        <div class="font-mono text-slate-500">{{ $p['phone_number'] }}</div>
                                    @endif
                                </td>
                                <td class="p-2 text-2xs-plus text-slate-700">
                                    <div class="font-semibold">{{ collect([$p['faculty'], $p['department']])->filter()->implode(' / ') ?: 'الجامعة' }}</div>
                                    @if(!empty($p['appointing_authority']))
                                        <div class="text-slate-500">تعيين: {{ $p['appointing_authority'] }}</div>
                                    @endif
                                </td>
                                <td class="p-2 text-2xs-plus text-slate-700">
                                    <div class="font-bold text-primary">{{ collect([$p['initial_academic_rank'] ?? null, $p['academic_rank'] ?? null])->filter()->unique()->implode(' ← ') ?: ($p['job_title'] ?: '—') }}</div>
                                    <div>{{ collect([$p['employment_status'] ?? null, $p['job_position'] ?? null])->filter()->implode(' · ') ?: '—' }}</div>
                                    @if(!empty($p['academic_appointment_date']) || !empty($p['first_appointment_date']))
                                        <div class="font-mono text-2xs text-slate-500">تعيين: {{ $p['academic_appointment_date'] ?? $p['first_appointment_date'] }}</div>
                                    @endif
                                </td>
                                <td class="p-2 text-2xs space-y-1">
                                    @forelse($quals as $q)
                                        <div class="px-1.5 py-0.5 rounded bg-slate-50 border border-slate-200 text-slate-700">
                                            <strong class="text-primary">{{ $q['level_name'] }}:</strong>
                                            {{ collect([$q['specialization'] ?? null, $q['grade'] ?? null, $q['university'] ?? null, $q['country'] ?? null, $q['graduation_date'] ?? null])->filter()->implode(' · ') }}
                                        </div>
                                    @empty
                                        <span class="text-slate-400">—</span>
                                    @endforelse
                                </td>
                                <td class="p-2 text-2xs text-slate-700">
                                    @if($dec)
                                        <div class="font-bold text-slate-800">{{ $dec['decision_number'] ?? 'بدون رقم' }} · {{ $dec['decision_type'] ?: 'قرار' }}</div>
                                        <div class="font-mono text-slate-500">{{ collect([$dec['issue_date'] ?? null, $dec['effective_end_date'] ?? null])->filter()->implode(' → ') }}</div>
                                        @if(!empty($dec['status_raw']))
                                            <div class="text-slate-600">{{ $dec['status_raw'] }}</div>
                                        @endif
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="p-2 text-2xs-plus font-medium {{ !empty($row['errors']) ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ !empty($row['errors']) ? implode(' • ', $row['errors']) : 'سجل سليم وجاهز' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>
@endsection

@section('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    const form = document.getElementById('excel-import-commit-form');
    if (!form || form.dataset.uasProgressBound === '1') return;
    form.dataset.uasProgressBound = '1';

    const btn = document.getElementById('excel-import-commit-btn');
    const box = document.getElementById('excel-import-progress-box');
    const spinner = document.getElementById('excel-import-spinner');
    const statusText = document.getElementById('excel-import-status-text');
    const percentEl = document.getElementById('excel-import-percent');
    const processedEl = document.getElementById('excel-import-processed');
    const totalEl = document.getElementById('excel-import-total');
    const barEl = document.getElementById('excel-import-bar');
    const createdEl = document.getElementById('excel-import-created');
    const updatedEl = document.getElementById('excel-import-updated');
    const skippedEl = document.getElementById('excel-import-skipped');
    const warningsEl = document.getElementById('excel-import-warnings');
    const currentEl = document.getElementById('excel-import-current');
    const errorBox = document.getElementById('excel-import-error-box');
    const warningsBox = document.getElementById('excel-import-warnings-box');
    const warningsList = document.getElementById('excel-import-warnings-list');
    const doneActions = document.getElementById('excel-import-done-actions');
    const retryBtn = document.getElementById('excel-import-retry-btn');
    const goEmployees = document.getElementById('excel-import-go-employees');

    let running = false;

    function updateUI(data) {
        const pct = Math.max(0, Math.min(100, Number(data.percent ?? 0)));
        if (percentEl) percentEl.textContent = String(pct);
        if (processedEl) processedEl.textContent = String(data.processed ?? 0);
        if (totalEl && data.total !== undefined) totalEl.textContent = String(data.total);
        if (barEl) barEl.style.width = pct + '%';
        if (createdEl) createdEl.textContent = String(data.created ?? 0);
        if (updatedEl) updatedEl.textContent = String(data.updated ?? 0);
        if (skippedEl) skippedEl.textContent = String(data.skipped ?? 0);
        if (warningsEl) warningsEl.textContent = String(data.warnings ?? 0);
        if (currentEl) {
            currentEl.textContent = data.current_name ? ('آخر سجل: ' + data.current_name) : '';
        }
        if (Array.isArray(data.warning_notes) && data.warning_notes.length > 0 && warningsBox && warningsList) {
            warningsBox.classList.remove('hidden');
            warningsList.innerHTML = '';
            data.warning_notes.slice(0, 10).forEach(function (note) {
                const li = document.createElement('li');
                li.textContent = note;
                warningsList.appendChild(li);
            });
        }
    }

    async function runChunkedImport() {
        if (running) return;
        running = true;

        const token = form.querySelector('input[name="import_token"]')?.value || '';
        const csrf = form.querySelector('input[name="_token"]')?.value
            || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || '';

        if (box) box.classList.remove('hidden');
        if (errorBox) errorBox.classList.add('hidden');
        if (retryBtn) retryBtn.classList.add('hidden');
        if (doneActions) doneActions.classList.add('hidden');
        if (spinner) spinner.classList.remove('hidden');
        if (statusText) statusText.textContent = 'جاري إدراج البيانات في قاعدة البيانات...';
        if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-70', 'cursor-wait');
        }
        box?.scrollIntoView({ behavior: 'smooth', block: 'center' });

        try {
            let done = false;
            while (!done) {
                const body = new URLSearchParams({
                    import_token: token,
                    chunk: '1',
                    chunk_size: '25',
                });

                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                    },
                    credentials: 'same-origin',
                    body: body.toString(),
                });

                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || ('تعذر استكمال الاستيراد (HTTP ' + res.status + ').'));
                }

                updateUI(data);
                done = Boolean(data.done);

                if (done) {
                    if (spinner) spinner.classList.add('hidden');
                    if (statusText) {
                        statusText.textContent = data.message || 'اكتمل الاستيراد بنجاح!';
                    }
                    if (currentEl) currentEl.textContent = '';
                    if (barEl) {
                        barEl.classList.remove('bg-primary');
                        barEl.classList.add('bg-emerald-600');
                    }
                    if (doneActions) doneActions.classList.remove('hidden');
                    if (goEmployees && data.redirect_url) {
                        goEmployees.setAttribute('href', data.redirect_url);
                    }
                    if (btn) btn.classList.add('hidden');
                    window.showUasToast?.(data.message || 'اكتمل الاستيراد بنجاح.', 'success', 5000);
                }
            }
        } catch (err) {
            if (spinner) spinner.classList.add('hidden');
            if (statusText) statusText.textContent = 'توقف الاستيراد مؤقتاً.';
            if (errorBox) {
                errorBox.textContent = err?.message || 'حدث خطأ أثناء الاستيراد.';
                errorBox.classList.remove('hidden');
            }
            if (doneActions) doneActions.classList.remove('hidden');
            if (retryBtn) retryBtn.classList.remove('hidden');
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('opacity-70', 'cursor-wait');
            }
        } finally {
            running = false;
        }
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        runChunkedImport();
    });

    if (retryBtn) {
        retryBtn.addEventListener('click', runChunkedImport);
    }
})();
</script>
@endsection
