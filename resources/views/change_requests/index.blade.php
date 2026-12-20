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
    $hasExplicitFilter = request()->filled('status') || request()->filled('request_type') || request()->filled('search') || request()->filled('sla');
    $defaultQueue = ($user->isSelfOnly() || $hasExplicitFilter) ? 'all' : 'my_turn';
    $activeQueue = request('queue', $defaultQueue);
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
                    <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                           placeholder="بحث بالاسم أو الرقم..."
                           class="w-full h-8 bg-slate-50 border border-slate-200 pr-8 pl-2 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                </div>
            </form>
        </x-slot:search>
    </x-subnav-toolbar>
@endsection

@section('content')
<div id="cr-live-workspace" data-live-url="{{ request()->fullUrl() }}" class="flex-1 flex flex-col gap-1.5 min-h-0 lg:overflow-hidden">
    {{-- سجل الطلبات (بطاقات للهاتف + جدول مكتبي هادئ للديسكتوب) --}}
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">

        {{-- لوحة التصفية المتقدمة القابلة للطي (مطابقة لتبويب الكادر) --}}
        <div id="cr-adv-filters" class="{{ $activeCrFilterCount > 0 ? '' : 'hidden ' }}px-2.5 py-2 border-b border-slate-200 bg-slate-50/80 grid grid-cols-1 sm:grid-cols-2 gap-2 print:hidden">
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
                <label class="block text-2xs-plus font-bold text-slate-500 mb-1">مهلة الاعتماد (SLA)</label>
                <select name="sla" form="cr-filter-form" onchange="document.getElementById('cr-filter-form').submit()" class="w-full bg-white border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md">
                    <option value="">كل الطلبات</option>
                    <option value="overdue" @selected(request('sla') === 'overdue')>المتأخرة (&gt; 48 ساعة)</option>
                </select>
            </div>
        </div>

        {{-- بطاقات الهاتف --}}
        <div id="cr-mobile-list" class="md:hidden divide-y divide-slate-100">
            @include('change_requests.partials._mobile_cards')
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

{{-- نافذة تعديل وإعادة إرسال الطلب المعاد للمراجعة --}}
<x-modal id="resubmitModal" title="تعديل وإعادة إرسال الطلب" icon="fa-solid fa-rotate-right" iconClass="text-primary" headerClass="bg-slate-50 border-b border-slate-200 text-slate-800" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-2xl">
        <form id="resubmitForm" method="POST" action="" enctype="multipart/form-data" onsubmit="return prepareResubmitForm(event)" data-live-form="change-requests" data-live-modal="resubmitModal" class="p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 border border-slate-200 rounded-md px-3 py-2">
                <div><span class="text-slate-500">الكادر:</span> <strong id="resubmitEmpName" class="text-slate-900"></strong></div>
                <span id="resubmitCategoryBadge" class="inline-flex items-center px-2 py-0.5 rounded bg-white border border-slate-200 text-2xs-plus font-bold text-primary"></span>
            </div>

            {{-- سبب الإعادة / ملاحظة المراجع ومرحلته --}}
            <div id="resubmitReasonBox" class="hidden bg-amber-50 border border-amber-200 border-r-4 border-r-amber-500 rounded-md px-3 py-2.5 space-y-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-extrabold text-amber-900 flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-exclamation text-amber-600"></i>
                        <span id="resubmitReasonTitle">سبب إعادة الطلب للتعديل</span>
                    </span>
                    <span id="resubmitReasonMeta" class="text-2xs-plus text-amber-800 font-medium"></span>
                </div>
                <p id="resubmitReasonText" class="text-xs font-bold text-slate-800 leading-relaxed whitespace-pre-line"></p>
            </div>

            <div>
                <div class="font-bold text-slate-700 mb-1.5">البيانات المطلوب تعديلها:</div>
                <div id="resubmitDynamicFields" class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-[45vh] overflow-y-auto pl-1"></div>
            </div>

            <div id="resubmitDocFileWrap" class="hidden">
                <label class="block font-bold text-slate-700 mb-1">استبدال ملف الوثيقة (اختياري - PDF أو صورة):</label>
                <input type="file" name="document_file" id="resubmitDocFile" accept="application/pdf,image/*" class="w-full text-2xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded">
                <div id="resubmitExistingFileHint" class="text-2xs text-slate-500 mt-1"></div>
            </div>

            <input type="hidden" id="resubmitProposedRaw" name="proposed_changes_raw" value="">

            <div>
                <label class="block font-bold text-slate-700 mb-1">ملاحظتك عند إعادة الإرسال (اختياري):</label>
                <textarea id="resubmitNotes" name="notes" rows="2" placeholder="وضّح ما تم تعديله استجابةً لملاحظة المراجع..." class="w-full bg-white border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary"></textarea>
            </div>
            <x-modal-footer cancelOnclick="closeResubmitModal()" submitLabel="إعادة إرسال للمراجعة" submitClass="bg-primary hover:bg-primary-dark text-white" submitIcon="fa-solid fa-paper-plane" />
        </form>
</x-modal>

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
            <div id="modalAttachmentWrap" class="hidden border border-primary/20 bg-primary-surface/50 rounded-md p-2.5 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <i class="fa-solid fa-file-shield text-primary shrink-0"></i>
                        <span class="font-bold text-primary-dark truncate" id="modalAttachmentName">الوثيقة المرفقة</span>
                    </div>
                    <a id="modalAttachmentOpenLink" href="#" target="_blank" rel="noopener"
                       class="px-2.5 py-1 rounded bg-primary hover:bg-primary-dark text-white font-bold text-2xs inline-flex items-center gap-1 shrink-0">
                        <i class="fa-solid fa-eye text-2xs"></i>
                        <span>فتح ومعاينة الوثيقة</span>
                    </a>
                </div>
                <div id="modalAttachmentPreviewBox" class="hidden rounded border border-primary/20 bg-white overflow-hidden"></div>
            </div>

            {{-- سجل الاعتمادات السابقة في التسلسل --}}
            <div id="modalPrevApprovalsWrap" class="hidden border border-slate-200 rounded-md overflow-hidden">
                <div class="uas-card-head px-3 py-1.5 font-bold text-slate-700 border-b border-slate-200">الموافقات السابقة في المسار</div>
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
<form id="cr-bulk-form" method="POST" action="{{ route('change_requests.bulk_process') }}" data-live-form="change-requests" class="hidden">
    @csrf
    <input type="hidden" name="action" id="cr-bulk-action" value="approved">
    <input type="hidden" name="approval_level" value="{{ $defaultLevel }}">
    <div id="cr-bulk-inputs"></div>
</form>
@endif
@endsection
