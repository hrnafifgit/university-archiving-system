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
