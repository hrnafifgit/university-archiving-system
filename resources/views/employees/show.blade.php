@extends('layouts.app')

@section('title', 'ملف الكادر — ' . $employee->full_name_ar)

@php
    $photoDocId = $employee->photoDocument?->document_id;
    $archivedDocs = $employee->documents
        ->filter(fn ($d) => $d->document_id !== $photoDocId && $d->documentType?->type_name_ar !== 'الصورة الشخصية الرسمية')
        ->sortByDesc('document_date');
    $curr = $employee->active_employment;
    $currUnit = $employee->current_unit;
    $acadRank = $employee->current_academic_rank;
    $authUser = \App\Models\AppUser::current();
    $isSelf = $authUser?->isSelfOnly() ?? false;
    $isOwnProfile = (bool) ($isOwnProfile ?? ($authUser?->ownsEmployeeRecord((string) $employee->employee_id) ?? false));
    $canAccessEmployeesDir = (bool) ($authUser?->canAccessEmployeesDirectory() ?? false);
    $canCreateEmp = $authUser?->hasPermission('employees.create') ?? false;
    $canUpdateEmp = $authUser?->hasPermission('employees.update') ?? false;
    $canDeleteEmp = ($authUser?->isSystemOwner() ?? false) && ($authUser?->hasPermission('employees.delete') ?? false);
    $canManage = $canUpdateEmp;
    $canCreateDecisions = $authUser?->hasPermission('decisions.create') ?? false;
    $canUpdateDecisions = $authUser?->hasPermission('decisions.update') ?? false;
    $canDeleteDecisions = ($authUser?->isSystemOwner() ?? false) && ($authUser?->hasPermission('decisions.delete') ?? false);
    $canManageDecisions = $canCreateDecisions || $canUpdateDecisions;
    $canDownloadDocsZip = ($isOwnProfile && ($authUser?->canViewOwnProfile() ?? false))
        || ($authUser?->hasPermission('archive.view|employees.export|reports.view') ?? false);
    $canArchiveCreate = $authUser?->hasPermission('archive.create') ?? false;
    $canArchiveUpdate = $authUser?->hasPermission('archive.update') ?? false;
    $canDeleteDocs = ($authUser?->isSystemOwner() ?? false) && ($authUser?->hasPermission('archive.delete') ?? false);
    $canViewReports = $authUser?->hasPermission('reports.view') ?? false;
    $canRequestOwnProfileEdit = $isOwnProfile && ($authUser?->canRequestOwnProfileUpdate() ?? false);
    $canManageChangeRequests = $authUser?->canSubmitChangeRequestFor($employee) ?? false;
    $hasConflict = $employee->hasDualRoleConflict();
    $empDecisions = $employee->decisions->sortByDesc('issue_date');
@endphp

@section('content')

<div class="w-full flex-1 flex flex-col min-h-0 overflow-hidden">
    {{-- قالب ورقة سيرة ذاتية موحدة بهيدر علوي ثابت وجسم قابل للتمرير --}}
    <div class="w-full flex-1 flex flex-col min-h-0 bg-white border border-slate-300 rounded-md overflow-hidden">
        <div id="employee-show-sections"
             data-employee-id="{{ $employee->employee_id }}"
             data-live-url="{{ route('employees.live_sections', $employee->employee_id) }}"
             class="flex-1 flex flex-col min-h-0 overflow-hidden">
            @include('employees.partials.show._all_sections')
        </div>
    </div>
</div>
<!-- النوافذ المنبثقة للعمليات التفاعلية (Modals) -->
@if($canUpdateEmp)
    @include('employees.modals.edit_assignment')
    @include('employees.modals.edit_qual')
@endif
@if($canCreateEmp || $canUpdateEmp)
    @include('employees.modals.new_contract')
    @include('employees.modals.new_unit_assignment')
    @include('employees.modals.new_rank_history')
    @include('employees.modals.new_evaluation')
@endif
@if($canCreateEmp)
    @include('employees.modals.new_assignment')
    @include('employees.modals.new_qual')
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
@if(!empty($empAlertsSummary['can_view']))
    @include('employees.modals.employee_alerts')
@endif

@php
    $employeeShowConfig = [
        'contractsStoreUrl' => route('employees.contracts.store', $employee->employee_id),
        'decisionsStoreUrl' => route('decisions.store'),
        'unitsStoreUrl' => route('employees.units.store', $employee->employee_id),
        'ranksStoreUrl' => route('employees.ranks.store', $employee->employee_id),
        'today' => date('Y-m-d'),
        'year' => date('Y'),
        'month' => now()->format('Y-m'),
        'crEmpRecordId' => $employee->active_employment?->employment_record_id ?? '',
        'crRankHistoryId' => $employee->academicStaff?->currentRankAssignment?->academic_rank_id ?? '',
        'crGradeHistoryId' => $employee->administrativeStaff?->currentGradeAssignment?->job_grade_id ?? '',
        'empAlertsUrl' => route('employees.alerts', $employee->employee_id),
        'empAlertsSummary' => $empAlertsSummary ?? null,
    ];
@endphp
<script type="application/json" id="employee-show-config">@json($employeeShowConfig)</script>

{{-- عارض الصورة الشخصية على 3 مراحل (نفس أسلوب واتساب تماماً) --}}
{{-- المرحلة 1: بطاقة مربعة في منتصف الشاشة مع شريط معلومات + تعديل أسفلها --}}
<div id="emp-photo-card-overlay"
     role="dialog"
     aria-modal="true"
     aria-label="بطاقة الصورة الشخصية"
     class="hidden fixed inset-0 z-[9998] bg-black/50 backdrop-blur-[1px] flex items-center justify-center p-4"
     onclick="if(event.target === this) window.uasClosePhotoViewer()">
    <div class="w-72 sm:w-80 bg-white rounded-xl overflow-hidden shadow-2xl border border-slate-200 flex flex-col">
        {{-- الصورة المربعة — الضغط عليها ينقل للمرحلة 2 (ملء الشاشة) --}}
        <button type="button"
                id="emp-photo-card-img-btn"
                onclick="window.uasOpenPhotoFullscreen && window.uasOpenPhotoFullscreen()"
                title="اضغط لعرض الصورة بملء الشاشة"
                class="relative w-full aspect-square bg-slate-900 overflow-hidden cursor-zoom-in group block focus:outline-none">
            <img id="emp-photo-card-img"
                 src=""
                 alt=""
                 class="w-full h-full object-cover object-top group-hover:scale-[1.02] transition-transform duration-200">
            <div class="absolute inset-x-0 top-0 bg-gradient-to-b from-black/65 via-black/30 to-transparent px-3 py-2 text-right">
                <span id="emp-photo-card-name" class="text-white text-sm font-extrabold drop-shadow truncate block"></span>
            </div>
        </button>

        {{-- لوحة معلومات الصورة (تظهر/تختفي عند الضغط على أيقونة المعلومات) --}}
        <div id="emp-photo-card-info" class="hidden bg-slate-50 border-t border-slate-200 px-3 py-2 text-xs text-slate-700 space-y-1">
            <div class="font-bold text-slate-900 truncate" id="emp-photo-info-name"></div>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-compact text-slate-500">
                <span id="emp-photo-info-meta"></span>
                <span id="emp-photo-info-number" class="font-mono text-primary font-bold" dir="ltr"></span>
            </div>
            <div id="emp-photo-info-date" class="text-2xs text-slate-400"></div>
        </div>

        {{-- شريط الإجراءات السفلي: أيقونة المعلومات + زر التعديل --}}
        <div class="h-11 bg-white border-t border-slate-200 px-4 flex items-center justify-between">
            <button type="button"
                    id="emp-photo-info-toggle"
                    onclick="window.uasTogglePhotoInfo && window.uasTogglePhotoInfo()"
                    title="معلومات الصورة"
                    aria-label="معلومات الصورة"
                    class="inline-flex items-center gap-1.5 text-primary hover:bg-primary/10 px-2.5 py-1.5 rounded-lg text-xs font-bold cursor-pointer transition">
                <i class="fa-solid fa-circle-info text-base"></i>
                <span>معلومات</span>
            </button>

            <a id="emp-photo-card-edit"
               href="#"
               title="تعديل الصورة الشخصية"
               aria-label="تعديل الصورة الشخصية"
               class="hidden inline-flex items-center gap-1.5 text-slate-700 hover:text-primary hover:bg-slate-100 px-2.5 py-1.5 rounded-lg text-xs font-bold transition">
                <i class="fa-solid fa-pen text-sm"></i>
                <span>تعديل</span>
            </a>
        </div>
    </div>
</div>

{{-- المرحلة 2: عرض الصورة بملء الشاشة --}}
<div id="emp-photo-lightbox"
     role="dialog"
     aria-modal="true"
     aria-label="معاينة الصورة الشخصية بملء الشاشة"
     class="hidden fixed inset-0 z-[9999] bg-black/95 flex flex-col">
    <div class="flex items-center justify-between gap-3 px-4 py-3 text-white bg-gradient-to-b from-black/80 to-transparent shrink-0">
        <div class="flex items-center gap-2.5 min-w-0">
            <button type="button"
                    onclick="window.uasBackToPhotoCard && window.uasBackToPhotoCard()"
                    title="رجوع"
                    aria-label="رجوع"
                    class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer transition">
                <i class="fa-solid fa-arrow-right text-base"></i>
            </button>
            <span id="emp-photo-lightbox-name" class="text-sm sm:text-base font-extrabold truncate"></span>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <a id="emp-photo-lightbox-edit"
               href="#"
               class="hidden inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/15 hover:bg-white/25 text-white text-xs font-bold transition">
                <i class="fa-solid fa-pen text-[11px]"></i>
                <span>تعديل الصورة</span>
            </a>
            <button type="button"
                    id="emp-photo-lightbox-close"
                    onclick="window.uasClosePhotoViewer && window.uasClosePhotoViewer()"
                    aria-label="إغلاق"
                    class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer transition">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>
    </div>
    <div id="emp-photo-lightbox-backdrop"
         class="flex-1 flex items-center justify-center p-4 sm:p-8 min-h-0 cursor-zoom-out"
         onclick="if(event.target === this) window.uasBackToPhotoCard()">
        <img id="emp-photo-lightbox-img"
             src=""
             alt=""
             class="max-w-full max-h-[85vh] w-auto h-auto rounded-lg object-contain shadow-2xl select-none cursor-default">
    </div>
</div>
<script nonce="{{ $cspNonce ?? '' }}">
    window._uasPhotoState = { url: '', name: '', meta: '', number: '', date: '', editUrl: '' };

    window.uasOpenPhotoCard = function (trigger) {
        if (!trigger) return;
        var s = window._uasPhotoState;
        s.url = trigger.getAttribute('data-photo-url') || '';
        if (!s.url) return;
        s.name = trigger.getAttribute('data-photo-name') || '';
        s.meta = trigger.getAttribute('data-photo-meta') || '';
        s.number = trigger.getAttribute('data-photo-number') || '';
        s.date = trigger.getAttribute('data-photo-date') || '';
        s.editUrl = trigger.getAttribute('data-photo-edit-url') || '';

        var card = document.getElementById('emp-photo-card-overlay');
        var img = document.getElementById('emp-photo-card-img');
        var nameEl = document.getElementById('emp-photo-card-name');
        var editEl = document.getElementById('emp-photo-card-edit');
        var infoBox = document.getElementById('emp-photo-card-info');
        if (!card || !img) return;

        img.src = s.url;
        img.alt = s.name;
        if (nameEl) nameEl.textContent = s.name;
        if (infoBox) infoBox.classList.add('hidden');

        var iName = document.getElementById('emp-photo-info-name');
        var iMeta = document.getElementById('emp-photo-info-meta');
        var iNum = document.getElementById('emp-photo-info-number');
        var iDate = document.getElementById('emp-photo-info-date');
        if (iName) iName.textContent = s.name;
        if (iMeta) iMeta.textContent = s.meta;
        if (iNum) iNum.textContent = s.number ? ('#' + s.number) : '';
        if (iDate) iDate.textContent = s.date ? ('تاريخ رفع الصورة: ' + s.date) : '';

        if (editEl) {
            if (s.editUrl) {
                editEl.href = s.editUrl;
                editEl.classList.remove('hidden');
            } else {
                editEl.classList.add('hidden');
            }
        }
        card.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    };

    window.uasTogglePhotoInfo = function () {
        var infoBox = document.getElementById('emp-photo-card-info');
        if (infoBox) infoBox.classList.toggle('hidden');
    };

    window.uasOpenPhotoFullscreen = function () {
        var s = window._uasPhotoState;
        if (!s.url) return;
        var card = document.getElementById('emp-photo-card-overlay');
        var box = document.getElementById('emp-photo-lightbox');
        var img = document.getElementById('emp-photo-lightbox-img');
        var nameEl = document.getElementById('emp-photo-lightbox-name');
        var editEl = document.getElementById('emp-photo-lightbox-edit');
        if (!box || !img) return;
        if (card) card.classList.add('hidden');
        img.src = s.url;
        img.alt = s.name;
        if (nameEl) nameEl.textContent = s.name;
        if (editEl) {
            if (s.editUrl) {
                editEl.href = s.editUrl;
                editEl.classList.remove('hidden');
            } else {
                editEl.classList.add('hidden');
            }
        }
        box.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    };

    window.uasBackToPhotoCard = function () {
        var card = document.getElementById('emp-photo-card-overlay');
        var box = document.getElementById('emp-photo-lightbox');
        if (box) box.classList.add('hidden');
        if (card && window._uasPhotoState.url) card.classList.remove('hidden');
    };

    window.uasClosePhotoViewer = function () {
        var card = document.getElementById('emp-photo-card-overlay');
        var box = document.getElementById('emp-photo-lightbox');
        var img1 = document.getElementById('emp-photo-card-img');
        var img2 = document.getElementById('emp-photo-lightbox-img');
        if (card) card.classList.add('hidden');
        if (box) box.classList.add('hidden');
        if (img1) img1.src = '';
        if (img2) img2.src = '';
        document.body.style.overflow = '';
    };

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var box = document.getElementById('emp-photo-lightbox');
        if (box && !box.classList.contains('hidden')) {
            window.uasBackToPhotoCard();
        } else {
            window.uasClosePhotoViewer();
        }
    });
</script>
@if($canManageChangeRequests && request('action') === 'request_change')
<script nonce="{{ $cspNonce ?? '' }}">
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof openModal === 'function') {
            openModal('modal-new-change-request');
        }
    });
</script>
@endif
@endsection
