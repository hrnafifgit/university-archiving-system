@extends('layouts.app')

@section('title', 'جامعة إب - سجل الاعتمادات')

@php
    $canApproveCr = \App\Models\AppUser::canCurrent('change_requests.approve');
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
    $hasExplicitFilter = request()->filled('status') || request()->filled('request_type') || request()->filled('competent_authority') || request()->filled('search') || request()->filled('sla');
    $defaultQueue = ($user->isSelfOnly() || $hasExplicitFilter) ? 'all' : 'my_turn';
    $activeQueue = request('queue', $defaultQueue);
    $activeCrFilterCount = collect(['request_type', 'competent_authority', 'sla'])
        ->filter(fn ($k) => request()->filled($k) && request($k) !== 'all')
        ->count();
    $isPendingTab = request('status') === 'pending';
    $isInReviewTab = request('status') === 'in_review';
@endphp

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-end gap-1.5 text-xs max-w-full min-w-0">
        <form id="cr-filter-form" method="GET" action="{{ route('change_requests.index') }}" class="contents">
            <input type="hidden" name="queue" value="{{ $activeQueue }}">
            @if(request()->filled('status'))
                <input type="hidden" name="status" value="{{ request('status') }}">
            @endif
            <div class="relative min-w-[140px] flex-1 sm:flex-none sm:w-56">
                <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                       placeholder="بحث بالاسم أو الرقم..."
                       class="w-full h-[34px] bg-white border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary font-medium rounded-lg">
                <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
            </div>
            <span data-result-count
                  class="h-[34px] min-w-[72px] px-2.5 inline-flex items-center justify-center whitespace-nowrap rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold font-mono text-slate-600"
                  aria-live="polite">
                {{ number_format((int) $requests->total()) }} نتيجة
            </span>
            <x-button type="button"
                    :variant="$activeCrFilterCount > 0 ? 'primary-soft' : 'secondary'"
                    size="xs"
                    onclick="document.getElementById('cr-adv-filters').classList.toggle('hidden')"
                    class="h-[34px] px-2.5 text-xs gap-1.5 rounded-lg {{ $activeCrFilterCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}">
                <i class="fa-solid fa-sliders text-compact"></i>
                <span>تصفية</span>
                @if($activeCrFilterCount > 0)
                    <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-2xs">{{ $activeCrFilterCount }}</span>
                @endif
            </x-button>
        </form>

        <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'status', 'page']), ['queue' => 'all', 'status' => 'pending'])) }}"
           class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[50px] border {{ $isPendingTab ? 'bg-primary text-white border-primary shadow-2xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-primary' }}"
           title="طلبات بانتظار المراجعة ({{ (int) ($stats['pending'] ?? 0) }})">
            <i class="fa-solid fa-hourglass-half text-sm {{ $isPendingTab ? 'text-white' : 'text-slate-500' }}"></i>
            <span class="text-[11px] leading-tight">معلق</span>
        </a>
        <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'status', 'page']), ['queue' => 'all', 'status' => 'in_review'])) }}"
           class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[50px] border {{ $isInReviewTab ? 'bg-primary text-white border-primary shadow-2xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-primary' }}"
           title="طلبات قيد المراجعة ({{ (int) ($stats['in_review'] ?? 0) }})">
            <i class="fa-solid fa-spinner text-sm {{ $isInReviewTab ? 'text-white' : 'text-slate-500' }}"></i>
            <span class="text-[11px] leading-tight">مراجعة</span>
        </a>

        @if($canApproveCr)
            <div class="h-8 w-px bg-slate-200 shrink-0 hidden sm:block mx-0.5"></div>
            <div class="inline-flex items-center gap-1.5 shrink-0">
                <button type="button" id="top-cr-approve-btn" disabled onclick="submitCrBulk('approved')"
                        class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[50px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                        title="اعتماد المحددين">
                    <i class="fa-solid fa-check-double text-sm"></i>
                    <span class="text-[11px] leading-tight">اعتماد <span class="cr-top-count hidden font-mono"></span></span>
                </button>
                <button type="button" id="top-cr-reject-btn" disabled onclick="submitCrBulk('rejected')"
                        class="px-2.5 py-1.5 rounded-lg font-bold transition inline-flex flex-col items-center justify-center gap-0.5 whitespace-nowrap shrink-0 min-w-[50px] bg-white text-slate-400 border border-slate-200 opacity-40 cursor-not-allowed"
                        title="رفض المحددين">
                    <i class="fa-solid fa-ban text-sm"></i>
                    <span class="text-[11px] leading-tight">رفض <span class="cr-top-count hidden font-mono"></span></span>
                </button>
            </div>
        @endif
    </div>
@endsection

@section('content')
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-12 lg:pb-0">
    {{-- سجل الطلبات (بطاقات للهاتف + جدول مكتبي هادئ للديسكتوب) --}}
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">

        {{-- لوحة التصفية المتقدمة القابلة للطي (مطابقة لتبويب الكادر) --}}
        <div id="cr-adv-filters" class="{{ $activeCrFilterCount > 0 ? '' : 'hidden ' }}px-2.5 py-2 border-b border-slate-200 bg-slate-50/80 grid grid-cols-1 sm:grid-cols-3 gap-2 print:hidden">
            <div class="min-w-0">
                <label class="block text-2xs-plus font-bold text-slate-500 mb-1">نوع الطلب</label>
                <select name="request_type" form="cr-filter-form" onchange="document.getElementById('cr-filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كل الأنواع</option>
                    @foreach(\App\Support\StaffConstants::CHANGE_REQUEST_TYPES as $rtKey => $rtLabel)
                        <option value="{{ $rtKey }}" @selected(request('request_type') === $rtKey)>{{ $rtLabel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-0">
                <label class="block text-2xs-plus font-bold text-slate-500 mb-1">الجهة المختصة</label>
                <select name="competent_authority" form="cr-filter-form" onchange="document.getElementById('cr-filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md truncate">
                    <option value="">كل الجهات</option>
                    @foreach(\App\Support\StaffConstants::COMPETENT_AUTHORITIES as $caKey => $caLabel)
                        <option value="{{ $caKey }}" @selected(request('competent_authority') === $caKey)>{{ $caLabel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-0">
                <label class="block text-2xs-plus font-bold text-slate-500 mb-1">مهلة الاعتماد (SLA)</label>
                <select name="sla" form="cr-filter-form" onchange="document.getElementById('cr-filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كل الطلبات</option>
                    <option value="overdue" @selected(request('sla') === 'overdue')>المتأخرة (&gt; 48 ساعة)</option>
                </select>
            </div>
        </div>

        {{-- بطاقات الهاتف --}}
        <div class="md:hidden divide-y divide-slate-100">
            @forelse ($requests as $req)
                @php
                    $isOpenCr = in_array($req->status, ['pending', 'in_review']);
                    $slaHours = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
                    $isSlaOverdue = $isOpenCr && $slaHours > 48;
                    $currentStage = $stageByRequestId[$req->request_id] ?? null;
                    $stageLabel = $currentStage === null
                        ? $req->status_label
                        : \App\Services\WorkflowService::levelLabel($currentStage, $req->competent_authority);
                    $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
                    $canProcessThisMobile = $isOpenCr && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
                    $latestRevMobile = $req->approvals->sortByDesc('acted_at')->first();
                    $canResubmitThisMobile = $isOpenCr
                        && $latestRevMobile
                        && $latestRevMobile->action === 'revision_requested'
                        && ($req->requested_by_user_id === $user->user_id || $user->isSuperAdmin())
                        && $user->hasPermission('change_requests.create');
                @endphp
                <div class="p-3 space-y-2.5 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start gap-2 min-w-0 flex-1">
                            @if($canProcessThisMobile)
                                <input type="checkbox" value="{{ $req->request_id }}" class="cr-bulk-checkbox mt-1 rounded border-slate-300 text-primary cursor-pointer shrink-0">
                            @endif
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('employees.show', $req->employee_id) }}" class="font-bold text-primary hover:underline block truncate">
                                    {{ $req->employee->full_name_ar ?? 'غير محدد' }}
                                </a>
                                <div class="text-compact text-slate-500 flex flex-wrap items-center gap-1.5 mt-0.5">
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
                        <span class="px-2 py-0.5 rounded text-compact font-medium border shrink-0 {{ $statusClasses[$req->status] ?? 'bg-slate-100 text-slate-700 border-slate-200' }}">
                            {{ $statusLabels[$req->status] ?? $req->status }}
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-compact text-slate-500">
                        <span class="min-w-0 truncate">المرسل: {{ $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—' }}</span>
                        @if($isOpenCr)
                            <span class="shrink-0">بانتظار: <strong class="text-slate-700">{{ $stageLabel }}</strong></span>
                        @endif
                    </div>

                    <div class="text-compact bg-slate-50 border border-slate-200 rounded p-2 space-y-1">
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

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                        <span class="text-compact text-slate-500 min-w-0 truncate">{{ $req->competent_authority_label }}</span>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <a href="{{ route('change_requests.print', $req->request_id) }}" target="_blank" class="p-1.5 rounded text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200" title="طباعة">
                                <i class="fa-solid fa-print text-xs"></i>
                            </a>
                            @if($canResubmitThisMobile)
                                <x-button type="button"
                                        variant="warning"
                                        size="xs"
                                        data-resubmit-url="{{ route('change_requests.resubmit', $req->request_id) }}"
                                        data-details-url="{{ route('change_requests.details', $req->request_id) }}"
                                        :data-proposed="json_encode($req->requested_values ?? [], JSON_UNESCAPED_UNICODE)"
                                        data-notes="{{ $req->notes ?? '' }}"
                                        data-emp-name="{{ $req->employee->full_name_ar ?? '' }}"
                                        onclick="openResubmitModal(this)"
                                        class="px-2.5 rounded">
                                    تعديل وإرسال
                                </x-button>
                            @endif
                            @if($canProcessThisMobile)
                                <x-button type="button"
                                        variant="primary"
                                        size="xs"
                                        data-process-url="{{ route('change_requests.process', $req->request_id) }}"
                                        data-details-url="{{ route('change_requests.details', $req->request_id) }}"
                                        onclick="openApprovalModal(this)"
                                        class="px-2.5 rounded">
                                    مراجعة
                                </x-button>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-10 text-center text-slate-400 text-xs">لا توجد طلبات.</div>
            @endforelse
        </div>

        {{-- جدول الديسكتوب --}}
        <div class="hidden md:block flex-1 overflow-x-hidden overflow-y-auto no-scrollbar min-h-0 relative">
            <table class="w-full table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        @if($canApproveCr)
                            <th class="py-2.5 px-2 w-8 text-center">
                                <input type="checkbox" id="cr-select-all" class="rounded border-slate-300 text-primary cursor-pointer" title="تحديد الكل">
                            </th>
                        @endif
                        <th class="py-2.5 px-2 w-10 text-center text-slate-500">#</th>
                        <th class="py-2.5 px-2.5 w-36 text-slate-900">الكادر المعني</th>
                        <th class="py-2.5 px-2 w-28 text-slate-700">نوع الطلب</th>
                        <th class="py-2.5 px-2 w-24 text-slate-700">مقدم الطلب</th>
                        <th class="py-2.5 px-2 w-22 text-center text-slate-700">التاريخ</th>
                        <th class="py-2.5 px-2.5 text-slate-700">التعديل المطلوب</th>
                        <th class="py-2.5 px-2 w-24 text-center text-slate-700">المرحلة</th>
                        <th class="py-2.5 px-2 w-28 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-2 w-28 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    @forelse ($requests as $idx => $req)
                        @php
                            $isOpenRow = in_array($req->status, ['pending', 'in_review']);
                            $slaHoursRow = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
                            $isSlaOverdueRow = $isOpenRow && $slaHoursRow > 48;
                            $currentStage = $stageByRequestId[$req->request_id] ?? null;
                            $stageLabel = $currentStage === null
                                ? $req->status_label
                                : \App\Services\WorkflowService::levelLabel($currentStage, $req->competent_authority);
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
                                    @if($canProcessThisRow)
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
                                        <details class="text-compact font-normal shrink-0">
                                            <summary class="text-primary hover:underline font-semibold cursor-pointer select-none">التفاصيل ({{ count($formattedChanges) }})</summary>
                                            <div class="bg-slate-50 border border-slate-200 rounded p-2 mt-1 text-compact space-y-1 max-h-40 overflow-y-auto">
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
                                    <span class="text-compact {{ $isMyTurn ? 'font-bold text-primary' : 'text-slate-600' }}" title="بانتظار: {{ $stageLabel }}">
                                        {{ $stageLabel }}
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-compact font-medium border {{ $statusClasses[$req->status] ?? 'bg-white text-slate-700 border-slate-200' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$req->status] ?? 'bg-slate-400' }}"></span>
                                    {{ $statusLabels[$req->status] ?? $req->status }}
                                </span>
                            </td>
                            <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <x-button :href="route('change_requests.print', $req->request_id)" target="_blank"
                                       variant="bordered-icon"
                                       size="icon-xs"
                                       class="hover:text-slate-900"
                                       title="طباعة"
                                       icon="fa-solid fa-print text-xs" />
                                    @if($canResubmitThisRow)
                                        <x-button type="button"
                                                variant="warning"
                                                size="xs"
                                                data-resubmit-url="{{ route('change_requests.resubmit', $req->request_id) }}"
                                                data-details-url="{{ route('change_requests.details', $req->request_id) }}"
                                                :data-proposed="json_encode($req->requested_values ?? [], JSON_UNESCAPED_UNICODE)"
                                                data-notes="{{ $req->notes ?? '' }}"
                                                data-emp-name="{{ $req->employee->full_name_ar ?? '' }}"
                                                onclick="openResubmitModal(this)"
                                                class="px-2.5 rounded">
                                            تعديل وإرسال
                                        </x-button>
                                    @endif
                                    @if($canProcessThisRow)
                                        <x-button type="button"
                                                variant="primary"
                                                size="xs"
                                                data-process-url="{{ route('change_requests.process', $req->request_id) }}"
                                                data-details-url="{{ route('change_requests.details', $req->request_id) }}"
                                                onclick="openApprovalModal(this)"
                                                class="px-2.5 rounded">
                                            مراجعة
                                        </x-button>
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
        <x-browse-cap-banner
            :capReached="$requestsCapReached ?? false"
            :actualTotal="$requestsActualTotal ?? 0"
            searchTarget="input[name='search']" />
    </div>
</div>

{{-- نافذة تعديل وإعادة إرسال الطلب المعاد للمراجعة --}}
<x-modal id="resubmitModal" title="تعديل وإعادة إرسال الطلب" icon="fa-solid fa-rotate-right" iconClass="text-amber-700" headerClass="bg-amber-50 border-b border-amber-200 text-amber-900" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-lg">
        <form id="resubmitForm" method="POST" action="" enctype="multipart/form-data" onsubmit="return prepareResubmitForm(event)" class="p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="flex items-center justify-between bg-slate-50 border border-slate-200 rounded-md px-3 py-2">
                <div><span class="text-slate-500">الكادر:</span> <strong id="resubmitEmpName" class="text-slate-800"></strong></div>
                <span id="resubmitCategoryBadge" class="text-2xs-plus font-bold text-amber-800"></span>
            </div>

            <div id="resubmitDynamicFields" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-72 overflow-y-auto overflow-x-hidden no-scrollbar p-0.5"></div>

            <div id="resubmitDocFileWrap" class="hidden">
                <label class="block font-bold text-slate-700 mb-1">استبدال ملف الوثيقة (اختياري - PDF أو صورة):</label>
                <input type="file" name="document_file" id="resubmitDocFile" accept="application/pdf,image/*" class="w-full text-2xs file:py-1 file:px-2.5 file:bg-amber-700 file:text-white file:border-0 file:rounded">
                <div id="resubmitExistingFileHint" class="text-2xs text-slate-500 mt-1"></div>
            </div>

            <input type="hidden" id="resubmitProposedRaw" name="proposed_changes_raw" value="">

            <div>
                <label class="block font-bold text-slate-700 mb-1">ملاحظات المراجعة:</label>
                <textarea id="resubmitNotes" name="notes" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary"></textarea>
            </div>
            <x-modal-footer cancelOnclick="closeResubmitModal()" submitLabel="إعادة إرسال" submitClass="bg-amber-600 hover:bg-amber-700 text-white" submitIcon="" />
        </form>
</x-modal>

<x-modal id="approvalModal" title="مراجعة واعتماد الطلب" icon="fa-solid fa-stamp" iconClass="text-primary" headerClass="bg-slate-50 border-b border-slate-200 text-slate-800" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-2xl">
        <x-slot:headerActions>
            <span id="modalRefCode" class="font-mono text-compact text-slate-500"></span>
        </x-slot:headerActions>

        <form id="approvalForm" method="POST" action="" class="p-3.5 space-y-2.5 text-xs overflow-x-hidden">
            @csrf
            <input type="hidden" name="digital_signature" value="{{ $user->username ?? session('logged_username', 'approver') }}">

            {{-- ملخص مختصر وواضح لمقدم الطلب والهدف --}}
            <div class="bg-slate-50 border border-slate-200 rounded-md p-2.5 space-y-2">
                <div id="modalHeadlineText" class="text-xs font-bold text-slate-800 leading-relaxed border-b border-slate-200/80 pb-1.5 break-words"></div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-2xs-plus">
                    <div class="bg-white border border-slate-200/80 rounded p-2 space-y-0.5 min-w-0 break-words">
                        <div class="font-bold text-slate-500">بيانات مقدم الطلب</div>
                        <div><span class="text-slate-500">الاسم:</span> <strong id="modalRequesterName" class="text-slate-900"></strong></div>
                        <div><span class="text-slate-500">الصفة:</span> <strong id="modalRequesterRole" class="text-primary"></strong></div>
                        <div><span class="text-slate-500">الكلية / الوحدة:</span> <strong id="modalRequesterUnit" class="text-slate-800"></strong></div>
                        <div id="modalRequesterAddrRow" class="hidden"><span class="text-slate-500">العنوان:</span> <strong id="modalRequesterAddr" class="text-slate-700"></strong></div>
                    </div>

                    <div id="modalTargetCard" class="bg-white border border-slate-200/80 rounded p-2 space-y-0.5 min-w-0 break-words">
                        <div class="font-bold text-slate-500">بيانات الكادر المعني بالتعديل</div>
                        <div><span class="text-slate-500">الاسم:</span> <strong id="modalEmpName" class="text-slate-900"></strong></div>
                        <div><span class="text-slate-500">الرقم / الصنف:</span> <strong id="modalTargetMeta" class="font-mono text-slate-800"></strong></div>
                        <div><span class="text-slate-500">الكلية / القسم:</span> <strong id="modalUnitName" class="text-slate-800"></strong></div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 text-2xs text-slate-500 pt-0.5">
                    <span>الجهة المختصة: <strong id="modalAuthorityShort" class="text-slate-700"></strong></span>
                    <span>التقديم: <strong id="modalSubmittedAt" class="font-mono text-slate-700"></strong></span>
                </div>
            </div>

            {{-- التعديلات المطلوبة / تفاصيل الطلب --}}
            <div class="border border-slate-200 rounded-md overflow-hidden">
                <div class="bg-slate-100 px-3 py-1.5 font-bold text-slate-800 border-b border-slate-200 flex items-center justify-between gap-2">
                    <span id="modalChangesTitle">المطلوب تعديله</span>
                    <span id="modalCategoryBadge" class="text-compact font-semibold text-primary truncate"></span>
                </div>
                <div id="modalChangesContainer" class="p-2.5 space-y-1.5 max-h-40 overflow-y-auto overflow-x-hidden no-scrollbar bg-white"></div>
                <div id="modalReqNotesBox" class="hidden px-3 py-1.5 bg-amber-50/70 border-t border-slate-200 text-slate-700 break-words">
                    <span class="font-bold text-slate-800">مبرر الطلب:</span> <span id="modalReqNotes"></span>
                </div>
            </div>

            {{-- معاينة الوثيقة المرفقة عند وجودها --}}
            <div id="modalAttachmentWrap" class="hidden border border-indigo-200 bg-indigo-50/50 rounded-md p-2.5 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <i class="fa-solid fa-file-shield text-indigo-700 shrink-0"></i>
                        <span class="font-bold text-indigo-950 truncate" id="modalAttachmentName">الوثيقة المرفقة</span>
                    </div>
                    <a id="modalAttachmentOpenLink" href="#" target="_blank" rel="noopener"
                       class="px-2.5 py-1 rounded bg-indigo-700 hover:bg-indigo-800 text-white font-bold text-2xs inline-flex items-center gap-1 shrink-0">
                        <i class="fa-solid fa-eye text-2xs"></i>
                        <span>فتح ومعاينة الوثيقة</span>
                    </a>
                </div>
                <div id="modalAttachmentPreviewBox" class="hidden rounded border border-indigo-200 bg-white overflow-hidden"></div>
            </div>

            {{-- سجل الاعتمادات السابقة في التسلسل --}}
            <div id="modalPrevApprovalsWrap" class="hidden border border-slate-200 rounded-md overflow-hidden">
                <div class="bg-slate-50 px-3 py-1.5 font-bold text-slate-700 border-b border-slate-200">الموافقات السابقة في المسار</div>
                <div id="modalPrevApprovals" class="p-2.5 space-y-1 max-h-24 overflow-y-auto overflow-x-hidden no-scrollbar bg-white text-compact"></div>
            </div>

            {{-- قرار المسؤول (موافقة / إعادة للتعديل / رفض + ملاحظات في صف متناسق) --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 pt-0.5 items-start">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">القرار:</label>
                    <select name="action" id="modalActionSelect" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-primary">
                        <option value="approved">موافقة</option>
                        <option value="revision_requested">إعادة لمقدم الطلب للتعديل</option>
                        <option value="rejected">رفض</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">ملاحظات:</label>
                    <textarea name="notes" rows="1" placeholder="اكتب ملاحظاتك أو سبب الرفض..." class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary resize-none"></textarea>
                </div>
            </div>

            <x-modal-footer cancelOnclick="closeApprovalModal()" submitLabel="حفظ القرار" />
        </form>
</x-modal>

@if($canApproveCr)
@php
    $defaultLevel = \App\Services\Concerns\ManagesApprovalChain::actingApprovalLevel($user) ?? 'dept';
@endphp
<form id="cr-bulk-form" method="POST" action="{{ route('change_requests.bulk_process') }}" class="hidden">
    @csrf
    <input type="hidden" name="action" id="cr-bulk-action" value="approved">
    <input type="hidden" name="approval_level" value="{{ $defaultLevel }}">
    <input type="hidden" name="digital_signature" value="{{ $user->username ?? session('logged_username', 'approver') }}">
    <div id="cr-bulk-inputs"></div>
</form>
@endif
@endsection
