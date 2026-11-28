@extends('layouts.app')

@section('title', 'جامعة إب - سجل الطلبات')

@section('content')
@php
    $canApproveCr = in_array('approve_change_requests', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN';
    $catLabels = \App\Support\StaffConstants::CHANGE_REQUEST_CATEGORIES;
    $statusClasses = [
        'pending'   => 'bg-amber-50 text-amber-800 border-amber-200',
        'in_review' => 'bg-sky-50 text-sky-800 border-sky-200',
        'approved'  => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        'applied'   => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        'rejected'  => 'bg-rose-50 text-rose-800 border-rose-200',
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
    $activeQueue = request('queue', 'all');
@endphp

<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    {{-- شريط التحكم والفلترة الموحد --}}
    <div class="bg-white border border-slate-200 p-2 px-3 flex flex-col gap-2 shadow-xs shrink-0 rounded-lg select-none">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2 text-xs">
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'status', 'page']), ['queue' => 'all'])) }}"
                   class="px-2.5 py-1 rounded-md font-bold border transition {{ $activeQueue === 'all' && !request('status') ? 'bg-slate-800 text-white border-slate-800' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }}">
                    الكل <span class="font-mono text-[11px] opacity-80 mr-1">{{ $stats['total'] ?? 0 }}</span>
                </a>
                <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'page']), ['queue' => 'my_turn'])) }}"
                   class="px-2.5 py-1 rounded-md font-bold border transition {{ $activeQueue === 'my_turn' ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }}">
                    بانتظار دوري <span class="font-mono text-[11px] opacity-80 mr-1">{{ $myTurnCount }}</span>
                </a>
                <a href="{{ route('change_requests.index', array_merge(request()->except(['queue', 'page']), ['queue' => 'in_pipeline'])) }}"
                   class="px-2.5 py-1 rounded-md font-bold border transition {{ $activeQueue === 'in_pipeline' ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }}">
                    في المسار <span class="font-mono text-[11px] opacity-80 mr-1">{{ $stats['in_pipeline'] ?? 0 }}</span>
                </a>
                <a href="{{ route('change_requests.index', array_merge(request()->except(['status', 'page']), ['status' => 'pending'])) }}"
                   class="px-2.5 py-1 rounded-md font-bold border transition {{ request('status') === 'pending' ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' }}">
                    جديدة <span class="font-mono text-[11px] opacity-80 mr-1">{{ $stats['pending'] ?? 0 }}</span>
                </a>
            </div>
            <span class="bg-slate-100 border border-slate-200 text-slate-700 font-mono text-[11px] px-2 py-1 rounded-md">
                المعروض: <strong>{{ $requests->total() }}</strong>
            </span>
        </div>

        <form method="GET" action="{{ route('change_requests.index') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1 min-w-0 text-xs flex-wrap">
            <input type="hidden" name="queue" value="{{ $activeQueue }}">

            <div class="relative w-full sm:w-52 shrink-0">
                <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                       placeholder="بحث بالاسم أو الرقم..."
                       class="w-full bg-slate-50 border border-slate-300 pr-8 pl-2 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md shadow-2xs">
                <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <select name="status" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                    <option value="all" {{ request('status') === 'all' || !request('status') ? 'selected' : '' }}>-- كل الحالات --</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>بانتظار المراجعة</option>
                    <option value="in_review" {{ request('status') === 'in_review' ? 'selected' : '' }}>قيد المراجعة</option>
                    <option value="applied" {{ request('status') === 'applied' ? 'selected' : '' }}>معتمد ومطبّق</option>
                    <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>مرفوض</option>
                </select>

                <select name="stage" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                    <option value="all">-- كل المراحل --</option>
                    <option value="dept" {{ request('stage') === 'dept' ? 'selected' : '' }}>رئاسة القسم</option>
                    <option value="faculty" {{ request('stage') === 'faculty' ? 'selected' : '' }}>عمادة الكلية</option>
                    <option value="university" {{ request('stage') === 'university' ? 'selected' : '' }}>الجامعة</option>
                    <option value="system" {{ request('stage') === 'system' ? 'selected' : '' }}>الاعتماد النهائي</option>
                </select>

                <select name="category" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                    <option value="all">-- كل الفئات --</option>
                    @foreach($catLabels as $cKey => $cLabel)
                        <option value="{{ $cKey }}" {{ request('category') === $cKey ? 'selected' : '' }}>{{ $cLabel }}</option>
                    @endforeach
                </select>

                <select name="request_type" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                    <option value="all">-- كل الأنواع --</option>
                    @foreach(\App\Support\StaffConstants::CHANGE_REQUEST_TYPES as $tKey => $tLabel)
                        <option value="{{ $tKey }}" {{ request('request_type') === $tKey ? 'selected' : '' }}>{{ $tLabel }}</option>
                    @endforeach
                </select>

                <select name="competent_authority" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                    <option value="all">-- كل الجهات --</option>
                    @foreach(\App\Support\StaffConstants::COMPETENT_AUTHORITIES as $aKey => $aLabel)
                        <option value="{{ $aKey }}" {{ request('competent_authority') === $aKey ? 'selected' : '' }}>{{ $aLabel }}</option>
                    @endforeach
                </select>

                <select name="sender_id" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs max-w-[150px]">
                    <option value="all">-- كل المرسلين --</option>
                    @foreach($senders as $snd)
                        <option value="{{ $snd->user_id }}" {{ request('sender_id') === $snd->user_id ? 'selected' : '' }}>
                            {{ $snd->display_name }} ({{ $snd->username }})
                        </option>
                    @endforeach
                </select>

                <select name="sla" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                    <option value="">-- كل المهل --</option>
                    <option value="overdue" {{ request('sla') === 'overdue' ? 'selected' : '' }}>متأخر (&gt; 48س)</option>
                </select>

                @if($hasCrFilters)
                    <a href="{{ route('change_requests.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1.5 px-2.5 rounded-md text-xs transition border border-slate-300 text-center shrink-0" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </div>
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

                    <details class="text-[11px]">
                        <summary class="text-primary hover:underline font-semibold cursor-pointer select-none">التفاصيل ({{ count((array)$req->requested_values) }})</summary>
                        <div class="bg-slate-50 border border-slate-200 rounded p-2 mt-1 space-y-1">
                            @foreach((array)$req->requested_values as $k => $v)
                                <div class="flex items-start justify-between gap-2 border-b border-slate-200/60 last:border-b-0 pb-0.5 last:pb-0">
                                    <span class="text-slate-600 shrink-0">{{ \App\Support\StaffConstants::fieldLabel((string)$k) }}:</span>
                                    <span class="font-mono text-slate-900 break-all">{{ is_bool($v) ? ($v ? 'نعم' : 'لا') : (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : ($v === null || $v === '' ? '—' : $v)) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </details>

                    <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-100">
                        <span class="text-[11px] text-slate-500">{{ $req->competent_authority_label }}</span>
                        <div class="flex items-center gap-1">
                            <a href="{{ route('change_requests.print', $req->request_id) }}" target="_blank" class="p-1 px-1.5 rounded text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200" title="طباعة">
                                <i class="fa-solid fa-print text-xs"></i>
                            </a>
                            @if($canProcessThisMobile)
                                <button type="button" data-process-url="{{ route('change_requests.process', $req->request_id) }}"
                                        data-current-stage="{{ $currentStage }}"
                                        onclick="openApprovalModal(this, '{{ addslashes($req->employee->full_name_ar ?? '') }}', '{{ $req->category_label }}', '{{ $currentStage }}')"
                                        class="bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded font-bold cursor-pointer">
                                    {{ $currentStage === 'system' && $user->isSuperAdmin() ? 'اعتماد نهائي' : 'مراجعة' }}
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
            <table class="w-full table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        @if($canApproveCr)
                            <th class="py-2.5 px-2 w-8 text-center">
                                <input type="checkbox" id="cr-select-all" class="rounded border-slate-300 text-primary cursor-pointer" title="تحديد الكل">
                            </th>
                        @endif
                        <th class="py-2.5 px-2.5 w-10 text-center text-slate-500">#</th>
                        <th class="py-2.5 px-3 w-44 text-slate-900">الكادر المعني</th>
                        <th class="py-2.5 px-3 w-36 text-slate-700">الفئة والنوع</th>
                        <th class="py-2.5 px-3 w-28 text-slate-700">مقدم الطلب</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">التاريخ</th>
                        <th class="py-2.5 px-3 text-slate-700">التفاصيل</th>
                        <th class="py-2.5 px-3 w-28 text-center text-slate-700">المرحلة</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-3 w-28 text-center text-slate-700">إجراءات</th>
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
                                <span class="text-[10.5px] text-slate-400 font-mono font-normal block truncate">{{ $req->reference_code }}</span>
                            </td>
                            <td class="py-2.5 px-3 max-w-0 truncate">
                                <div class="text-slate-800 font-bold truncate" title="{{ $catLabels[$req->change_category] ?? $req->change_category }}">{{ $catLabels[$req->change_category] ?? $req->change_category }}</div>
                                <div class="text-[10.5px] text-slate-500 font-normal truncate">{{ $req->request_type_label }}</div>
                            </td>
                            <td class="py-2.5 px-3 max-w-0 truncate text-slate-700">
                                <div class="font-semibold text-slate-800 truncate" title="{{ $req->requestedBy?->display_name }}">
                                    {{ $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—' }}
                                </div>
                                <div class="text-[10.5px] text-slate-400 font-normal truncate">{{ $req->requestedBy?->username }}</div>
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap font-normal">
                                {{ $req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d') : '—' }}
                                @if($isSlaOverdueRow)
                                    <span class="block text-[10.5px] text-rose-700 font-semibold">متأخر {{ $slaHoursRow }}س</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 max-w-0">
                                <details class="text-xs font-normal">
                                    <summary class="text-primary hover:underline font-semibold cursor-pointer select-none truncate">عرض التفاصيل ({{ count((array)$req->requested_values) }})</summary>
                                    <div class="bg-slate-50 border border-slate-200 rounded p-2 mt-1 text-[11px] space-y-1 max-h-36 overflow-y-auto">
                                        @foreach((array)$req->requested_values as $k => $v)
                                            <div class="flex items-start justify-between gap-2 border-b border-slate-200/60 last:border-b-0 pb-0.5 last:pb-0">
                                                <span class="text-slate-600 shrink-0">{{ \App\Support\StaffConstants::fieldLabel((string)$k) }}:</span>
                                                <span class="font-mono text-slate-900 break-all">{{ is_bool($v) ? ($v ? 'نعم' : 'لا') : (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : ($v === null || $v === '' ? '—' : $v)) }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </details>
                                @if($req->notes)
                                    <div class="text-[10.5px] text-slate-400 font-normal truncate mt-0.5" title="{{ $req->notes }}">{{ $req->notes }}</div>
                                @endif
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
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[11px] font-medium border {{ $statusClasses[$req->status] ?? 'bg-slate-100 text-slate-700 border-slate-200' }}">
                                    {{ $statusLabels[$req->status] ?? $req->status }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1">
                                    <a href="{{ route('change_requests.print', $req->request_id) }}" target="_blank"
                                       class="p-1 px-1.5 rounded text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200 transition"
                                       title="طباعة">
                                        <i class="fa-solid fa-print text-xs"></i>
                                    </a>
                                    @if($canProcessThisRow)
                                        <button type="button" data-process-url="{{ route('change_requests.process', $req->request_id) }}"
                                                data-current-stage="{{ $currentStage }}"
                                                onclick="openApprovalModal(this, '{{ addslashes($req->employee->full_name_ar ?? '') }}', '{{ $req->category_label }}', '{{ $currentStage }}')"
                                                class="bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded font-bold transition cursor-pointer text-[11px]">
                                            {{ $currentStage === 'system' && $user->isSuperAdmin() ? 'اعتماد' : 'مراجعة' }}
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

{{-- نافذة مراجعة واعتماد الطلب --}}
<div id="approvalModal" class="fixed inset-0 bg-black/40 backdrop-blur-xs z-50 hidden flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white rounded-lg shadow-2xl border border-slate-200 w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-stamp text-primary"></i> معالجة طلب التعديل
            </span>
            <button type="button" onclick="closeApprovalModal()" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>

        <form id="approvalForm" method="POST" action="" class="p-4 space-y-3 overflow-y-auto flex-1 text-xs">
            @csrf

            <div class="bg-slate-50 border border-slate-200 rounded-md p-2.5 space-y-0.5">
                <div><span class="text-slate-500">الكادر:</span> <strong id="modalEmpName" class="text-slate-800"></strong></div>
                <div><span class="text-slate-500">الفئة:</span> <strong id="modalCategory" class="text-slate-800"></strong></div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">القرار:</label>
                <select name="action" id="modalActionSelect" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs font-medium text-slate-800 focus:outline-none focus:border-primary">
                    <option value="approved">موافقة واعتماد</option>
                    <option value="rejected">رفض الطلب</option>
                    <option value="revision_requested">إعادة للمراجعة</option>
                    <option value="forwarded">تمرير للمستوى الأعلى</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">مستوى الاعتماد:</label>
                @php
                    $allowedLevels = \App\Services\WorkflowService::allowedApprovalLevels($user);
                    $levelLabels = [
                        'system' => 'مدير النظام (الاعتماد النهائي)',
                        'university' => 'الجهة المختصة بالجامعة',
                        'faculty' => 'عمادة الكلية / المركز',
                        'dept' => 'رئاسة القسم',
                    ];
                @endphp
                <select name="approval_level" id="modalApprovalLevelSelect" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs font-medium text-slate-800 focus:outline-none focus:border-primary">
                    @foreach($levelLabels as $lvlKey => $lvlLabel)
                        @if(in_array($lvlKey, $allowedLevels, true))
                            <option value="{{ $lvlKey }}" {{ ($allowedLevels === [$lvlKey] || (session('logged_scope_level') === 'department' && $lvlKey === 'dept') || session('logged_scope_level') === $lvlKey) ? 'selected' : '' }}>{{ $lvlLabel }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">المعتمد / التوقيع:</label>
                <input type="text" name="digital_signature" value="{{ session('logged_username', 'admin') }}" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs font-mono font-medium text-slate-800 focus:outline-none focus:border-primary">
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">ملاحظات:</label>
                <textarea name="notes" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary"></textarea>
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
    function openApprovalModal(btnOrId, empName, category, targetStage) {
        const isEl = btnOrId instanceof HTMLElement;
        const processUrl = isEl ? btnOrId.getAttribute('data-process-url') : '';
        const stage = targetStage || (isEl ? btnOrId.getAttribute('data-current-stage') : '');
        document.getElementById('modalEmpName').textContent = empName;
        document.getElementById('modalCategory').textContent = category;
        if (processUrl) {
            document.getElementById('approvalForm').action = processUrl;
        }

        const levelSelect = document.getElementById('modalApprovalLevelSelect');
        if (levelSelect && stage) {
            const hasOption = Array.from(levelSelect.options).some(o => o.value === stage);
            if (hasOption) {
                levelSelect.value = stage;
            }
        }

        document.getElementById('approvalModal').classList.remove('hidden');
    }

    function closeApprovalModal() {
        document.getElementById('approvalModal').classList.add('hidden');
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
