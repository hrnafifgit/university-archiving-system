@php
    $currUnit = $selfEmployee?->current_unit;
    $currEmp = $selfEmployee?->active_employment;
    $unitName = $currUnit?->unit_name_ar ?? 'غير محدد';
    $branchUnit = $currUnit?->rootBranchUnit();
    $parentUnit = ($branchUnit && $currUnit && $branchUnit->organizational_unit_id !== $currUnit->organizational_unit_id)
        ? $branchUnit->unit_name_ar
        : null;
    $statusName = $currEmp?->employmentStatus?->status_name_ar ?? 'غير محدد';
    $selfPhotoVer = $selfEmployee?->photoDocument?->currentVersion;
@endphp

<div class="flex-1 min-h-0 overflow-y-auto no-scrollbar space-y-3 sm:space-y-4 pb-3 lg:pb-4">
    {{-- بطاقة الترحيب والملخص الذاتي --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-2xs p-3.5 sm:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5 sm:gap-4">
        <div class="flex items-start gap-3 sm:gap-4 min-w-0">
            <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-xl overflow-hidden bg-primary-surface border border-primary/20 text-primary flex items-center justify-center text-lg sm:text-xl font-bold shrink-0">
                @if($selfPhotoVer)
                    <img src="{{ route('archive.preview', $selfPhotoVer->document_version_id) }}"
                         alt="{{ $selfEmployee->full_name_ar }}"
                         class="w-full h-full object-cover">
                @elseif($selfEmployee?->gender === 'female')
                    <i class="fa-solid fa-user"></i>
                @else
                    <i class="fa-solid fa-user-tie"></i>
                @endif
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    <h2 class="text-sm sm:text-base md:text-lg font-extrabold text-slate-900">
                        {{ $selfEmployee?->full_name_ar ?? (\App\Models\AppUser::current()?->username ?? session('logged_username')) }}
                    </h2>
                    @if($selfEmployee)
                        <x-staff-type-badge :employee="$selfEmployee" />
                    @endif
                    <x-status-badge :label="$statusName" tone="success" />
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-3 sm:gap-x-4 gap-y-1 text-xs text-slate-600">
                    <span class="min-w-0"><i class="fa-solid fa-building-columns text-primary ml-1"></i> {{ $parentUnit ? "{$parentUnit} - {$unitName}" : $unitName }}</span>
                    @if($selfEmployee?->employee_number)
                        <span><i class="fa-solid fa-id-badge text-primary ml-1"></i> الرقم الوظيفي: <strong class="font-mono">{{ $selfEmployee->employee_number }}</strong></span>
                    @endif
                    @if($selfEmployee?->national_id)
                        <span><i class="fa-solid fa-address-card text-primary ml-1"></i> الرقم الوطني: <strong class="font-mono">{{ $selfEmployee->national_id }}</strong></span>
                    @endif
                </div>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 w-full lg:w-auto">
            @if($selfEmployee)
                <x-button :href="route('employees.show', $selfEmployee->employee_id)" variant="primary" size="md" class="shadow-xs" icon="fa-solid fa-id-card-clip">
                    ملفي الشخصي
                </x-button>
                <x-button :href="route('employees.show', ['id' => $selfEmployee->employee_id, 'tab' => 'docs'])" variant="subtle" size="md" class="text-slate-800" icon="fa-solid fa-box-archive text-primary">
                    وثائقي
                </x-button>
                <x-button :href="route('employees.show', ['id' => $selfEmployee->employee_id, 'tab' => 'decisions'])" variant="subtle" size="md" class="text-slate-800" icon="fa-solid fa-file-signature text-gold">
                    قراراتي
                </x-button>
            @endif
            @if($canSubmitRequests)
                <x-button :href="route('change_requests.index')" variant="dark" size="md" class="shadow-xs" icon="fa-solid fa-code-pull-request">
                    طلبات التعديل
                </x-button>
            @endif
        </div>
    </div>

    {{-- مؤشرات الملف الذاتي --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 {{ $canSubmitRequests ? 'lg:grid-cols-5' : '' }} gap-2.5">
        <x-stat-card
            variant="detailed"
            label="اكتمال الملف"
            :value="($completionScore ?? 0) . '%'"
            value-class="text-primary"
            icon="fa-solid fa-shield-halved"
            :progress="$completionScore ?? 0"
        />
        <x-stat-card
            variant="detailed"
            label="المؤهلات"
            :value="$selfQualificationsCount ?? 0"
            value-class="text-slate-800"
            icon="fa-solid fa-graduation-cap"
        />
        <x-stat-card
            variant="detailed"
            label="الوثائق"
            :value="$selfDocumentsCount ?? 0"
            value-class="text-slate-800"
            icon="fa-solid fa-box-archive"
            :href="route('archive.index')"
        />
        <x-stat-card
            variant="detailed"
            label="القرارات"
            :value="$selfDecisionsCount ?? 0"
            value-class="text-slate-800"
            icon="fa-solid fa-file-signature"
            :href="$selfDecisionsHref"
        />
        @if($canSubmitRequests)
            <x-stat-card
                variant="detailed"
                label="طلبات التعديل"
                :value="$selfChangeRequestsCount ?? 0"
                value-class="text-slate-800"
                :subtitle="($selfPendingCRCount ?? 0) . ' معلق / ' . ($selfApprovedCRCount ?? 0) . ' منفذ'"
                class="col-span-2 sm:col-span-1"
            />
        @endif
    </div>

    <div class="grid grid-cols-1 {{ $canSubmitRequests ? 'lg:grid-cols-3' : 'lg:grid-cols-2' }} gap-3">
        {{-- أحدث القرارات الإدارية --}}
        <x-section-card title="قراراتي الإدارية" icon="fa-solid fa-file-signature" icon-color="text-gold" :more-url="$selfDecisionsHref">
            @forelse($selfDecisions ?? [] as $dec)
                @php
                    $decDoc = $dec->documents->first();
                    $decVer = $decDoc?->currentVersion;
                    $selfDecViewer = $decDoc?->toViewerPayload($decVer, $dec->type?->type_name_ar ?? 'قرار إداري', $dec->decision_number);
                @endphp
                <div class="px-3.5 sm:px-4 py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 text-xs">
                    <div class="min-w-0 flex-1">
                        <div class="font-bold text-slate-800 truncate">
                            <span class="font-mono text-primary">{{ $dec->decision_number ?: '—' }}</span>
                            <span class="text-slate-400 mx-1">•</span>
                            <span>{{ $dec->type?->type_name_ar ?? 'قرار إداري' }}</span>
                        </div>
                        <div class="text-compact text-slate-500 mt-0.5 font-mono">
                            {{ $dec->issue_date?->format('Y-m-d') ?? '—' }}
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <x-status-badge :label="$dec->is_valid ? 'سارٍ' : 'منتهٍ'" :tone="$dec->is_valid ? 'success' : 'neutral'" />
                        @if($selfDecViewer)
                            <a href="{{ route('archive.preview', $decVer->document_version_id) }}"
                               data-doc-viewer="{{ json_encode($selfDecViewer, JSON_UNESCAPED_UNICODE) }}"
                               class="px-2 py-1 rounded bg-primary-surface text-primary hover:bg-primary hover:text-white font-bold transition">
                                معاينة
                            </a>
                        @endif
                    </div>
                </div>
            @empty
                <x-empty-state icon="fa-solid fa-file-signature" title="لا توجد قرارات إدارية مسجلة" />
            @endforelse
        </x-section-card>

        {{-- أحدث الوثائق المؤرشفة --}}
        <x-section-card title="وثائقي المؤرشفة" icon="fa-solid fa-folder-open" icon-color="text-primary" :more-url="route('archive.index')">
            @forelse($selfDocuments as $doc)
                @php
                    $ver = $doc->currentVersion;
                    $selfViewerData = $doc->toViewerPayload($ver);
                @endphp
                <div class="px-3.5 sm:px-4 py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 text-xs">
                    <div class="min-w-0 flex-1">
                        <div class="font-bold text-slate-800 truncate">{{ $doc->document_title }}</div>
                        <div class="text-compact text-slate-500 mt-0.5">
                            {{ $doc->documentType?->type_name_ar ?? 'وثيقة' }} — {{ $doc->created_at?->format('Y-m-d') ?? '-' }}
                        </div>
                    </div>
                    @if($selfViewerData)
                        <a href="{{ route('archive.preview', $ver->document_version_id) }}"
                           data-doc-viewer="{{ json_encode($selfViewerData, JSON_UNESCAPED_UNICODE) }}"
                           class="px-2.5 py-1 rounded bg-primary-surface text-primary hover:bg-primary hover:text-white font-bold transition shrink-0">
                            معاينة
                        </a>
                    @endif
                </div>
            @empty
                <x-empty-state icon="fa-solid fa-file-circle-xmark" title="لا توجد وثائق مؤرشفة بعد" />
            @endforelse
        </x-section-card>

        @if($canSubmitRequests)
            {{-- أحدث طلبات التعديل --}}
            <x-section-card title="طلبات تعديل البيانات" icon="fa-solid fa-code-pull-request" icon-color="text-primary" :more-url="route('change_requests.index')">
                @forelse($selfChangeRequests as $cr)
                    @php
                        $tone = match($cr->status) {
                            'approved', 'applied' => 'success',
                            'rejected' => 'danger',
                            'in_review' => 'info',
                            default => 'warning',
                        };
                    @endphp
                    <div class="px-3.5 sm:px-4 py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800 truncate">{{ $cr->category_label }}</div>
                            <div class="text-compact text-slate-500 mt-0.5 break-all">
                                <span class="font-mono">{{ $cr->reference_code }}</span>
                                — {{ $cr->submitted_at?->format('Y-m-d') ?? '-' }}
                            </div>
                        </div>
                        <x-status-badge :label="$cr->status_label" :tone="$tone" />
                    </div>
                @empty
                    <x-empty-state icon="fa-solid fa-inbox" title="لا توجد طلبات تعديل مقدمة" />
                @endforelse
            </x-section-card>
        @endif
    </div>
</div>
