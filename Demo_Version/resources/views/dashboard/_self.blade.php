@php
    $currUnit = $selfEmployee?->current_unit;
    $currEmp = $selfEmployee?->active_employment;
    $unitName = $currUnit?->unit_name_ar ?? 'غير محدد';
    $parentUnit = $currUnit?->parent?->unit_name_ar;
    $statusName = $currEmp?->employmentStatus?->status_name_ar ?? 'غير محدد';
    $selfUser = \App\Models\AppUser::current();
    $selfPerms = $selfUser ? $selfUser->effectivePermissions() : session('logged_permissions', []);
    $canSubmitRequests = in_array('change_requests.create', $selfPerms, true);
    $selfDecisionsHref = in_array('decisions.view', $selfPerms, true)
        ? route('decisions.index')
        : ($selfEmployee ? route('employees.show', ['id' => $selfEmployee->employee_id, 'tab' => 'decisions']) : '#');
    $selfPhotoVer = $selfEmployee?->photoDocument?->currentVersion;
@endphp

<div class="flex-1 min-h-0 overflow-y-auto no-scrollbar space-y-3 sm:space-y-4 pb-4">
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
                        {{ $selfEmployee?->full_name_ar ?? session('logged_username') }}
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
                <a href="{{ route('employees.show', $selfEmployee->employee_id) }}" class="bg-primary hover:bg-primary-dark text-white px-3.5 py-1.5 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 shadow-xs transition">
                    <i class="fa-solid fa-id-card-clip"></i> ملفي الشخصي
                </a>
                <a href="{{ route('employees.show', ['id' => $selfEmployee->employee_id, 'tab' => 'docs']) }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 px-3 py-1.5 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 transition">
                    <i class="fa-solid fa-box-archive text-primary"></i> وثائقي
                </a>
                <a href="{{ route('employees.show', ['id' => $selfEmployee->employee_id, 'tab' => 'decisions']) }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 px-3 py-1.5 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 transition">
                    <i class="fa-solid fa-file-signature text-gold"></i> قراراتي
                </a>
            @endif
            @if($canSubmitRequests)
                <a href="{{ route('change_requests.index') }}" class="bg-slate-800 hover:bg-slate-900 text-white px-3.5 py-1.5 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 shadow-xs transition">
                    <i class="fa-solid fa-code-pull-request"></i> طلبات التعديل
                </a>
            @endif
        </div>
    </div>

    {{-- مؤشرات الملف الذاتي --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 {{ $canSubmitRequests ? 'lg:grid-cols-5' : '' }} gap-2.5">
        <div class="bg-white rounded-lg border border-slate-200 p-3 shadow-2xs">
            <div class="text-xs text-slate-500 font-medium">اكتمال الملف</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-primary font-mono">{{ $completionScore ?? 0 }}%</span>
                <i class="fa-solid fa-shield-halved text-slate-300 text-base"></i>
            </div>
            <div class="mt-2 h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full bg-primary rounded-full" style="width: {{ min(100, $completionScore ?? 0) }}%"></div>
            </div>
        </div>

        <div class="bg-white rounded-lg border border-slate-200 p-3 shadow-2xs">
            <div class="text-xs text-slate-500 font-medium">المؤهلات</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-slate-800 font-mono">{{ $selfQualificationsCount ?? 0 }}</span>
                <i class="fa-solid fa-graduation-cap text-slate-300 text-base"></i>
            </div>
        </div>

        <a href="{{ route('archive.index') }}" class="bg-white rounded-lg border border-slate-200 hover:border-primary/40 p-3 shadow-2xs transition block">
            <div class="text-xs text-slate-500 font-medium">الوثائق</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-slate-800 font-mono">{{ $selfDocumentsCount ?? 0 }}</span>
                <i class="fa-solid fa-box-archive text-slate-300 text-base"></i>
            </div>
        </a>

        <a href="{{ $selfDecisionsHref }}" class="bg-white rounded-lg border border-slate-200 hover:border-primary/40 p-3 shadow-2xs transition block">
            <div class="text-xs text-slate-500 font-medium">القرارات</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-slate-800 font-mono">{{ $selfDecisionsCount ?? 0 }}</span>
                <i class="fa-solid fa-file-signature text-slate-300 text-base"></i>
            </div>
        </a>

        @if($canSubmitRequests)
        <div class="bg-white rounded-lg border border-slate-200 p-3 shadow-2xs col-span-2 sm:col-span-1">
            <div class="text-xs text-slate-500 font-medium">طلبات التعديل</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-slate-800 font-mono">{{ $selfChangeRequestsCount ?? 0 }}</span>
                <span class="text-[11px] text-slate-500 font-mono">{{ $selfPendingCRCount ?? 0 }} معلق / {{ $selfApprovedCRCount ?? 0 }} منفذ</span>
            </div>
        </div>
        @endif
    </div>

    <div class="grid grid-cols-1 {{ $canSubmitRequests ? 'lg:grid-cols-3' : 'lg:grid-cols-2' }} gap-3">
        {{-- أحدث القرارات الإدارية --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                <h3 class="text-xs font-bold text-slate-800 flex items-center gap-2">
                    <i class="fa-solid fa-file-signature text-gold"></i>
                    قراراتي الإدارية
                </h3>
                <a href="{{ $selfDecisionsHref }}" class="text-[11px] font-bold text-primary hover:underline">عرض الكل</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($selfDecisions ?? [] as $dec)
                    @php $decDoc = $dec->documents->first(); $decVer = $decDoc?->currentVersion; @endphp
                    <div class="px-3.5 sm:px-4 py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800 truncate">
                                <span class="font-mono text-primary">{{ $dec->decision_number ?: '—' }}</span>
                                <span class="text-slate-400 mx-1">•</span>
                                <span>{{ $dec->type?->type_name_ar ?? 'قرار إداري' }}</span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-0.5 font-mono">
                                {{ $dec->issue_date?->format('Y-m-d') ?? '—' }}
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <x-status-badge :label="$dec->is_valid ? 'سارٍ' : 'منتهٍ'" :tone="$dec->is_valid ? 'success' : 'neutral'" />
                            @if($decVer)
                                @php
                                    $selfDecViewer = [
                                        'title' => $decDoc->document_title,
                                        'typeName' => $dec->type?->type_name_ar ?? 'قرار إداري',
                                        'autoLinkNumber' => $dec->decision_number,
                                        'versionId' => $decVer->document_version_id,
                                        'versionNumber' => (int) $decVer->version_number,
                                        'mimeType' => $decVer->mime_type,
                                        'fileName' => $decVer->original_file_name,
                                        'fileSizeBytes' => (int) $decVer->file_size_bytes,
                                        'sha256' => $decVer->checksum_sha256,
                                        'previewUrl' => route('archive.preview', $decVer->document_version_id, false),
                                        'downloadUrl' => route('archive.download', $decVer->document_version_id, false),
                                        'versionsUrl' => route('archive.viewer_meta', $decDoc->document_id, false),
                                    ];
                                @endphp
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
            </div>
        </div>

        {{-- أحدث الوثائق المؤرشفة --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                <h3 class="text-xs font-bold text-slate-800 flex items-center gap-2">
                    <i class="fa-solid fa-folder-open text-primary"></i>
                    وثائقي المؤرشفة
                </h3>
                <a href="{{ route('archive.index') }}" class="text-[11px] font-bold text-primary hover:underline">عرض الكل</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($selfDocuments as $doc)
                    @php $ver = $doc->currentVersion; @endphp
                    <div class="px-3.5 sm:px-4 py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800 truncate">{{ $doc->document_title }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                {{ $doc->documentType?->type_name_ar ?? 'وثيقة' }} — {{ $doc->created_at?->format('Y-m-d') ?? '-' }}
                            </div>
                        </div>
                        @if($ver)
                            @php
                                $selfViewerData = [
                                    'title' => $doc->document_title,
                                    'typeName' => $doc->documentType?->type_name_ar ?? 'وثيقة',
                                    'autoLinkNumber' => $doc->auto_link_number,
                                    'versionId' => $ver->document_version_id,
                                    'versionNumber' => (int) $ver->version_number,
                                    'mimeType' => $ver->mime_type,
                                    'fileName' => $ver->original_file_name,
                                    'fileSizeBytes' => (int) $ver->file_size_bytes,
                                    'sha256' => $ver->checksum_sha256,
                                    'previewUrl' => route('archive.preview', $ver->document_version_id, false),
                                    'downloadUrl' => route('archive.download', $ver->document_version_id, false),
                                    'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                                ];
                            @endphp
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
            </div>
        </div>

        @if($canSubmitRequests)
        {{-- أحدث طلبات التعديل --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                <h3 class="text-xs font-bold text-slate-800 flex items-center gap-2">
                    <i class="fa-solid fa-code-pull-request text-primary"></i>
                    طلبات تعديل البيانات
                </h3>
                <a href="{{ route('change_requests.index') }}" class="text-[11px] font-bold text-primary hover:underline">عرض الكل</a>
            </div>
            <div class="divide-y divide-slate-100">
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
                            <div class="text-[11px] text-slate-500 mt-0.5 break-all">
                                <span class="font-mono">{{ $cr->reference_code }}</span>
                                — {{ $cr->submitted_at?->format('Y-m-d') ?? '-' }}
                            </div>
                        </div>
                        <x-status-badge :label="$cr->status_label" :tone="$tone" />
                    </div>
                @empty
                    <x-empty-state icon="fa-solid fa-inbox" title="لا توجد طلبات تعديل مقدمة" />
                @endforelse
            </div>
        </div>
        @endif
    </div>
</div>
