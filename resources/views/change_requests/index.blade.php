@extends('layouts.app')

@section('title', 'جامعة إب - سجل الاعتمادات')

@section('content')
@php
    $canApproveCr = in_array('change_requests.approve', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN';
    $catLabels = \App\Support\StaffConstants::CHANGE_REQUEST_CATEGORIES;
    $statusClasses = [
        'pending'   => 'bg-white text-slate-700 border-slate-200',
        'in_review' => 'bg-white text-slate-700 border-slate-200',
        'approved'  => 'bg-primary/5 text-primary border-primary/20',
        'applied'   => 'bg-primary/5 text-primary border-primary/20',
        'rejected'  => 'bg-white text-rose-700 border-rose-200',
    ];
    $statusDots = [
        'pending'   => 'bg-amber-500',
        'in_review' => 'bg-primary',
        'approved'  => 'bg-primary',
        'applied'   => 'bg-primary',
        'rejected'  => 'bg-rose-500',
    ];
    $statusLabels = [
        'pending'   => 'بانتظار المراجعة',
        'in_review' => 'قيد المراجعة',
        'approved'  => 'معتمد',
        'applied'   => 'معتمد ومطبّق',
        'rejected'  => 'مرفوض',
    ];
    $hasCrFilters = (request('status') && request('status') !== 'all')
        || (request('category') && request('category') !== 'all')
        || (request('request_type') && request('request_type') !== 'all')
        || (request('competent_authority') && request('competent_authority') !== 'all')
        || (request('stage') && request('stage') !== 'all')
        || (request('sender_id') && request('sender_id') !== 'all')
        || (request('queue') && request('queue') !== 'all')
        || request('search')
        || request('sla') === 'overdue';
    $openCount = (int) ($stats['pending'] ?? 0) + (int) ($stats['in_review'] ?? 0);
    $myTurnCount = (int) ($stats['my_turn'] ?? 0);
    $hasExplicitFilter = request()->filled('status') || request()->filled('request_type') || request()->filled('competent_authority') || request()->filled('search');
    $defaultQueue = ($user->isSelfOnly() || $hasExplicitFilter) ? 'all' : 'my_turn';
    $activeQueue = request('queue', $defaultQueue);
@endphp

<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    {{-- شريط التحكم والفلترة الموحد (صف واحد مضغوط) --}}
    <div class="bg-white border border-slate-200 p-2 px-3 flex flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none">
        <div class="flex flex-wrap items-center gap-1.5 text-xs shrink-0">
            @if(!$user->isSelfOnly())
                <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'status', 'page']), ['queue' => 'my_turn'])) }}"
                   class="px-2.5 py-1 rounded-md font-bold border transition {{ $activeQueue === 'my_turn' && !request('status') ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }}">
                    بانتظار الموافقة <span class="font-mono text-[11px] opacity-80 mr-1">{{ $myTurnCount }}</span>
                </a>
            @endif
            <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'status', 'page']), ['queue' => 'all', 'status' => 'applied'])) }}"
               class="px-2.5 py-1 rounded-md font-bold border transition {{ request('status') === 'applied' ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }}">
                المعتمدة <span class="font-mono text-[11px] opacity-80 mr-1">{{ $stats['applied'] ?? 0 }}</span>
            </a>
            <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'status', 'page']), ['queue' => 'all', 'status' => 'rejected'])) }}"
               class="px-2.5 py-1 rounded-md font-bold border transition {{ request('status') === 'rejected' ? 'bg-rose-700 text-white border-rose-700' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }}">
                المرفوضة <span class="font-mono text-[11px] opacity-80 mr-1">{{ $stats['rejected'] ?? 0 }}</span>
            </a>
            <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'status', 'page']), ['queue' => 'all'])) }}"
               class="px-2.5 py-1 rounded-md font-bold border transition {{ $activeQueue === 'all' && !request('status') ? 'bg-slate-800 text-white border-slate-800' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }}">
                الكل <span class="font-mono text-[11px] opacity-80 mr-1">{{ $stats['total'] ?? 0 }}</span>
            </a>
        </div>

        <form method="GET" action="{{ route('change_requests.index') }}" class="flex flex-wrap items-center gap-1.5 flex-1 justify-end min-w-0 text-xs">
            <input type="hidden" name="queue" value="{{ $activeQueue }}">

            <div class="relative w-full sm:w-44 shrink-0">
                <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                       placeholder="بحث بالاسم أو الرقم..."
                       class="w-full bg-slate-50 border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
            </div>

            <select name="status" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-32">
                <option value="all" {{ request('status') === 'all' || !request('status') ? 'selected' : '' }}>كل الحالات</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>بانتظار المراجعة</option>
                <option value="in_review" {{ request('status') === 'in_review' ? 'selected' : '' }}>قيد المراجعة</option>
                <option value="applied" {{ request('status') === 'applied' ? 'selected' : '' }}>معتمد ومطبّق</option>
                <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>مرفوض</option>
            </select>

            <select name="stage" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-32">
                <option value="all">كل المراحل</option>
                <option value="dept" {{ request('stage') === 'dept' ? 'selected' : '' }}>رئاسة القسم</option>
                <option value="faculty" {{ request('stage') === 'faculty' ? 'selected' : '' }}>عمادة الكلية</option>
                <option value="university" {{ request('stage') === 'university' ? 'selected' : '' }}>الجامعة</option>
                <option value="system" {{ request('stage') === 'system' ? 'selected' : '' }}>الاعتماد النهائي</option>
            </select>

            <select name="request_type" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-36">
                <option value="all">كل الأنواع</option>
                @foreach(\App\Support\StaffConstants::CHANGE_REQUEST_TYPES as $tKey => $tLabel)
                    <option value="{{ $tKey }}" {{ request('request_type') === $tKey ? 'selected' : '' }}>{{ $tLabel }}</option>
                @endforeach
            </select>

            @if($hasCrFilters)
                <a href="{{ route('change_requests.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1 px-2 rounded-md text-xs transition border border-slate-300 shrink-0" title="إلغاء التصفية">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            @endif

            <span class="bg-slate-100 border border-slate-200 text-slate-700 font-mono text-[11px] px-2 py-1 rounded-md shrink-0">
                المعروض: <strong>{{ $requests->total() }}</strong>
            </span>
        </form>
    </div>

    {{-- سجل الطلبات (بطاقات للهاتف + جدول مكتبي هادئ للديسكتوب) --}}
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">

        {{-- بطاقات الهاتف --}}
        <div class="md:hidden divide-y divide-slate-100">
            @forelse ($requests as $req)
                @php
                    $isOpenCr = in_array($req->status, ['pending', 'in_review']);
                    $slaHours = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
                    $isSlaOverdue = $isOpenCr && $slaHours > 48;
                    $currentStage = $req->current_stage;
                    $stageLabel = $req->current_stage_label;
                    $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
                    $canProcessThisMobile = $isOpenCr && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
                @endphp
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start gap-2 min-w-0 flex-1">
                            @if($isOpenCr && $canApproveCr)
                                <input type="checkbox" value="{{ $req->request_id }}" class="cr-bulk-checkbox mt-1 rounded border-slate-300 text-primary cursor-pointer shrink-0">
                            @endif
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('employees.show', $req->employee_id) }}" class="font-bold text-primary hover:underline block truncate">
                                    {{ $req->employee->full_name_ar ?? 'غير محدد' }}
                                </a>
                                <div class="text-[11px] text-slate-500 flex flex-wrap items-center gap-1.5 mt-0.5">
                                    <span class="font-mono">{{ $req->reference_code }}</span>
                                    <span>·</span>
                                    <span>{{ $catLabels[$req->change_category] ?? $req->change_category }}</span>
                                    <span>·</span>
                                    <span class="font-mono">{{ $req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d') : '—' }}</span>
                                    @if($isSlaOverdue)
                                        <span class="text-rose-700 font-semibold">· متأخر ({{ $slaHours }}س)</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[11px] font-medium border shrink-0 {{ $statusClasses[$req->status] ?? 'bg-slate-100 text-slate-700 border-slate-200' }}">
                            {{ $statusLabels[$req->status] ?? $req->status }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-500">
                        <span>المرسل: {{ $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—' }}</span>
                        @if($isOpenCr)
                            <span>بانتظار: <strong class="text-slate-700">{{ $stageLabel }}</strong></span>
                        @endif
                    </div>

                    <div class="text-[11px] bg-slate-50 border border-slate-200 rounded p-2 space-y-1">
                        <div class="font-bold text-slate-800">{{ $req->action_summary }}</div>
                        @if($req->notes)
                            <div class="text-slate-600">{{ $req->notes }}</div>
                        @endif
                        @php $formattedChanges = $req->formatted_changes; @endphp
                        @if(count($formattedChanges) > 0)
                            <details>
                                <summary class="text-primary hover:underline font-semibold cursor-pointer select-none">مقارنة القيم ({{ count($formattedChanges) }})</summary>
                                <div class="mt-1 space-y-1 pt-1 border-t border-slate-200">
                                    @foreach($formattedChanges as $chg)
                                        <div class="flex items-start justify-between gap-2 border-b border-slate-200/60 last:border-b-0 pb-0.5 last:pb-0">
                                            <span class="text-slate-600 shrink-0">{{ $chg['label'] }}:</span>
                                            <span class="font-mono text-slate-900 break-all">
                                                @if($chg['old'] !== '—')
                                                    <span class="text-slate-400 line-through ml-1">{{ $chg['old'] }}</span>
                                                    <span class="text-slate-400 ml-1">←</span>
                                                @endif
                                                <span class="font-bold text-primary">{{ $chg['new'] }}</span>
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-100">
                        <span class="text-[11px] text-slate-500">{{ $req->competent_authority_label }}</span>
                        <div class="flex items-center gap-1">
                            <a href="{{ route('change_requests.print', $req->request_id) }}" target="_blank" class="p-1 px-1.5 rounded text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200" title="طباعة">
                                <i class="fa-solid fa-print text-xs"></i>
                            </a>
                            @if($canProcessThisMobile)
                                @php
                                    $crDetailsMobile = [
                                        'reference' => $req->reference_code,
                                        'employee_name' => $req->employee->full_name_ar ?? 'غير محدد',
                                        'employee_number' => $req->employee->employee_number ?? 'بدون رقم',
                                        'staff_type' => $req->employee->staff_type_label ?? '—',
                                        'unit_name' => ($req->employee?->current_unit?->parent?->unit_name_ar ? $req->employee->current_unit->parent->unit_name_ar . ' / ' : '') . ($req->employee?->current_unit?->unit_name_ar ?? 'غير محدد'),
                                        'request_type' => $req->request_type_label,
                                        'category' => $req->category_label,
                                        'competent_authority' => $req->competent_authority_label,
                                        'requester' => $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—',
                                        'submitted_at' => $req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d H:i') : '—',
                                        'summary' => $req->action_summary,
                                        'notes' => $req->notes ?? '',
                                        'changes' => $req->formatted_changes,
                                        'approvals' => $req->approvals->map(function ($a) use ($req) {
                                            return [
                                                'level' => \App\Services\WorkflowService::levelLabel($a->approval_level, $req->competent_authority),
                                                'approver' => $a->approver?->display_name ?? $a->approver?->username ?? '—',
                                                'action' => $a->action === 'approved' ? 'موافقة' : ($a->action === 'rejected' ? 'رفض' : $a->action),
                                                'notes' => $a->notes ?? '',
                                                'acted_at' => $a->acted_at ? \Carbon\Carbon::parse($a->acted_at)->format('Y-m-d H:i') : '',
                                            ];
                                        })->values()->all(),
                                    ];
                                @endphp
                                <button type="button"
                                        data-process-url="{{ route('change_requests.process', $req->request_id) }}"
                                        data-request-details="{{ json_encode($crDetailsMobile, JSON_UNESCAPED_UNICODE) }}"
                                        onclick="openApprovalModal(this)"
                                        class="bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded font-bold cursor-pointer">
                                    مراجعة
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-10 text-center text-slate-400 text-xs">لا توجد طلبات.</div>
            @endforelse
        </div>

        {{-- جدول الديسكتوب --}}
        <div class="hidden md:block flex-1 overflow-x-auto overflow-y-auto min-h-0 relative">
            <table class="w-full min-w-[960px] table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        @if($canApproveCr)
                            <th class="py-2.5 px-2 w-8 text-center">
                                <input type="checkbox" id="cr-select-all" class="rounded border-slate-300 text-primary cursor-pointer" title="تحديد الكل">
                            </th>
                        @endif
                        <th class="py-2.5 px-2 w-10 text-center text-slate-500">#</th>
                        <th class="py-2.5 px-2.5 w-40 text-slate-900">الكادر المعني</th>
                        <th class="py-2.5 px-2.5 w-32 text-slate-700">نوع الطلب</th>
                        <th class="py-2.5 px-2.5 w-24 text-slate-700">مقدم الطلب</th>
                        <th class="py-2.5 px-2 w-24 text-center text-slate-700">التاريخ</th>
                        <th class="py-2.5 px-2.5 text-slate-700">التعديل المطلوب</th>
                        <th class="py-2.5 px-2 w-28 text-center text-slate-700">المرحلة</th>
                        <th class="py-2.5 px-2.5 w-32 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-2.5 w-32 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    @forelse ($requests as $idx => $req)
                        @php
                            $isOpenRow = in_array($req->status, ['pending', 'in_review']);
                            $slaHoursRow = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
                            $isSlaOverdueRow = $isOpenRow && $slaHoursRow > 48;
                            $currentStage = $req->current_stage;
                            $stageLabel = $req->current_stage_label;
                            $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
                            $canProcessThisRow = $isOpenRow && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
                            $latestRev = $req->approvals->sortByDesc('acted_at')->first();
                            $canResubmitThisRow = $isOpenRow
                                && $latestRev
                                && $latestRev->action === 'revision_requested'
                                && ($req->requested_by_user_id === $user->user_id || $user->isSuperAdmin())
                                && $user->hasPermission('change_requests.create');
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition {{ $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30' }}">
                            @if($canApproveCr)
                                <td class="py-2.5 px-2 text-center">
                                    @if($isOpenRow)
                                        <input type="checkbox" value="{{ $req->request_id }}" class="cr-bulk-checkbox rounded border-slate-300 text-primary cursor-pointer">
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>
                            @endif
                            <td class="py-2.5 px-2.5 text-center text-slate-400 font-mono">{{ $requests->firstItem() + $idx }}</td>
                            <td class="py-2.5 px-3 max-w-0 truncate">
                                <a href="{{ route('employees.show', $req->employee_id) }}" class="font-bold text-primary hover:underline block truncate" title="{{ $req->employee->full_name_ar ?? '' }}">
                                    {{ $req->employee->full_name_ar ?? 'غير محدد' }}
                                </a>
                            </td>
                            <td class="py-2.5 px-2.5 max-w-0 truncate">
                                <span class="text-slate-800 font-semibold block truncate" title="{{ $req->request_type_label }} — {{ $catLabels[$req->change_category] ?? $req->change_category }}">
                                    {{ $req->request_type_label }}
                                </span>
                            </td>
                            <td class="py-2.5 px-2.5 max-w-0 truncate text-slate-700">
                                <span class="font-medium text-slate-700 block truncate" title="{{ $req->requestedBy?->display_name ?? $req->requestedBy?->username }}">
                                    {{ $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-2 text-center font-mono whitespace-nowrap font-normal {{ $isSlaOverdueRow ? 'text-rose-700 font-semibold' : 'text-slate-600' }}" title="{{ $isSlaOverdueRow ? 'متأخر ' . $slaHoursRow . ' ساعة' : '' }}">
                                {{ $req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d') : '—' }}
                            </td>
                            <td class="py-2.5 px-2.5 max-w-0">
                                @php $formattedChanges = $req->formatted_changes; @endphp
                                <div class="flex items-center justify-between gap-2 min-w-0">
                                    <span class="text-xs font-medium text-slate-800 truncate" title="{{ $req->action_summary }}">
                                        {{ $req->action_summary }}
                                    </span>
                                    @if(count($formattedChanges) > 1)
                                        <details class="text-[11px] font-normal shrink-0">
                                            <summary class="text-primary hover:underline font-semibold cursor-pointer select-none">التفاصيل ({{ count($formattedChanges) }})</summary>
                                            <div class="bg-slate-50 border border-slate-200 rounded p-2 mt-1 text-[11px] space-y-1 max-h-40 overflow-y-auto">
                                                @foreach($formattedChanges as $chg)
                                                    <div class="flex items-start justify-between gap-2 border-b border-slate-200/60 last:border-b-0 pb-0.5 last:pb-0">
                                                        <span class="text-slate-600 shrink-0 font-semibold">{{ $chg['label'] }}:</span>
                                                        <span class="font-mono text-slate-900 break-all">
                                                            @if($chg['old'] !== '—')
                                                                <span class="text-slate-400 line-through ml-1">{{ $chg['old'] }}</span>
                                                                <span class="text-slate-400 ml-1">←</span>
                                                            @endif
                                                            <span class="font-bold text-primary">{{ $chg['new'] }}</span>
                                                        </span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif
                                </div>
                            </td>
                            <td class="py-2.5 px-3 text-center text-slate-600 font-normal truncate">
                                @if($isOpenRow)
                                    <span class="text-[11px] {{ $isMyTurn ? 'font-bold text-primary' : 'text-slate-600' }}" title="بانتظار: {{ $stageLabel }}">
                                        {{ $stageLabel }}
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-medium border {{ $statusClasses[$req->status] ?? 'bg-white text-slate-700 border-slate-200' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$req->status] ?? 'bg-slate-400' }}"></span>
                                    {{ $statusLabels[$req->status] ?? $req->status }}
                                </span>
                            </td>
                            <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <a href="{{ route('change_requests.print', $req->request_id) }}" target="_blank"
                                       class="p-1 px-1.5 rounded text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200 transition"
                                       title="طباعة">
                                        <i class="fa-solid fa-print text-xs"></i>
                                    </a>
                                    @if($canResubmitThisRow)
                                        <button type="button"
                                                data-resubmit-url="{{ route('change_requests.resubmit', $req->request_id) }}"
                                                data-proposed='@json($req->requested_values ?? [])'
                                                data-notes="{{ $req->notes ?? '' }}"
                                                onclick="openResubmitModal(this, '{{ addslashes($req->employee->full_name_ar ?? '') }}')"
                                                class="bg-amber-600 hover:bg-amber-700 text-white px-2.5 py-1 rounded font-bold transition cursor-pointer text-[11px]">
                                            تعديل وإرسال
                                        </button>
                                    @endif
                                    @if($canProcessThisRow)
                                        @php
                                            $crDetailsRow = [
                                                'reference' => $req->reference_code,
                                                'employee_name' => $req->employee->full_name_ar ?? 'غير محدد',
                                                'employee_number' => $req->employee->employee_number ?? 'بدون رقم',
                                                'staff_type' => $req->employee->staff_type_label ?? '—',
                                                'unit_name' => ($req->employee?->current_unit?->parent?->unit_name_ar ? $req->employee->current_unit->parent->unit_name_ar . ' / ' : '') . ($req->employee?->current_unit?->unit_name_ar ?? 'غير محدد'),
                                                'request_type' => $req->request_type_label,
                                                'category' => $req->category_label,
                                                'competent_authority' => $req->competent_authority_label,
                                                'requester' => $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—',
                                                'submitted_at' => $req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d H:i') : '—',
                                                'summary' => $req->action_summary,
                                                'notes' => $req->notes ?? '',
                                                'changes' => $req->formatted_changes,
                                                'approvals' => $req->approvals->map(function ($a) use ($req) {
                                                    return [
                                                        'level' => \App\Services\WorkflowService::levelLabel($a->approval_level, $req->competent_authority),
                                                        'approver' => $a->approver?->display_name ?? $a->approver?->username ?? '—',
                                                        'action' => $a->action === 'approved' ? 'موافقة' : ($a->action === 'rejected' ? 'رفض' : $a->action),
                                                        'notes' => $a->notes ?? '',
                                                        'acted_at' => $a->acted_at ? \Carbon\Carbon::parse($a->acted_at)->format('Y-m-d H:i') : '',
                                                    ];
                                                })->values()->all(),
                                            ];
                                        @endphp
                                        <button type="button"
                                                data-process-url="{{ route('change_requests.process', $req->request_id) }}"
                                                data-request-details="{{ json_encode($crDetailsRow, JSON_UNESCAPED_UNICODE) }}"
                                                onclick="openApprovalModal(this)"
                                                class="bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded font-bold transition cursor-pointer text-[11px]">
                                            مراجعة
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canApproveCr ? 10 : 9 }}" class="py-12 text-center text-slate-400 font-medium bg-white">
                                لا توجد طلبات مطابقة لمعايير البحث.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($requests->hasPages())
            <div class="p-2.5 border-t border-slate-200 bg-slate-50 text-xs">
                {{ $requests->links() }}
            </div>
        @endif
    </div>
</div>

{{-- نافذة تعديل وإعادة إرسال الطلب المعاد للمراجعة --}}
<div id="resubmitModal" class="fixed inset-0 bg-black/40 backdrop-blur-xs z-50 hidden flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white rounded-lg shadow-2xl border border-slate-200 w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-amber-50 border-b border-amber-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-amber-900 flex items-center gap-2">
                <i class="fa-solid fa-rotate-right text-amber-700"></i> تعديل وإعادة إرسال الطلب
            </span>
            <button type="button" onclick="closeResubmitModal()" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>

        <form id="resubmitForm" method="POST" action="" class="p-4 space-y-3 overflow-y-auto flex-1 text-xs">
            @csrf
            @method('PUT')
            <div><span class="text-slate-500">الكادر:</span> <strong id="resubmitEmpName" class="text-slate-800"></strong></div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">القيم المعدلة (JSON):</label>
                <textarea id="resubmitProposedRaw" name="proposed_changes_raw" rows="4" dir="ltr" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 font-mono text-xs focus:outline-none focus:border-primary"></textarea>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">ملاحظات المراجعة:</label>
                <textarea id="resubmitNotes" name="notes" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary"></textarea>
            </div>
            <div class="pt-2 flex items-center justify-end gap-2 border-t border-slate-200">
                <button type="button" onclick="closeResubmitModal()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white px-4 py-1.5 rounded-md font-bold cursor-pointer">إعادة إرسال</button>
            </div>
        </form>
    </div>
</div>

{{-- نافذة مراجعة واعتماد الطلب --}}
<div id="approvalModal" class="fixed inset-0 bg-black/40 backdrop-blur-xs z-50 hidden flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white rounded-lg shadow-2xl border border-slate-200 w-full max-w-2xl max-h-[92vh] flex flex-col overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-stamp text-primary"></i> مراجعة واعتماد الطلب <span id="modalRefCode" class="font-mono text-[11px] text-slate-500"></span>
            </span>
            <button type="button" onclick="closeApprovalModal()" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>

        <form id="approvalForm" method="POST" action="" class="p-4 space-y-3 overflow-y-auto flex-1 text-xs">
            @csrf
            <input type="hidden" name="digital_signature" value="{{ session('logged_username', 'approver') }}">

            {{-- بيانات الكادر والطلب الأساسية --}}
            <div class="bg-slate-50 border border-slate-200 rounded-md p-3 grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div><span class="text-slate-500">الكادر المعني:</span> <strong id="modalEmpName" class="text-slate-900"></strong></div>
                <div><span class="text-slate-500">الرقم الوظيفي:</span> <strong id="modalEmpNumber" class="font-mono text-slate-800"></strong></div>
                <div><span class="text-slate-500">التصنيف:</span> <strong id="modalStaffType" class="text-slate-800"></strong></div>
                <div><span class="text-slate-500">الوحدة / الكلية:</span> <strong id="modalUnitName" class="text-slate-800"></strong></div>
                <div><span class="text-slate-500">نوع الطلب:</span> <strong id="modalRequestType" class="text-primary"></strong></div>
                <div><span class="text-slate-500">الفئة / الجهة:</span> <strong id="modalCategory" class="text-slate-800"></strong></div>
                <div><span class="text-slate-500">مقدم الطلب:</span> <strong id="modalRequester" class="text-slate-800"></strong></div>
                <div><span class="text-slate-500">تاريخ التقديم:</span> <strong id="modalSubmittedAt" class="font-mono text-slate-700"></strong></div>
            </div>

            {{-- التعديلات المطلوبة / تفاصيل الطلب --}}
            <div class="border border-slate-200 rounded-md overflow-hidden">
                <div class="bg-slate-100 px-3 py-1.5 font-bold text-slate-800 border-b border-slate-200 flex items-center justify-between">
                    <span>التعديلات والبيانات المطلوبة</span>
                    <span id="modalSummaryBadge" class="text-[11px] font-medium text-primary"></span>
                </div>
                <div id="modalChangesContainer" class="p-2.5 space-y-1.5 max-h-48 overflow-y-auto bg-white"></div>
                <div id="modalReqNotesBox" class="hidden px-3 py-2 bg-amber-50/70 border-t border-slate-200 text-slate-700">
                    <span class="font-bold text-slate-800">بيان مقدم الطلب:</span> <span id="modalReqNotes"></span>
                </div>
            </div>

            {{-- سجل الاعتمادات السابقة في التسلسل --}}
            <div id="modalPrevApprovalsWrap" class="hidden border border-slate-200 rounded-md overflow-hidden">
                <div class="bg-slate-50 px-3 py-1.5 font-bold text-slate-700 border-b border-slate-200">الموافقات السابقة في المسار</div>
                <div id="modalPrevApprovals" class="p-2.5 space-y-1 max-h-28 overflow-y-auto bg-white text-[11px]"></div>
            </div>

            {{-- قرار المسؤول (موافقة أو رفض + ملاحظات فقط) --}}
            <div class="grid grid-cols-1 gap-2.5 pt-1">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">القرار:</label>
                    <select name="action" id="modalActionSelect" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-primary">
                        <option value="approved">موافقة</option>
                        <option value="rejected">رفض</option>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">ملاحظات:</label>
                    <textarea name="notes" rows="2" placeholder="اكتب ملاحظاتك أو سبب الرفض..." class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary"></textarea>
                </div>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2 border-t border-slate-200">
                <button type="button" onclick="closeApprovalModal()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <i class="fa-solid fa-check text-xs"></i> حفظ القرار
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function openApprovalModal(btn) {
        const processUrl = btn.getAttribute('data-process-url') || '';
        let details = {};
        try {
            details = JSON.parse(btn.getAttribute('data-request-details') || '{}');
        } catch (e) {
            details = {};
        }

        if (processUrl) {
            document.getElementById('approvalForm').action = processUrl;
        }

        document.getElementById('modalRefCode').textContent = details.reference ? ('#' + details.reference) : '';
        document.getElementById('modalEmpName').textContent = details.employee_name || '—';
        document.getElementById('modalEmpNumber').textContent = details.employee_number || '—';
        document.getElementById('modalStaffType').textContent = details.staff_type || '—';
        document.getElementById('modalUnitName').textContent = details.unit_name || '—';
        document.getElementById('modalRequestType').textContent = details.request_type || '—';
        document.getElementById('modalCategory').textContent = (details.category || '—') + (details.competent_authority ? (' · ' + details.competent_authority) : '');
        document.getElementById('modalRequester').textContent = details.requester || '—';
        document.getElementById('modalSubmittedAt').textContent = details.submitted_at || '—';
        document.getElementById('modalSummaryBadge').textContent = details.summary || '';

        const changesContainer = document.getElementById('modalChangesContainer');
        const changes = Array.isArray(details.changes) ? details.changes : [];
        if (changes.length > 0) {
            changesContainer.innerHTML = changes.map(chg => `
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 last:border-b-0 pb-1 last:pb-0">
                    <span class="text-slate-600 font-semibold shrink-0">${escapeHtml(chg.label)}:</span>
                    <span class="font-mono text-slate-900 text-left break-all">
                        ${chg.old && chg.old !== '—' ? `<span class="text-slate-400 line-through ml-1">${escapeHtml(chg.old)}</span><span class="text-slate-400 ml-1">←</span>` : ''}
                        <span class="font-bold text-primary">${escapeHtml(chg.new)}</span>
                    </span>
                </div>
            `).join('');
        } else {
            changesContainer.innerHTML = `<div class="text-slate-700 font-medium">${escapeHtml(details.summary || 'لا توجد تفاصيل إضافية')}</div>`;
        }

        const reqNotesBox = document.getElementById('modalReqNotesBox');
        if (details.notes) {
            document.getElementById('modalReqNotes').textContent = details.notes;
            reqNotesBox.classList.remove('hidden');
        } else {
            reqNotesBox.classList.add('hidden');
        }

        const prevWrap = document.getElementById('modalPrevApprovalsWrap');
        const prevContainer = document.getElementById('modalPrevApprovals');
        const approvals = Array.isArray(details.approvals) ? details.approvals : [];
        if (approvals.length > 0) {
            prevContainer.innerHTML = approvals.map(a => `
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 last:border-b-0 pb-1 last:pb-0">
                    <span><strong class="text-slate-800">${escapeHtml(a.level)}</strong> (${escapeHtml(a.approver)})</span>
                    <span class="text-emerald-700 font-bold">${escapeHtml(a.action)}</span>
                </div>
                ${a.notes ? `<div class="text-slate-500 text-[10.5px] mb-1">ملاحظة: ${escapeHtml(a.notes)}</div>` : ''}
            `).join('');
            prevWrap.classList.remove('hidden');
        } else {
            prevWrap.classList.add('hidden');
        }

        document.getElementById('approvalModal').classList.remove('hidden');
    }

    function closeApprovalModal() {
        document.getElementById('approvalModal').classList.add('hidden');
    }

    function openResubmitModal(btn, empName) {
        document.getElementById('resubmitEmpName').textContent = empName || '';
        document.getElementById('resubmitForm').action = btn.getAttribute('data-resubmit-url') || '';
        try {
            const parsed = JSON.parse(btn.getAttribute('data-proposed') || '{}');
            document.getElementById('resubmitProposedRaw').value = JSON.stringify(parsed, null, 2);
        } catch (e) {
            document.getElementById('resubmitProposedRaw').value = btn.getAttribute('data-proposed') || '{}';
        }
        document.getElementById('resubmitNotes').value = btn.getAttribute('data-notes') || '';
        document.getElementById('resubmitModal').classList.remove('hidden');
    }

    function closeResubmitModal() {
        document.getElementById('resubmitModal').classList.add('hidden');
    }

    const selectedCrIds = new Set();

    function syncCrBulkUi() {
        const bar = document.getElementById('cr-bulk-bar');
        const cnt = document.getElementById('cr-selected-count');
        const all = document.getElementById('cr-select-all');
        const boxes = Array.from(document.querySelectorAll('.cr-bulk-checkbox'));
        boxes.forEach(cb => cb.checked = selectedCrIds.has(cb.value));
        if (cnt) cnt.textContent = selectedCrIds.size;
        if (bar) bar.classList.toggle('hidden', selectedCrIds.size === 0);
        if (all && boxes.length > 0) {
            const ids = Array.from(new Set(boxes.map(cb => cb.value)));
            all.checked = ids.length > 0 && ids.every(id => selectedCrIds.has(id));
        }
    }

    window.submitCrBulk = function(action) {
        if (selectedCrIds.size === 0) return;
        const label = action === 'approved' ? 'اعتماد' : 'رفض';
        if (!confirm(`تأكيد ${label} (${selectedCrIds.size}) طلب تعديل دفعة واحدة؟`)) return;
        const container = document.getElementById('cr-bulk-inputs');
        if (!container) return;
        container.innerHTML = '';
        selectedCrIds.forEach(id => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'request_ids[]';
            inp.value = id;
            container.appendChild(inp);
        });
        document.getElementById('cr-bulk-action').value = action;
        document.getElementById('cr-bulk-form').submit();
    };

    window.clearCrBulk = function() {
        selectedCrIds.clear();
        syncCrBulkUi();
    };

    document.addEventListener('change', function(e) {
        if (e.target && e.target.id === 'cr-select-all') {
            const checked = e.target.checked;
            document.querySelectorAll('.cr-bulk-checkbox').forEach(cb => {
                if (checked) selectedCrIds.add(cb.value);
                else selectedCrIds.delete(cb.value);
            });
            syncCrBulkUi();
            return;
        }
        if (e.target && e.target.classList && e.target.classList.contains('cr-bulk-checkbox')) {
            if (e.target.checked) selectedCrIds.add(e.target.value);
            else selectedCrIds.delete(e.target.value);
            syncCrBulkUi();
        }
    });
</script>

@if($canApproveCr)
@php
    $defaultLevel = match (session('logged_scope_level')) {
        'system' => 'system',
        'university' => 'university',
        'faculty' => 'faculty',
        default => 'dept',
    };
@endphp
<div id="cr-bulk-bar" class="hidden fixed bottom-3 left-1/2 -translate-x-1/2 z-40 w-[calc(100%-1.5rem)] max-w-2xl bg-slate-900 text-white border border-slate-700 rounded-xl shadow-2xl px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
    <div class="flex items-center gap-2 font-bold">
        <span id="cr-selected-count" class="w-6 h-6 rounded-full bg-gold text-slate-900 font-mono font-black flex items-center justify-center text-[11px]">0</span>
        <span>طلبات محددة</span>
    </div>
    <div class="flex items-center gap-1.5">
        <button type="button" onclick="submitCrBulk('approved')" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">
            اعتماد المحدد
        </button>
        <button type="button" onclick="submitCrBulk('rejected')" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold cursor-pointer">
            رفض المحدد
        </button>
        <button type="button" onclick="clearCrBulk()" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold cursor-pointer">
            إلغاء
        </button>
    </div>
</div>
<form id="cr-bulk-form" method="POST" action="{{ route('change_requests.bulk_process') }}" class="hidden">
    @csrf
    <input type="hidden" name="action" id="cr-bulk-action" value="approved">
    <input type="hidden" name="approval_level" value="{{ $defaultLevel }}">
    <input type="hidden" name="digital_signature" value="{{ session('logged_username', 'approver') }}">
    <div id="cr-bulk-inputs"></div>
</form>
@endif
@endsection
