@extends('layouts.app')

@section('title', 'ملف الكادر — ' . $employee->full_name_ar)

@section('content')
@php
    $photoDocId = $employee->photoDocument?->document_id;
    $archivedDocs = $employee->documents
        ->filter(fn ($d) => $d->document_id !== $photoDocId && $d->documentType?->type_code !== 'PHOTO')
        ->sortByDesc('created_at');
    $curr = $employee->active_employment;
    $currUnit = $employee->current_unit;
    $acadRank = $employee->current_academic_rank;
    $authUser = \App\Models\AppUser::current();
    $canManage = $authUser?->hasPermission('employees.update') ?? false;
    $canManageDecisions = $authUser?->hasPermission('decisions.create|decisions.update') ?? false;
    $canArchiveCreate = $authUser?->hasPermission('archive.create') ?? false;
    $canArchiveUpdate = $authUser?->hasPermission('archive.update') ?? false;
    $canDeleteDocs = $authUser?->hasPermission('archive.delete') ?? false;
    $canViewReports = $authUser?->hasPermission('reports.view') ?? false;
    $canManageChangeRequests = $authUser?->hasPermission('change_requests.create') ?? false;
    $isSelf = $authUser?->isSelfOnly() ?? false;
    $apStatus = $employee->approval_status ?? 'approved';
    $hasConflict = $employee->hasDualRoleConflict();
    $empDecisions = $employee->decisions->sortByDesc('issue_date');
@endphp

<div class="w-full pb-4">
    {{-- قالب ورقة سيرة ذاتية موحدة بخلفية بيضاء متصلة وحدود خطية رفيعة --}}
    <div class="w-full bg-white border border-slate-300 rounded-md divide-y divide-slate-200">

        {{-- 1. ترويسة السيرة الذاتية (متجانسة مع هوية النظام بدون ألوان داكنة متنافرة) --}}
        <div class="px-5 py-4 flex flex-col md:flex-row md:items-center justify-between gap-4 border-b-2" style="border-bottom-color: #c69a47;">
            <div class="flex items-center gap-4 min-w-0">
                <div @if($canManage) onclick="openModal('modal-edit-basic')" title="تحديث الصورة والبيانات" @endif
                     class="shrink-0 {{ $canManage ? 'cursor-pointer hover:opacity-90 transition' : '' }}">
                    <x-avatar :name="$employee->full_name_ar" size="w-14 h-14" text="text-lg" :square="true"
                              :src="$employee->photoDocument?->currentVersion ? route('archive.preview', $employee->photoDocument->currentVersion->document_version_id) : null" />
                </div>

                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-base sm:text-lg font-extrabold text-slate-900">{{ $employee->full_name_ar }}</h1>
                        @if($employee->employee_number)
                            <span class="text-xs font-bold text-primary border border-primary/30 px-2 py-0.5 rounded">
                                {{ $employee->employee_number }}
                            </span>
                        @endif
                        @if($apStatus !== 'approved')
                            <span class="text-xs font-bold text-slate-700 border border-slate-300 px-2 py-0.5 rounded">
                                {{ $employee->approval_status_label }}
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-600 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <span class="font-bold text-primary">{{ $acadRank?->rank_name_ar ?? $curr?->jobTitle?->title_name_ar ?? $employee->staff_type_label }}</span>
                        <span class="text-slate-300">|</span>
                        <span>{{ $currUnit?->parent?->unit_name_ar ? $currUnit->parent->unit_name_ar . ' / ' : '' }}{{ $currUnit?->unit_name_ar ?? 'غير محدد' }}</span>
                        @if($curr?->employmentStatus?->status_name_ar)
                            <span class="text-slate-300">|</span>
                            <span class="font-semibold text-slate-800">{{ $curr->employmentStatus->status_name_ar }}</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                @if($canManage)
                    <button type="button" onclick="openModal('modal-edit-basic')" class="bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 font-bold px-3 py-1.5 rounded text-xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-pen text-xs text-primary"></i> تعديل
                    </button>
                @endif
                @if($canManageChangeRequests && !$canManage)
                    <button type="button" onclick="openModal('modal-new-change-request')" class="bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 font-bold px-3 py-1.5 rounded text-xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-code-pull-request text-xs text-gold"></i> طلب تعديل
                    </button>
                @endif
                @if($canArchiveCreate)
                    <button type="button" onclick="openModal('modal-new-doc')" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1.5 rounded text-xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-cloud-arrow-up text-xs"></i> أرشفة
                    </button>
                @endif
                @if($canViewReports)
                    <a href="{{ route('reports.index', ['employee_id' => $employee->employee_id]) }}" class="bg-white hover:bg-slate-50 text-slate-700 font-semibold px-3 py-1.5 rounded text-xs transition border border-slate-300 flex items-center gap-1.5">
                        <i class="fa-solid fa-print text-slate-400 text-xs"></i> بيان حالة
                    </a>
                @endif
                <a href="{{ ($isSelf && ! ($authUser?->hasElevatedPermissions() ?? false)) ? route('dashboard') : route('employees.index') }}" class="bg-white hover:bg-slate-50 text-slate-600 font-semibold px-3 py-1.5 rounded text-xs transition border border-slate-300 flex items-center gap-1.5">
                    <i class="fa-solid fa-arrow-right text-xs"></i> رجوع
                </a>
            </div>
        </div>

        @if($hasConflict)
            <div class="px-5 py-2 text-rose-800 text-xs font-bold flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>تنبيه تضارب مسار: {{ $employee->dual_role_conflict_note }}</span>
            </div>
        @endif

        {{-- شريط تبويبات ملف الكادر --}}
        <nav id="profile-tabs" class="px-3 bg-white flex gap-1 overflow-x-auto" role="tablist" aria-label="أقسام ملف الكادر">
            @php
                $profileTabs = [
                    'basic' => ['البيانات الأساسية', null],
                    'quals' => ['المؤهلات', $employee->qualifications->count()],
                    'history' => ['السجل الوظيفي', null],
                    'decisions' => ['القرارات', $empDecisions->count()],
                    'docs' => ['الوثائق', $archivedDocs->count()],
                ];
                if ($employee->payrollRecords->count() > 0 || $canManage) {
                    $profileTabs['payrolls'] = ['الرواتب', $employee->payrollRecords->count()];
                }
                if ($employee->changeRequests->count() > 0) {
                    $profileTabs['change-requests'] = ['طلبات التعديل', $employee->changeRequests->count()];
                }
            @endphp
            @foreach($profileTabs as $tabKey => [$tabLabel, $tabCount])
                <button type="button" role="tab" data-tab-btn="{{ $tabKey }}"
                        class="profile-tab-btn whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-600 border-b-2 border-transparent hover:text-slate-900 cursor-pointer">
                    {{ $tabLabel }}@if($tabCount !== null && $tabCount > 0) <span class="text-xs text-slate-500">({{ $tabCount }})</span>@endif
                </button>
            @endforeach
        </nav>

        {{-- 2. البيانات الشخصية والتعيين (تعديل مباشر داخل الصفحة بدون نوافذ منبثقة) --}}
        <section data-profile-tab="basic" class="p-5 space-y-3 text-xs">
            <form id="inline-basic-form" method="POST" action="{{ route('employees.update.basic', $employee->employee_id) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100">
                    <h2 class="text-sm font-extrabold text-primary border-r-2 border-primary pr-2">البيانات الشخصية والتعيين</h2>
                    @if($canManage)
                        <div class="flex items-center gap-2 text-xs font-bold">
                            <button type="button" id="btn-inline-basic-edit" onclick="toggleInlineBasicEdit(true)" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-white border border-slate-300 text-primary hover:bg-primary hover:text-white transition cursor-pointer" title="تعديل البيانات مباشرة">
                                <i class="fa-solid fa-pen-to-square"></i>
                                <span>تعديل</span>
                            </button>
                            <div id="inline-basic-save-group" class="hidden inline-flex items-center gap-1.5">
                                <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-1 rounded-lg bg-primary hover:bg-primary-dark text-white transition cursor-pointer shadow-xs">
                                    <i class="fa-solid fa-check"></i>
                                    <span>حفظ</span>
                                </button>
                                <button type="button" onclick="toggleInlineBasicEdit(false)" class="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-white border border-slate-300 text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                                    <span>إلغاء</span>
                                </button>
                            </div>
                            @if($employee->isAcademic())
                                <button type="button" onclick="openModal('modal-edit-academic')" class="text-slate-700 hover:text-primary cursor-pointer px-2 py-1">المسار الأكاديمي</button>
                            @endif
                            @if($employee->isAdministrative())
                                <button type="button" onclick="openModal('modal-edit-administrative')" class="text-slate-700 hover:text-primary cursor-pointer px-2 py-1">المسار الإداري</button>
                            @endif
                            @if($employee->isHourly())
                                <button type="button" onclick="openModal('modal-edit-hourly')" class="text-slate-700 hover:text-primary cursor-pointer px-2 py-1">بيانات التعاقد</button>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-5 gap-y-3 pt-2">
                    <div class="border-b border-slate-200 pb-2 sm:col-span-2">
                        <span class="block text-xs text-slate-500 mb-0.5">الاسم الكامل</span>
                        <span class="basic-view-val font-bold text-slate-900">{{ $employee->full_name_ar }}</span>
                        <input type="text" id="inline-full-name" name="full_name_ar" required maxlength="150" value="{{ old('full_name_ar', $employee->full_name_ar) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 font-bold text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">الرقم الوظيفي</span>
                        <span class="basic-view-val font-mono font-bold text-slate-900">{{ $employee->employee_number ?? '—' }}</span>
                        <input type="text" name="employee_number" maxlength="50" dir="ltr" value="{{ old('employee_number', $employee->employee_number) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 font-mono font-bold text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">الرقم الوطني</span>
                        <span class="basic-view-val font-mono font-bold text-slate-900">{{ $employee->national_id ?? '—' }}</span>
                        <input type="text" name="national_id" maxlength="30" inputmode="numeric" dir="ltr" value="{{ old('national_id', $employee->national_id) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 font-mono font-bold text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">الجنس</span>
                        <span class="basic-view-val font-bold text-slate-900">{{ \App\Support\StaffConstants::isFemale($employee->gender) ? 'أنثى' : 'ذكر' }}</span>
                        <select name="gender" required class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 font-bold text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                            <option value="male" @selected(\App\Support\StaffConstants::isMale(old('gender', $employee->gender)))>ذكر</option>
                            <option value="female" @selected(\App\Support\StaffConstants::isFemale(old('gender', $employee->gender)))>أنثى</option>
                        </select>
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">تاريخ الميلاد</span>
                        <span class="basic-view-val font-mono font-bold text-slate-900">{{ $employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : '—' }}</span>
                        <input type="date" name="date_of_birth" max="{{ date('Y-m-d') }}" value="{{ old('date_of_birth', $employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : '') }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 font-mono text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">مكان الميلاد</span>
                        <span class="basic-view-val font-bold text-slate-900">{{ $employee->place_of_birth ?? '—' }}</span>
                        <input type="text" name="place_of_birth" maxlength="100" value="{{ old('place_of_birth', $employee->place_of_birth) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">رقم الهاتف</span>
                        <span class="basic-view-val font-mono font-bold text-slate-900">{{ $employee->phone_number ?? '—' }}</span>
                        <input type="tel" name="phone_number" maxlength="25" inputmode="tel" dir="ltr" value="{{ old('phone_number', $employee->phone_number) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 font-mono text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">البريد الإلكتروني</span>
                        <span class="basic-view-val font-semibold text-slate-900 break-all">{{ $employee->email ?? '—' }}</span>
                        <input type="email" name="email" maxlength="120" dir="ltr" value="{{ old('email', $employee->email) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 font-mono text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">التصنيف الوظيفي</span>
                        <span class="font-bold text-primary">{{ $employee->staff_type_label }}</span>
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">التخصص الدقيق</span>
                        <span class="basic-view-val font-bold text-slate-900">{{ $employee->exactSpecialization?->specialization_name_ar ?? '—' }}</span>
                        <select name="exact_specialization_id" class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                            <option value="">--</option>
                            @foreach($specializations as $sp)
                                <option value="{{ $sp->specialization_id }}" @selected($employee->exact_specialization_id === $sp->specialization_id)>{{ $sp->specialization_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">مؤهل التعيين</span>
                        <span class="basic-view-val font-bold text-slate-900">{{ $employee->appointmentQualLevel?->level_name_ar ?? '—' }}</span>
                        <select name="appointment_qual_level_id" class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                            <option value="">--</option>
                            @foreach($qualLevels as $ql)
                                <option value="{{ $ql->qualification_level_id }}" @selected((int)$employee->appointment_qual_level_id === (int)$ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">تاريخ التعيين الأول</span>
                        <span class="basic-view-val font-mono font-bold text-slate-900">{{ $employee->first_appointment_date ? $employee->first_appointment_date->format('Y-m-d') : '—' }}</span>
                        <input type="date" name="first_appointment_date" value="{{ old('first_appointment_date', $employee->first_appointment_date ? $employee->first_appointment_date->format('Y-m-d') : '') }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 font-mono text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">جهة التعيين</span>
                        <span class="basic-view-val font-semibold text-slate-900">{{ $employee->initial_appointing_entity ?? '—' }}</span>
                        <input type="text" name="initial_appointing_entity" maxlength="150" value="{{ old('initial_appointing_entity', $employee->initial_appointing_entity) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2">
                        <span class="block text-xs text-slate-500 mb-0.5">الدرجة / الرتبة الحالية</span>
                        <span class="font-bold text-slate-900">{{ $acadRank?->rank_name_ar ?? $employee->current_job_grade?->grade_name_ar ?? '—' }}</span>
                    </div>

                    <div class="border-b border-slate-200 pb-2 sm:col-span-2">
                        <span class="block text-xs text-slate-500 mb-0.5">العنوان</span>
                        <span class="basic-view-val font-semibold text-slate-900">{{ $employee->address ?? '—' }}</span>
                        <input type="text" name="address" maxlength="200" value="{{ old('address', $employee->address) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>

                    <div class="border-b border-slate-200 pb-2 sm:col-span-2">
                        <span class="block text-xs text-slate-500 mb-0.5">ملاحظات</span>
                        <span class="basic-view-val text-slate-700">{{ $employee->notes ?? '—' }}</span>
                        <input type="text" name="notes" maxlength="500" value="{{ old('notes', $employee->notes) }}"
                               class="basic-edit-input hidden w-full bg-white border border-primary/50 rounded-lg px-2.5 py-1.5 text-slate-900 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                    </div>
                </div>
            </form>
        </section>

        <script>
            function toggleInlineBasicEdit(enable) {
                document.querySelectorAll('.basic-view-val').forEach(el => el.classList.toggle('hidden', enable));
                document.querySelectorAll('.basic-edit-input').forEach(el => el.classList.toggle('hidden', !enable));
                const btnEdit = document.getElementById('btn-inline-basic-edit');
                const saveGroup = document.getElementById('inline-basic-save-group');
                if (btnEdit) btnEdit.classList.toggle('hidden', enable);
                if (saveGroup) saveGroup.classList.toggle('hidden', !enable);
                if (enable) {
                    const first = document.getElementById('inline-full-name');
                    if (first) {
                        first.focus();
                        first.select();
                    }
                }
            }
        </script>

        {{-- 3. المؤهلات العلمية --}}
        <section id="content-tab-quals" data-profile-tab="quals" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">المؤهلات العلمية ({{ $employee->qualifications->count() }})</h2>
                @if($canManage)
                    <button type="button" onclick="openModal('modal-new-qual')" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ إضافة مؤهل</button>
                @endif
            </div>

            @if($employee->qualifications->count() > 0)
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الدرجة العلمية</th>
                                <th class="p-2.5 border-l border-slate-200">المستوى والتخصص</th>
                                <th class="p-2.5 border-l border-slate-200">الجامعة / الدولة</th>
                                <th class="p-2.5 border-l border-slate-200">التقدير</th>
                                <th class="p-2.5 border-l border-slate-200">تاريخ التخرج</th>
                                <th class="p-2.5 text-center w-24">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->qualifications as $qual)
                                @php $qualDoc = $employee->documents->firstWhere('qualification_id', $qual->qualification_id); @endphp
                                <tr class="hover:bg-slate-50/50">
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">
                                        {{ $qual->degree_title }}
                                        @if($qual->is_highest_qualification)
                                            <span class="text-xs font-bold text-primary border border-gold px-1.5 py-0.5 rounded mr-1">أعلى مؤهل</span>
                                        @endif
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ collect([$qual->level?->level_name_ar, $qual->specialization?->specialization_name_ar])->filter()->implode(' — ') ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ collect([$qual->university?->university_name_ar, $qual->country?->country_name_ar])->filter()->implode(' • ') ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $qual->grade_or_gpa ?? '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $qual->graduation_date ? \Carbon\Carbon::parse($qual->graduation_date)->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        @if($qualDoc?->currentVersion)
                                            <a href="{{ route('archive.preview', $qualDoc->currentVersion->document_version_id) }}" target="_blank" class="font-bold text-primary hover:underline ml-2">الوثيقة</a>
                                        @endif
                                        @if($canManage)
                                            <button type="button" data-update-url="{{ route('employees.qualifications.update', [$employee->employee_id, $qual->qualification_id]) }}" data-qual='@json($qual)' onclick="editQual(this)" class="text-slate-500 hover:text-primary cursor-pointer" title="تعديل"><i class="fa-solid fa-pen"></i></button>
                                            <form method="POST" action="{{ route('employees.qualifications.destroy', [$employee->employee_id, $qual->qualification_id]) }}" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-slate-400 text-xs">لا توجد مؤهلات علمية مسجلة.</p>
            @endif
        </section>

        {{-- 4. السجل والتدرج الوظيفي --}}
        <section id="content-tab-history" data-profile-tab="history" class="p-5 space-y-3 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">السجل والتدرج الوظيفي</h2>
                @if($canManage)
                    <div class="flex flex-wrap items-center gap-3 text-xs font-bold">
                        <button type="button" onclick="openUnitModal()" class="text-primary hover:underline cursor-pointer">+ وحدة</button>
                        <button type="button" onclick="openModal('modal-new-assignment')" class="text-primary hover:underline cursor-pointer">+ حركة وظيفية</button>
                        @if($employee->isAcademic())
                            <button type="button" onclick="openRankModal()" class="text-primary hover:underline cursor-pointer">+ رتبة علمية</button>
                        @endif
                        @if($employee->isHourly())
                            <button type="button" onclick="openContractModal()" class="text-primary hover:underline cursor-pointer">+ عقد</button>
                        @endif
                    </div>
                @endif
            </div>

            @if($employee->unitAssignments->count() > 0)
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الكلية / الوحدة</th>
                                <th class="p-2.5 border-l border-slate-200">القسم</th>
                                <th class="p-2.5 border-l border-slate-200">الفترة</th>
                                <th class="p-2.5 border-l border-slate-200">الصفة</th>
                                @if($canManage)<th class="p-2.5 text-center w-20">إجراء</th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->unitAssignments as $ua)
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">{{ $ua->organizationalUnit?->parent?->unit_name_ar ?? $ua->organizationalUnit?->unit_name_ar ?? '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $ua->organizationalUnit?->parent ? $ua->organizationalUnit->unit_name_ar : '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $ua->start_date ? $ua->start_date->format('Y-m-d') : '—' }} ← {{ $ua->end_date ? $ua->end_date->format('Y-m-d') : 'مستمر' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary">{{ $ua->is_primary_unit ? 'أساسية' : 'فرعية' }}</td>
                                    @if($canManage)
                                        <td class="p-2.5 text-center whitespace-nowrap">
                                            <button type="button" data-update-url="{{ route('employees.units.update', [$employee->employee_id, $ua->unit_assignment_id]) }}" data-unit='@json($ua)' onclick="openUnitModal(this)" class="text-slate-500 hover:text-primary cursor-pointer"><i class="fa-solid fa-pen-to-square"></i></button>
                                            @if($employee->unitAssignments->count() > 1)
                                                <form method="POST" action="{{ route('employees.units.destroy', [$employee->employee_id, $ua->unit_assignment_id]) }}" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" title="حذف الإسناد" aria-label="حذف الإسناد" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                                </form>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if($employee->isAcademic() && ($employee->academicStaff?->rankHistories?->count() ?? 0) > 0)
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الرتبة العلمية</th>
                                <th class="p-2.5 border-l border-slate-200">الفترة</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                @if($canManage)<th class="p-2.5 text-center w-20">إجراء</th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->academicStaff->rankHistories as $rh)
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary">{{ $rh->academicRank?->rank_name_ar ?? '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $rh->start_date ? $rh->start_date->format('Y-m-d') : '—' }} ← {{ $rh->end_date ? $rh->end_date->format('Y-m-d') : 'مستمر' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-semibold text-slate-700">{{ $rh->is_current ? 'حالية' : 'سابقة' }}</td>
                                    @if($canManage)
                                        <td class="p-2.5 text-center whitespace-nowrap">
                                            <button type="button" data-update-url="{{ route('employees.ranks.update', [$employee->employee_id, $rh->rank_history_id]) }}" data-rank='@json($rh)' onclick="openRankModal(this)" class="text-slate-500 hover:text-primary cursor-pointer"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <form method="POST" action="{{ route('employees.ranks.destroy', [$employee->employee_id, $rh->rank_history_id]) }}" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                @csrf @method('DELETE')
                                                <button type="submit" title="حذف سجل الرتبة" aria-label="حذف سجل الرتبة" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if($employee->employmentRecords->count() > 0)
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">المسمى الوظيفي</th>
                                <th class="p-2.5 border-l border-slate-200">الموقف</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة الوظيفية</th>
                                <th class="p-2.5 border-l border-slate-200">الفترة</th>
                                @if($canManage)<th class="p-2.5 text-center w-20">إجراء</th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->employmentRecords->sortByDesc('start_date') as $hist)
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">{{ $hist->jobTitle?->title_name_ar ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $hist->jobPosition?->position_name_ar ?? '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $hist->employmentStatus?->status_name_ar ?? '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $hist->start_date ? $hist->start_date->format('Y-m-d') : '—' }} ← {{ $hist->end_date ? $hist->end_date->format('Y-m-d') : 'مستمر' }}</td>
                                    @if($canManage)
                                        <td class="p-2.5 text-center whitespace-nowrap">
                                            <button type="button" data-update-url="{{ route('employees.assignments.update', [$employee->employee_id, $hist->employment_record_id]) }}" data-hist='@json($hist)' onclick="editAssignment(this)" class="text-slate-500 hover:text-primary cursor-pointer"><i class="fa-solid fa-pen-to-square"></i></button>
                                            @if($employee->employmentRecords->count() > 1)
                                                <form method="POST" action="{{ route('employees.assignments.destroy', [$employee->employee_id, $hist->employment_record_id]) }}" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" title="حذف السجل الوظيفي" aria-label="حذف السجل الوظيفي" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                                </form>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if($employee->isHourly() && ($employee->hourlyContractor?->contracts?->count() ?? 0) > 0)
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">رقم العقد</th>
                                <th class="p-2.5 border-l border-slate-200">نظام الأجر</th>
                                <th class="p-2.5 border-l border-slate-200">الأجر</th>
                                <th class="p-2.5 border-l border-slate-200">الساعات</th>
                                <th class="p-2.5 border-l border-slate-200">المدة</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <th class="p-2.5 text-center w-24">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->hourlyContractor->contracts as $cnt)
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">{{ $cnt->contract_number ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $cnt->wage_system === 'monthly' ? 'شهري' : 'بالساعة' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-800">{{ $cnt->approved_wage !== null ? number_format((float) $cnt->approved_wage, 2) : '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $cnt->weekly_hours ?? '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $cnt->contract_start_date?->format('Y-m-d') }} — {{ $cnt->contract_end_date?->format('Y-m-d') ?? 'مفتوح' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold {{ $cnt->isActive() ? 'text-primary' : 'text-rose-700' }}">{{ $cnt->isActive() ? 'ساري' : 'منتهٍ' }}</td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        <a href="{{ route('employees.contracts.print', [$employee->employee_id, $cnt->contract_id]) }}" target="_blank" class="text-primary hover:underline" title="طباعة"><i class="fa-solid fa-print"></i></a>
                                        @if($canManage)
                                            <button type="button" data-update-url="{{ route('employees.contracts.update', [$employee->employee_id, $cnt->contract_id]) }}" data-contract='@json($cnt)' onclick="openContractModal(this)" class="text-slate-500 hover:text-primary cursor-pointer mr-1" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <form method="POST" action="{{ route('employees.contracts.destroy', [$employee->employee_id, $cnt->contract_id]) }}" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- 5. القرارات الإدارية --}}
        <section id="content-tab-decisions" data-profile-tab="decisions" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">القرارات الإدارية ({{ $empDecisions->count() }})</h2>
                @if($canManageDecisions)
                    <button type="button" onclick="openEmployeeDecisionModal()" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ إصدار قرار</button>
                @endif
            </div>

            @if($empDecisions->count() > 0)
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">رقم القرار</th>
                                <th class="p-2.5 border-l border-slate-200">النوع</th>
                                <th class="p-2.5 border-l border-slate-200">تاريخ الإصدار</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <th class="p-2.5 text-center w-24">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($empDecisions as $dec)
                                @php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; @endphp
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary"><bdi dir="ltr">{{ $dec->decision_number ?: '—' }}</bdi></td>
                                    <td class="p-2.5 border-l border-slate-200 font-semibold text-slate-800">{{ $dec->type?->type_name_ar ?? 'قرار إداري' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700 font-semibold">{{ $dec->is_valid ? 'ساري' : 'غير ساري' }}</td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        @if($decVerFirst)
                                            <a href="{{ route('archive.preview', $decVerFirst->document_version_id) }}" target="_blank" class="text-primary" title="معاينة"><i class="fa-solid fa-file-pdf"></i></a>
                                        @endif
                                        @if($canManageDecisions)
                                            <button type="button" data-update-url="{{ route('decisions.update', $dec->decision_id) }}" data-dec='@json($dec)' onclick="openEmployeeDecisionModal(this)" class="text-slate-500 hover:text-primary cursor-pointer mr-1"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <form method="POST" action="{{ route('decisions.destroy', $dec->decision_id) }}" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                @csrf @method('DELETE')
                                                <input type="hidden" name="redirect_to" value="employee">
                                                <button type="submit" title="حذف القرار" aria-label="حذف القرار" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-slate-400 text-xs">لا توجد قرارات إدارية مسجلة.</p>
            @endif
        </section>

        {{-- 6. الوثائق المؤرشفة --}}
        <section id="content-tab-docs" data-profile-tab="docs" class="p-5 space-y-3 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">الوثائق المؤرشفة ({{ $archivedDocs->count() }})</h2>
                <div class="flex items-center gap-3">
                    @if($archivedDocs->count() > 2)
                        <input type="text" id="docSearchInput" onkeyup="filterDocsTable(this.value)" placeholder="بحث في الوثائق..." class="px-2.5 py-1 text-xs border border-slate-300 rounded focus:border-primary focus:outline-hidden w-44">
                    @endif
                    @if($archivedDocs->count() > 0)
                        <a href="{{ route('employees.documents.zip', $employee->employee_id) }}" class="text-slate-600 hover:text-primary font-bold text-xs">تنزيل ZIP</a>
                    @endif
                    @if($canArchiveCreate)
                        <button type="button" onclick="openModal('modal-new-doc')" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ أرشفة وثيقة</button>
                    @endif
                </div>
            </div>

            @if($archivedDocs->count() > 0)
                <div id="cards-all-documents" class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse" id="table-all-documents">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الوثيقة</th>
                                <th class="p-2.5 border-l border-slate-200">النوع</th>
                                <th class="p-2.5 border-l border-slate-200">التاريخ</th>
                                <th class="p-2.5 text-center w-28">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($archivedDocs as $doc)
                                @php
                                    $v = $doc->currentVersion;
                                    $hasFile = $v && $v->file_size_bytes > 0;
                                    $previewUrl = $v ? route('archive.preview', $v->document_version_id ?? $v->version_id) : '#';
                                    $downloadUrl = $v ? route('archive.download', $v->document_version_id ?? $v->version_id) : '#';
                                @endphp
                                <tr class="doc-row" data-search="{{ strtolower($doc->document_title . ' ' . ($doc->documentType?->type_name_ar ?? '') . ' ' . ($doc->auto_link_number ?? '')) }}">
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">
                                        <span>{{ $doc->document_title }}</span>
                                        @if($doc->auto_link_number) <span class="text-xs text-slate-500 mr-1">#{{ $doc->auto_link_number }}</span> @endif
                                        @if($doc->qualification) <span class="text-xs px-1.5 py-0.5 rounded border border-slate-300 text-primary mr-1">تثبت مؤهلاً: {{ $doc->qualification->level?->level_name_ar ?? $doc->qualification->degree_title }}</span> @endif
                                        @if($doc->decision) <span class="text-xs px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 mr-1">تثبت قراراً: {{ $doc->decision->decision_number }}</span> @endif
                                        @if($doc->contract) <span class="text-xs px-1.5 py-0.5 rounded border border-slate-300 text-primary mr-1">تثبت عقداً: {{ $doc->contract->contract_number ?: $doc->contract->contract_start_date?->format('Y-m-d') }}</span> @endif
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $doc->documentType?->type_name_ar ?? 'عام' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—') }}</td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        @if($hasFile)
                                            <a href="{{ $previewUrl }}" target="_blank" class="font-bold text-primary hover:underline ml-1.5">معاينة</a>
                                            <a href="{{ $downloadUrl }}" class="text-slate-500 hover:text-slate-900" title="تنزيل"><i class="fa-solid fa-download"></i></a>
                                        @endif
                                        @if($canArchiveUpdate)
                                            <button type="button" data-update-url="{{ route('archive.update_metadata', $doc->document_id) }}" data-doc='@json($doc)' onclick="openEditDocMetaModal(this)" class="text-slate-500 hover:text-primary cursor-pointer mr-1"><i class="fa-solid fa-pen-to-square"></i></button>
                                        @endif
                                        @if($canDeleteDocs)
                                            <form method="POST" action="{{ route('employees.documents.destroy', [$employee->employee_id, $doc->document_id]) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                                @csrf @method('DELETE')
                                                <button type="submit" title="حذف الوثيقة" aria-label="حذف الوثيقة" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div id="cards-all-documents"><p class="text-slate-400 text-xs">لا توجد وثائق مؤرشفة.</p></div>
            @endif
        </section>

        {{-- 7. كشوف الراتب --}}
        @if($employee->payrollRecords->count() > 0 || $canManage)
            <section id="content-tab-payrolls" data-profile-tab="payrolls" class="p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">كشوف الراتب ({{ $employee->payrollRecords->count() }})</h2>
                    @if($canManage)
                        <button type="button" onclick="openPayrollModal()" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ كشف راتب</button>
                    @endif
                </div>
                @if($employee->payrollRecords->count() > 0)
                    <div class="overflow-x-auto border border-slate-300 rounded">
                        <table class="w-full text-right text-xs border-collapse">
                            <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                                <tr>
                                    <th class="p-2.5 border-l border-slate-200">الشهر</th>
                                    <th class="p-2.5 border-l border-slate-200">حالة الصرف</th>
                                    <th class="p-2.5 border-l border-slate-200">الوظيفة</th>
                                    <th class="p-2.5 border-l border-slate-200">الدرجة</th>
                                    @if($canManage)<th class="p-2.5 text-center w-20">إجراء</th>@endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                @foreach($employee->payrollRecords as $pr)
                                    <tr>
                                        <td class="p-2.5 border-l border-slate-200 font-bold text-primary">{{ $pr->payroll_month }}</td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-800">{{ $pr->payrollStatus?->status_name_ar ?? '—' }}</td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $pr->jobTitle?->title_name_ar ?? '—' }}</td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $pr->jobGrade?->grade_name_ar ?? '—' }}</td>
                                        @if($canManage)
                                            <td class="p-2.5 text-center whitespace-nowrap">
                                                <button type="button" data-update-url="{{ route('employees.payrolls.update', [$employee->employee_id, $pr->payroll_id]) }}" data-payroll='@json($pr)' onclick="openPayrollModal(this)" class="text-slate-500 hover:text-primary cursor-pointer"><i class="fa-solid fa-pen-to-square"></i></button>
                                                <form method="POST" action="{{ route('employees.payrolls.destroy', [$employee->employee_id, $pr->payroll_id]) }}" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" title="حذف سجل الراتب" aria-label="حذف سجل الراتب" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                                </form>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-slate-400 text-xs">لا توجد كشوف راتب مسجلة.</p>
                @endif
            </section>
        @endif

        {{-- 8. سجل طلبات التعديل (إن وجد) --}}
        @if($employee->changeRequests->count() > 0)
            <section id="content-tab-change-requests" data-profile-tab="change-requests" class="p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">سجل طلبات التعديل ({{ $employee->changeRequests->count() }})</h2>
                    @if($canManageChangeRequests && !$canManage)
                        <button type="button" onclick="openModal('modal-new-change-request')" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ طلب تعديل</button>
                    @endif
                </div>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-xs">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">المرجع</th>
                                <th class="p-2.5 border-l border-slate-200">الموضوع</th>
                                <th class="p-2.5 border-l border-slate-200">التاريخ</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <th class="p-2.5 text-center w-20">طباعة</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->changeRequests->sortByDesc('submitted_at') as $cr)
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-800">{{ $cr->reference_code }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $cr->action_summary }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold {{ $cr->status === 'applied' ? 'text-primary' : ($cr->status === 'rejected' ? 'text-rose-700' : 'text-slate-700') }}">
                                        {{ $cr->status_label }}
                                    </td>
                                    <td class="p-2.5 text-center">
                                        <a href="{{ route('change_requests.print', $cr->request_id) }}" target="_blank" class="text-slate-500 hover:text-primary"><i class="fa-solid fa-print"></i></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

    </div>
</div>

<!-- النوافذ المنبثقة للعمليات التفاعلية (Modals) -->
@if($canManage)
    @include('employees.modals.edit_basic')
    @include('employees.modals.edit_academic')
    @include('employees.modals.edit_administrative')
    @include('employees.modals.edit_hourly')
    @include('employees.modals.new_contract')
    @include('employees.modals.new_assignment')
    @include('employees.modals.edit_assignment')
    @include('employees.modals.new_unit_assignment')
    @include('employees.modals.new_rank_history')
    @include('employees.modals.new_payroll')
    @include('employees.modals.new_qual')
    @include('employees.modals.edit_qual')
@endif
@if($canManageDecisions)
    @include('employees.modals.new_decision')
@endif
@if($canManageChangeRequests)
    @include('employees.modals.new_change_request')
@endif
@if($canArchiveCreate)
    @include('employees.modals.new_doc')
@endif
@if($canArchiveUpdate)
    @include('employees.modals.edit_doc_meta')
@endif
@endsection

@section('scripts')
<script>
    function filterDocsTable(query) {
        query = (query || '').toLowerCase().trim();
        document.querySelectorAll('#table-all-documents .doc-row').forEach(el => {
            const text = el.getAttribute('data-search') || '';
            el.style.display = text.includes(query) ? '' : 'none';
        });
    }

    function openModal(id) {
        const modal = document.getElementById(id);
        if (modal) modal.classList.remove('hidden');
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        if (modal) modal.classList.add('hidden');
    }

    function openContractModal(btn = null) {
        const form = document.getElementById('form-contract');
        const methodInput = document.getElementById('contract-form-method');
        const titleEl = document.getElementById('contract-modal-title');
        if (!form) return;

        if (btn && btn.getAttribute('data-update-url')) {
            const c = JSON.parse(btn.getAttribute('data-contract') || '{}');
            form.action = btn.getAttribute('data-update-url');
            methodInput.value = 'PUT';
            titleEl.textContent = 'تعديل بيانات العقد';
            document.getElementById('contract_number_field').value = c.contract_number || '';
            document.getElementById('contract_wage_system_field').value = c.wage_system || 'hourly';
            document.getElementById('contract_approved_wage_field').value = c.approved_wage ?? '';
            document.getElementById('contract_weekly_hours_field').value = c.weekly_hours ?? '';
            document.getElementById('contract_start_date_field').value = c.contract_start_date ? c.contract_start_date.substring(0, 10) : '';
            document.getElementById('contract_end_date_field').value = c.contract_end_date ? c.contract_end_date.substring(0, 10) : '';
            document.getElementById('contract_notes_field').value = c.notes || '';
        } else {
            form.action = "{{ route('employees.contracts.store', $employee->employee_id) }}";
            methodInput.value = 'POST';
            titleEl.textContent = 'إضافة عقد متعاقد جديد';
            document.getElementById('contract_number_field').value = '';
            document.getElementById('contract_wage_system_field').value = 'hourly';
            document.getElementById('contract_approved_wage_field').value = '';
            document.getElementById('contract_weekly_hours_field').value = '';
            document.getElementById('contract_start_date_field').value = '{{ date('Y-m-d') }}';
            document.getElementById('contract_end_date_field').value = '';
            document.getElementById('contract_notes_field').value = '';
        }
        openModal('modal-contract');
    }

    function editQual(btnOrQual) {
        const isEl = btnOrQual instanceof HTMLElement;
        const qual = isEl ? JSON.parse(btnOrQual.getAttribute('data-qual') || '{}') : btnOrQual;
        const actionUrl = isEl ? btnOrQual.getAttribute('data-update-url') : '';
        if (actionUrl) document.getElementById('form-edit-qual').action = actionUrl;
        document.getElementById('edit_qual_level_id').value = qual.qualification_level_id || '';
        document.getElementById('edit_qual_degree_title').value = qual.degree_title || '';
        if (document.getElementById('edit_qual_specialization_id')) document.getElementById('edit_qual_specialization_id').value = qual.specialization_id || '';
        if (document.getElementById('edit_qual_university_id')) document.getElementById('edit_qual_university_id').value = qual.university_id || '';
        if (document.getElementById('edit_qual_country_id')) document.getElementById('edit_qual_country_id').value = qual.country_id || '';
        document.getElementById('edit_qual_graduation_date').value = qual.graduation_date ? qual.graduation_date.substring(0, 10) : '';
        if (document.getElementById('edit_qual_award_date')) document.getElementById('edit_qual_award_date').value = qual.award_date ? qual.award_date.substring(0, 10) : '';
        if (document.getElementById('edit_qual_study_mode')) document.getElementById('edit_qual_study_mode').value = qual.study_mode || '';
        if (document.getElementById('edit_qual_dispatch_decision_id')) document.getElementById('edit_qual_dispatch_decision_id').value = qual.dispatch_decision_id || '';
        document.getElementById('edit_qual_grade_or_gpa').value = qual.grade_or_gpa || '';
        if (document.getElementById('edit_qual_verification_status')) document.getElementById('edit_qual_verification_status').value = qual.verification_status || 'unknown';
        document.getElementById('edit_is_highest').checked = !!qual.is_highest_qualification;
        openModal('modal-edit-qual');
    }

    function openEditDocMetaModal(btn) {
        const form = document.getElementById('form-edit-doc-meta');
        if (!form) return;
        const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
        form.action = btn.getAttribute('data-update-url') || '';
        document.getElementById('edit_doc_meta_type_id').value = doc.document_type_id || '';
        document.getElementById('edit_doc_meta_title').value = doc.document_title || '';
        document.getElementById('edit_doc_meta_link_num').value = doc.auto_link_number || '';
        document.getElementById('edit_doc_meta_date').value = doc.document_date ? String(doc.document_date).substring(0, 10) : '';
        if (document.getElementById('edit_doc_meta_qual_id')) document.getElementById('edit_doc_meta_qual_id').value = doc.qualification_id || '';
        if (document.getElementById('edit_doc_meta_dec_id')) document.getElementById('edit_doc_meta_dec_id').value = doc.decision_id || '';
        document.getElementById('edit_doc_meta_confidential').checked = Boolean(doc.is_confidential);
        openModal('modal-edit-doc-meta');
    }

    function openEmployeeDecisionModal(btn) {
        const form = document.getElementById('form-employee-decision');
        if (!form) return;
        const methodEl = document.getElementById('emp_dec_method');
        const titleEl = document.getElementById('emp_dec_modal_title');
        if (btn) {
            const dec = JSON.parse(btn.getAttribute('data-dec') || '{}');
            form.action = btn.getAttribute('data-update-url') || '';
            methodEl.value = 'PUT';
            titleEl.textContent = 'تعديل بيانات القرار الإداري';
            document.getElementById('emp_dec_type_id').value = dec.decision_type_id || '';
            document.getElementById('emp_dec_number').value = dec.decision_number || '';
            if (document.getElementById('emp_dec_annual_number')) document.getElementById('emp_dec_annual_number').value = dec.annual_number || '';
            if (document.getElementById('emp_dec_year')) document.getElementById('emp_dec_year').value = dec.decision_year || '';
            document.getElementById('emp_dec_issue_date').value = dec.issue_date ? String(dec.issue_date).substring(0, 10) : '';
            document.getElementById('emp_dec_start_date').value = dec.effective_start_date ? String(dec.effective_start_date).substring(0, 10) : '';
            document.getElementById('emp_dec_end_date').value = dec.effective_end_date ? String(dec.effective_end_date).substring(0, 10) : '';
            document.getElementById('emp_dec_is_valid').value = dec.is_valid ? '1' : '0';
            document.getElementById('emp_dec_notes').value = dec.notes || '';
            if (document.getElementById('emp_dec_statement')) document.getElementById('emp_dec_statement').value = dec.statement || '';
            document.getElementById('emp_dec_existing_doc_id').value = '';
        } else {
            form.action = "{{ route('decisions.store') }}";
            methodEl.value = 'POST';
            titleEl.textContent = 'إصدار قرار إداري للكادر';
            document.getElementById('emp_dec_type_id').selectedIndex = 0;
            document.getElementById('emp_dec_number').value = '';
            if (document.getElementById('emp_dec_annual_number')) document.getElementById('emp_dec_annual_number').value = '';
            if (document.getElementById('emp_dec_year')) document.getElementById('emp_dec_year').value = "{{ date('Y') }}";
            document.getElementById('emp_dec_issue_date').value = "{{ date('Y-m-d') }}";
            document.getElementById('emp_dec_start_date').value = "{{ date('Y-m-d') }}";
            document.getElementById('emp_dec_end_date').value = '';
            document.getElementById('emp_dec_is_valid').value = '1';
            document.getElementById('emp_dec_notes').value = '';
            if (document.getElementById('emp_dec_statement')) document.getElementById('emp_dec_statement').value = '';
            document.getElementById('emp_dec_existing_doc_id').value = '';
        }
        openModal('modal-employee-decision');
    }

    function editAssignment(btnOrHist) {
        const isEl = btnOrHist instanceof HTMLElement;
        const hist = isEl ? JSON.parse(btnOrHist.getAttribute('data-hist') || '{}') : btnOrHist;
        const actionUrl = isEl ? btnOrHist.getAttribute('data-update-url') : '';
        if (actionUrl) document.getElementById('form-edit-assignment').action = actionUrl;
        document.getElementById('edit_assign_status_id').value = hist.employment_status_id || '';
        document.getElementById('edit_assign_position_id').value = hist.job_position_id || '';
        document.getElementById('edit_assign_job_title_id').value = hist.job_title_id || '';
        document.getElementById('edit_assign_start_date').value = hist.start_date ? hist.start_date.substring(0, 10) : '';
        document.getElementById('edit_assign_end_date').value = hist.end_date ? hist.end_date.substring(0, 10) : '';
        document.getElementById('edit_assign_notes').value = hist.notes || '';
        openModal('modal-edit-assignment');
    }

    function openUnitModal(btn) {
        const form = document.getElementById('form-unit-assignment');
        const methodInput = document.getElementById('unit_form_method');
        const title = document.getElementById('unit_modal_title');
        if (btn) {
            const ua = JSON.parse(btn.getAttribute('data-unit') || '{}');
            form.action = btn.getAttribute('data-update-url');
            methodInput.value = 'PUT';
            title.textContent = 'تعديل سجل الوحدة التنظيمية';
            document.getElementById('unit_modal_org_id').value = ua.organizational_unit_id || '';
            document.getElementById('unit_modal_start_date').value = ua.start_date ? ua.start_date.substring(0, 10) : '';
            document.getElementById('unit_modal_end_date').value = ua.end_date ? ua.end_date.substring(0, 10) : '';
            document.getElementById('unit_modal_is_primary').checked = !!ua.is_primary_unit;
        } else {
            form.action = "{{ route('employees.units.store', $employee->employee_id) }}";
            methodInput.value = 'POST';
            title.textContent = 'تسجيل انتقال / وحدة تنظيمية';
            document.getElementById('unit_modal_org_id').value = '';
            document.getElementById('unit_modal_start_date').value = "{{ date('Y-m-d') }}";
            document.getElementById('unit_modal_end_date').value = '';
            document.getElementById('unit_modal_is_primary').checked = true;
        }
        openModal('modal-unit-assignment');
    }

    function openRankModal(btn) {
        const form = document.getElementById('form-rank-history');
        if (!form) return;
        const methodInput = document.getElementById('rank_form_method');
        const title = document.getElementById('rank_modal_title');
        const rankSelect = document.getElementById('rank_modal_rank_id');
        if (btn) {
            Array.from(rankSelect.options).forEach(opt => { opt.disabled = false; });
            const rh = JSON.parse(btn.getAttribute('data-rank') || '{}');
            form.action = btn.getAttribute('data-update-url');
            methodInput.value = 'PUT';
            title.textContent = 'تعديل سجل الرتبة العلمية';
            rankSelect.value = rh.academic_rank_id || '';
            document.getElementById('rank_modal_start_date').value = rh.start_date ? rh.start_date.substring(0, 10) : '';
            document.getElementById('rank_modal_end_date').value = rh.end_date ? rh.end_date.substring(0, 10) : '';
            document.getElementById('rank_modal_is_current').checked = !!rh.is_current;
        } else {
            Array.from(rankSelect.options).forEach(opt => {
                opt.disabled = opt.getAttribute('data-allowed') === '0';
            });
            const firstAllowed = Array.from(rankSelect.options).find(opt => !opt.disabled);
            if (firstAllowed) rankSelect.value = firstAllowed.value;
            form.action = "{{ route('employees.ranks.store', $employee->employee_id) }}";
            methodInput.value = 'POST';
            title.textContent = 'إضافة رتبة علمية جديدة';
            document.getElementById('rank_modal_start_date').value = "{{ date('Y-m-d') }}";
            document.getElementById('rank_modal_end_date').value = '';
            document.getElementById('rank_modal_is_current').checked = true;
        }
        openModal('modal-rank-history');
    }

    function openPayrollModal(btn) {
        const form = document.getElementById('form-payroll-record');
        const methodInput = document.getElementById('payroll_form_method');
        const title = document.getElementById('payroll_modal_title');
        if (btn) {
            const pr = JSON.parse(btn.getAttribute('data-payroll') || '{}');
            form.action = btn.getAttribute('data-update-url');
            methodInput.value = 'PUT';
            title.textContent = 'تعديل كشف الراتب';
            document.getElementById('payroll_modal_month').value = pr.payroll_month || '';
            document.getElementById('payroll_modal_status_id').value = pr.payroll_status_id || '';
            document.getElementById('payroll_modal_title_id').value = pr.job_title_id || '';
            document.getElementById('payroll_modal_grade_id').value = pr.job_grade_id || '';
            document.getElementById('payroll_modal_notes').value = pr.notes || '';
        } else {
            form.action = "{{ route('employees.payrolls.store', $employee->employee_id) }}";
            methodInput.value = 'POST';
            title.textContent = 'إضافة كشف راتب شهري';
            document.getElementById('payroll_modal_month').value = "{{ now()->format('Y-m') }}";
            document.getElementById('payroll_modal_status_id').value = '';
            document.getElementById('payroll_modal_title_id').value = '';
            document.getElementById('payroll_modal_grade_id').value = '';
            document.getElementById('payroll_modal_notes').value = '';
        }
        openModal('modal-payroll-record');
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('[id^="modal-"]').forEach(el => el.classList.add('hidden'));
        }
    });

    document.querySelectorAll('[id^="modal-"]').forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === this) closeModal(this.id);
        });
    });
</script>

<script>
(function () {
    const btns = document.querySelectorAll('[data-tab-btn]');
    const panels = document.querySelectorAll('[data-profile-tab]');
    if (!btns.length) return;
    const keys = Array.from(btns).map(b => b.dataset.tabBtn);
    function activate(key, updateHash) {
        if (!keys.includes(key)) key = keys[0];
        panels.forEach(p => p.classList.toggle('hidden', p.dataset.profileTab !== key));
        btns.forEach(b => {
            const on = b.dataset.tabBtn === key;
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            b.classList.toggle('border-primary', on);
            b.classList.toggle('text-primary', on);
            b.classList.toggle('border-transparent', !on);
            b.classList.toggle('text-slate-600', !on);
        });
        if (updateHash) {
            try { history.replaceState(null, '', '#' + key); } catch (e) {}
        }
    }
    btns.forEach(b => b.addEventListener('click', () => activate(b.dataset.tabBtn, true)));
    window.addEventListener('hashchange', () => activate(location.hash.slice(1), false));
    activate(location.hash.slice(1), false);
})();
</script>
@endsection
