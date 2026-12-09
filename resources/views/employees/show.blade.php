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
    $canCreateEmp = $authUser?->hasPermission('employees.create') ?? false;
    $canUpdateEmp = $authUser?->hasPermission('employees.update') ?? false;
    $canDeleteEmp = ($authUser?->isSystemOwner() ?? false) && ($authUser?->hasPermission('employees.delete') ?? false);
    $canManage = $canUpdateEmp;
    $canCreateDecisions = $authUser?->hasPermission('decisions.create') ?? false;
    $canUpdateDecisions = $authUser?->hasPermission('decisions.update') ?? false;
    $canDeleteDecisions = ($authUser?->isSystemOwner() ?? false) && ($authUser?->hasPermission('decisions.delete') ?? false);
    $canManageDecisions = $canCreateDecisions || $canUpdateDecisions;
    $canDownloadDocsZip = $authUser?->hasPermission('archive.view|employees.export|reports.view') ?? false;
    $canArchiveCreate = $authUser?->hasPermission('archive.create') ?? false;
    $canArchiveUpdate = $authUser?->hasPermission('archive.update') ?? false;
    $canDeleteDocs = ($authUser?->isSystemOwner() ?? false) && ($authUser?->hasPermission('archive.delete') ?? false);
    $canViewReports = $authUser?->hasPermission('reports.view') ?? false;
    $canManageChangeRequests = $authUser?->hasPermission('change_requests.create') ?? false;
    $isSelf = $authUser?->isSelfOnly() ?? false;
    $apStatus = $employee->approval_status ?? 'approved';
    $hasConflict = $employee->hasDualRoleConflict();
    $empDecisions = $employee->decisions->sortByDesc('issue_date');
@endphp

<div class="w-full pb-12 md:pb-4">
    {{-- قالب ورقة سيرة ذاتية موحدة بخلفية بيضاء متصلة وحدود خطية رفيعة --}}
    <div class="w-full bg-white border border-slate-300 rounded-md divide-y divide-slate-200">

    @include('employees.partials.show._header')
    @include('employees.partials.show._personal')
    @include('employees.partials.show._qualifications')
    @include('employees.partials.show._career')
    @include('employees.partials.show._decisions')
    @include('employees.partials.show._documents')
    @include('employees.partials.show._payroll')
    @include('employees.partials.show._change_requests')
<!-- النوافذ المنبثقة للعمليات التفاعلية (Modals) -->
@if($canUpdateEmp)
    @include('employees.modals.edit_basic')
    @include('employees.modals.edit_academic')
    @include('employees.modals.edit_administrative')
    @include('employees.modals.edit_hourly')
    @include('employees.modals.edit_assignment')
    @include('employees.modals.edit_qual')
@endif
@if($canCreateEmp)
    @include('employees.modals.new_contract')
    @include('employees.modals.new_assignment')
    @include('employees.modals.new_unit_assignment')
    @include('employees.modals.new_rank_history')
    @include('employees.modals.new_payroll')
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

@php
    $employeeShowConfig = [
        'contractsStoreUrl' => route('employees.contracts.store', $employee->employee_id),
        'decisionsStoreUrl' => route('decisions.store'),
        'unitsStoreUrl' => route('employees.units.store', $employee->employee_id),
        'ranksStoreUrl' => route('employees.ranks.store', $employee->employee_id),
        'payrollsStoreUrl' => route('employees.payrolls.store', $employee->employee_id),
        'today' => date('Y-m-d'),
        'year' => date('Y'),
        'month' => now()->format('Y-m'),
        'crEmpRecordId' => $employee->active_employment?->employment_record_id ?? '',
        'crRankHistoryId' => $employee->academicStaff?->currentRankAssignment?->rank_history_id ?? '',
        'crGradeHistoryId' => $employee->administrativeStaff?->currentGradeAssignment?->admin_grade_history_id ?? '',
        'crPayrollId' => $employee->latestPayroll?->payroll_id ?? '',
    ];
@endphp
<script type="application/json" id="employee-show-config">@json($employeeShowConfig)</script>
@endsection
