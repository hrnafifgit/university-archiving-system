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

{{-- عارض الصورة الشخصية المكبّرة (بنفس أسلوب واتساب) --}}
<div id="emp-photo-lightbox"
     role="dialog"
     aria-modal="true"
     aria-label="معاينة الصورة الشخصية"
     class="hidden fixed inset-0 z-[9999] bg-black/90 backdrop-blur-xs flex flex-col">
    <div class="flex items-center justify-between gap-3 px-4 py-3 text-white bg-gradient-to-b from-black/70 to-transparent shrink-0">
        <div class="flex items-center gap-2.5 min-w-0">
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
                    onclick="window.uasClosePhotoLightbox && window.uasClosePhotoLightbox()"
                    aria-label="إغلاق"
                    class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer transition">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>
    </div>
    <div id="emp-photo-lightbox-backdrop"
         class="flex-1 flex items-center justify-center p-4 sm:p-8 min-h-0 cursor-zoom-out"
         onclick="if(event.target === this) window.uasClosePhotoLightbox()">
        <img id="emp-photo-lightbox-img"
             src=""
             alt=""
             class="max-w-full max-h-[82vh] w-auto h-auto rounded-xl object-contain shadow-2xl select-none cursor-default">
    </div>
</div>
<script nonce="{{ $cspNonce ?? '' }}">
    window.uasOpenPhotoLightbox = function (trigger) {
        var box = document.getElementById('emp-photo-lightbox');
        var img = document.getElementById('emp-photo-lightbox-img');
        var nameEl = document.getElementById('emp-photo-lightbox-name');
        var editEl = document.getElementById('emp-photo-lightbox-edit');
        if (!box || !img || !trigger) return;
        var url = trigger.getAttribute('data-photo-url') || '';
        if (!url) return;
        img.src = url;
        img.alt = trigger.getAttribute('data-photo-name') || '';
        if (nameEl) nameEl.textContent = trigger.getAttribute('data-photo-name') || '';
        var editUrl = trigger.getAttribute('data-photo-edit-url') || '';
        if (editEl) {
            if (editUrl) {
                editEl.href = editUrl;
                editEl.classList.remove('hidden');
            } else {
                editEl.classList.add('hidden');
            }
        }
        box.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    };
    window.uasClosePhotoLightbox = function () {
        var box = document.getElementById('emp-photo-lightbox');
        var img = document.getElementById('emp-photo-lightbox-img');
        if (!box) return;
        box.classList.add('hidden');
        if (img) img.src = '';
        document.body.style.overflow = '';
    };
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') window.uasClosePhotoLightbox();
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
