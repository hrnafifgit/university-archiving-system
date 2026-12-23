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

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0">
        @if($isOwnProfile)
            @if($canRequestOwnProfileEdit)
                <x-subnav-action onclick="openModal('modal-new-change-request')"
                                 variant="primary"
                                 icon="fa-solid fa-pen"
                                 label="تعديل"
                                 title="تقديم طلب تعديل البيانات الشخصية عبر مسار الاعتماد" />
            @endif
        @elseif($canManage)
            <x-subnav-action :href="route('employees.edit', $employee->employee_id)"
                             variant="secondary"
                             icon="fa-solid fa-pen"
                             label="تعديل"
                             title="تعديل بيانات الكادر" />
        @endif
        @if(! $isOwnProfile && $canManageChangeRequests)
            <x-subnav-action onclick="openModal('modal-new-change-request')"
                             variant="secondary"
                             icon="fa-solid fa-code-pull-request"
                             label="طلب تعديل"
                             title="رفع طلب تعديل" />
        @endif
        @if($canArchiveCreate)
            <x-subnav-action onclick="openModal('modal-new-doc')"
                             variant="primary"
                             icon="fa-solid fa-cloud-arrow-up"
                             label="أرشفة"
                             title="أرشفة وثيقة جديدة" />
        @endif
        @if($canViewReports)
            <x-subnav-action :href="route('reports.index', ['employee_id' => $employee->employee_id])"
                             variant="secondary"
                             icon="fa-solid fa-print"
                             label="بيان حالة"
                             title="طباعة بيان حالة" />
        @endif
        @if($canDeleteEmp)
            <form method="POST" action="{{ route('employees.toggle_active', $employee->employee_id) }}" class="m-0 inline-flex shrink-0"
                  onsubmit="return submitConfirm(event, '{{ $employee->is_active ? 'هل تريد تعطيل ملف هذا الكادر (نشط = 0)؟' : 'هل تريد إعادة تفعيل ملف هذا الكادر (نشط = 1)؟' }}');">
                @csrf
                <x-subnav-action type="submit"
                                 :variant="$employee->is_active ? 'danger' : 'secondary'"
                                 :icon="$employee->is_active ? 'fa-solid fa-ban' : 'fa-solid fa-circle-check text-emerald-600'"
                                 :label="$employee->is_active ? 'تعطيل' : 'تفعيل'"
                                 :title="$employee->is_active ? 'تعطيل ملف الكادر' : 'إعادة تفعيل ملف الكادر'" />
            </form>
        @endif
        @if($canAccessEmployeesDir)
            <x-subnav-action :href="route('employees.index')"
                             variant="secondary"
                             icon="fa-solid fa-arrow-right"
                             title="العودة لسجل الكادر">
                <span class="text-[11px] md:text-xs leading-none">رجوع</span>
            </x-subnav-action>
        @endif
    </div>
@endsection

@section('content')

<div class="w-full pb-12 md:pb-4">
    {{-- قالب ورقة سيرة ذاتية موحدة بخلفية بيضاء متصلة وحدود خطية رفيعة --}}
    <div class="w-full bg-white border border-slate-300 rounded-md overflow-hidden">
        <div id="employee-show-sections"
             data-employee-id="{{ $employee->employee_id }}"
             data-live-url="{{ route('employees.live_sections', $employee->employee_id) }}"
             class="divide-y divide-slate-200">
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
@endif
@if($canCreateEmp)
    @include('employees.modals.new_assignment')
    @include('employees.modals.new_qual')
@endif
@if($canCreateDecisions || $canUpdateDecisions)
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
