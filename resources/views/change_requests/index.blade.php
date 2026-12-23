@extends('layouts.app')

@section('title', 'جامعة إب - سجل الاعتمادات')

@php
    $canApproveCr = \App\Models\AppUser::canCurrent('change_requests.approve');
    $canCreateOwnCr = $user->canRequestOwnProfileUpdate();
    $isCrApprover = \App\Services\WorkflowService::actingApprovalLevel($user) !== null;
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
    $hasExplicitFilter = request()->filled('status') || request()->filled('request_type') || request()->filled('search') || request()->filled('sla');
    $defaultQueue = (! $isCrApprover || $hasExplicitFilter) ? 'all' : 'my_turn';
    $activeQueue = $queueFilter ?? request('queue', $defaultQueue);
    $returnedCountBadge = (int) ($stats['returned_mine'] ?? $returnedMineCount ?? 0);
    $mineCountBadge = (int) ($stats['mine'] ?? 0);
    $myTurnCountBadge = (int) ($stats['my_turn'] ?? count($myTurnIds ?? []));
    $activeCrFilterCount = collect(['request_type', 'sla'])
        ->filter(fn ($k) => request()->filled($k) && request($k) !== 'all')
        ->count();
    $isPendingTab = request('status') === 'pending';
    $isInReviewTab = request('status') === 'in_review';
@endphp

@section('subnav_actions')
    <x-subnav-toolbar :crud="false">
        <x-slot:search>
            <form id="cr-filter-form" method="GET" action="{{ route('change_requests.index') }}" class="m-0">
                <input type="hidden" name="queue" value="{{ $activeQueue }}">
                @if(request()->filled('status'))
                    <input type="hidden" name="status" value="{{ request('status') }}">
                @endif
                <div class="relative w-full md:w-52">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <input type="text" name="search" value="{{ request('search') }}" data-search-on-enter
                           placeholder="بحث بالاسم أو الرقم..."
                           class="w-full h-8 bg-slate-50 border border-slate-200 pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                </div>
            </form>
        </x-slot:search>
        <x-slot:filter>
            <x-subnav-action data-excel-filter-toggle
                             onclick="toggleExcelFilters(this)"
                             aria-pressed="{{ $activeCrFilterCount > 0 ? 'true' : 'false' }}"
                             :variant="$activeCrFilterCount > 0 ? 'primary-soft' : 'secondary'"
                             :badge="$activeCrFilterCount > 0 ? $activeCrFilterCount : null"
                             icon="fa-solid fa-filter" label="تصفية" title="إظهار أسهم التصفية في أعمدة الجدول" />
        </x-slot:filter>
        @if($canCreateOwnCr)
            <x-slot:actions>
                <x-subnav-action :href="route('profile.self', ['action' => 'request_change'])"
                                 variant="primary"
                                 icon="fa-solid fa-plus"
                                 label="طلب تعديل لملفي"
                                 title="رفع طلب تعديل على بيانات ملفك الشخصي" />
            </x-slot:actions>
        @endif
    </x-subnav-toolbar>
@endsection

@section('content')
<div id="cr-live-workspace" data-live-url="{{ request()->fullUrl() }}" class="flex-1 flex flex-col gap-1.5 min-h-0 lg:overflow-hidden">
    @if($returnedCountBadge > 0 && $activeQueue !== 'returned')
        <div class="shrink-0 bg-amber-50 border border-amber-300 border-r-4 border-r-amber-500 rounded-lg px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2 text-amber-900 font-bold">
                <i class="fa-solid fa-rotate-left text-amber-600"></i>
                <span>لديك {{ $returnedCountBadge }} {{ $returnedCountBadge === 1 ? 'طلب مُعاد' : 'طلبات مُعادة' }} للمراجعة والتعديل وإعادة الإرسال.</span>
            </div>
            <a href="{{ route('change_requests.index', ['queue' => 'returned']) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md bg-amber-600 hover:bg-amber-700 text-white font-bold text-compact transition shrink-0">
                <i class="fa-solid fa-pen-to-square"></i>
                <span>عرض وتعديل الآن</span>
            </a>
        </div>
    @endif

    {{-- شريط التبديل بين قوائم الاعتمادات وطلباتي والمعادة للتعديل --}}
    <div class="shrink-0 flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-0.5 text-xs select-none">
        @if($isCrApprover)
            <a href="{{ route('change_requests.index', ['queue' => 'my_turn']) }}"
               @class([
                   'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border font-bold whitespace-nowrap transition',
                   'bg-primary text-white border-primary shadow-2xs' => $activeQueue === 'my_turn',
                   'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' => $activeQueue !== 'my_turn',
               ])>
                <span>بانتظار مراجعتي</span>
                <span @class([
                    'px-1.5 py-0.2 rounded-full text-2xs font-mono',
                    'bg-white/20 text-white' => $activeQueue === 'my_turn',
                    'bg-slate-100 text-slate-700' => $activeQueue !== 'my_turn',
                ])>{{ $myTurnCountBadge }}</span>
            </a>
        @endif

        <a href="{{ route('change_requests.index', ['queue' => 'returned']) }}"
           @class([
               'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border font-bold whitespace-nowrap transition',
               'bg-amber-600 text-white border-amber-600 shadow-2xs' => $activeQueue === 'returned',
               'bg-amber-50 text-amber-800 border-amber-300 hover:bg-amber-100' => $activeQueue !== 'returned' && $returnedCountBadge > 0,
               'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' => $activeQueue !== 'returned' && $returnedCountBadge === 0,
           ])>
            <i class="fa-solid fa-rotate-left text-2xs"></i>
            <span>مُعادة للتعديل</span>
            @if($returnedCountBadge > 0)
                <span @class([
                    'px-1.5 py-0.2 rounded-full text-2xs font-mono font-extrabold',
                    'bg-white/25 text-white' => $activeQueue === 'returned',
                    'bg-amber-600 text-white' => $activeQueue !== 'returned',
                ])>{{ $returnedCountBadge }}</span>
            @endif
        </a>

        <a href="{{ route('change_requests.index', ['queue' => 'mine']) }}"
           @class([
               'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border font-bold whitespace-nowrap transition',
               'bg-primary text-white border-primary shadow-2xs' => $activeQueue === 'mine',
               'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' => $activeQueue !== 'mine',
           ])>
            <span>طلباتي</span>
            <span @class([
                'px-1.5 py-0.2 rounded-full text-2xs font-mono',
                'bg-white/20 text-white' => $activeQueue === 'mine',
                'bg-slate-100 text-slate-700' => $activeQueue !== 'mine',
            ])>{{ $mineCountBadge }}</span>
        </a>

        <a href="{{ route('change_requests.index', ['queue' => 'all']) }}"
           @class([
               'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border font-bold whitespace-nowrap transition',
               'bg-primary text-white border-primary shadow-2xs' => $activeQueue === 'all',
               'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' => $activeQueue !== 'all',
           ])>
            <span>الكل</span>
        </a>
    </div>

    {{-- سجل الطلبات (بطاقات للهاتف + جدول مكتبي هادئ للديسكتوب) --}}
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg md:overflow-hidden relative">

        {{-- بطاقات الهاتف --}}
        <div id="cr-mobile-list" class="md:hidden divide-y divide-slate-100">
            @include('change_requests.partials._mobile_cards')
        </div>

        {{-- جدول الديسكتوب --}}
        <div class="hidden md:block flex-1 overflow-x-auto overflow-y-auto no-scrollbar min-h-0 relative">
            <table class="w-full min-w-[860px] table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        <th class="py-2.5 px-2 w-10 text-center text-slate-500">#</th>
                        <th class="py-2.5 px-2.5 w-[17%] text-slate-900">الكادر المعني</th>
                        <th class="py-2.5 px-2 w-[14%] text-slate-700">
                            <x-excel-col-filter
                                label="نوع الطلب"
                                name="request_type"
                                form="cr-filter-form"
                                :selected="request('request_type')"
                                :options="\App\Support\StaffConstants::CHANGE_REQUEST_TYPES"
                                allLabel="كل الأنواع" />
                        </th>
                        <th class="py-2.5 px-2 w-[10%] text-slate-700">مقدم الطلب</th>
                        <th class="py-2.5 px-2 w-28 text-center text-slate-700">
                            <x-excel-col-filter
                                label="التاريخ"
                                name="sla"
                                form="cr-filter-form"
                                :selected="request('sla')"
                                :options="['overdue' => 'المتأخرة (> 48 ساعة)']"
                                allLabel="كل الطلبات"
                                align="center" />
                        </th>
                        <th class="py-2.5 px-2.5 text-slate-700">التعديل المطلوب</th>
                        <th class="py-2.5 px-2 w-[11%] text-center text-slate-700">المرحلة</th>
                        <th class="py-2.5 px-2 w-32 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-2 w-28 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody id="cr-tbody" class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    @include('change_requests.partials._rows')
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

@include('change_requests.partials._resubmit_modal')

<x-modal id="approvalModal" title="مراجعة واعتماد الطلب" icon="fa-solid fa-stamp" iconClass="text-primary" headerClass="bg-slate-50 border-b border-slate-200 text-slate-800" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-2xl">
        <x-slot:headerActions>
            <span id="modalRefCode" class="font-mono text-compact text-slate-500"></span>
        </x-slot:headerActions>

        <form id="approvalForm" method="POST" action="" data-live-form="change-requests" data-live-modal="approvalModal" class="p-3.5 space-y-2.5 text-xs overflow-x-hidden">
            @csrf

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
@endsection
