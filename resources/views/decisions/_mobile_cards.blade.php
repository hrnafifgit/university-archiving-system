@forelse($decisions as $dec)
    @php
        $decIsActive = (bool) ($dec->is_valid ?? true);
        $decDocMobile = $dec->documents->first();
        $decVerMobile = $decDocMobile?->currentVersion;
        $hasFileMobile = $decVerMobile && ! empty($decVerMobile->storage_key);
        $visibleMembersMobile = $dec->employees ?? collect();
        $visiblePrimaryMobile = $visibleMembersMobile->firstWhere('pivot.is_primary', true)
            ?? $visibleMembersMobile->first();
        $decViewerMobile = $decDocMobile && $decVerMobile
            ? $decDocMobile->toViewerPayload($decVerMobile, $dec->type?->type_name_ar ?? 'قرار إداري', $dec->decision_number) + ['employeeName' => $visiblePrimaryMobile?->full_name_ar]
            : null;
        $empSummary = $visibleMembersMobile->count() > 1
            ? 'قرار جماعي (' . $visibleMembersMobile->count() . ' كوادر)'
            : ($visiblePrimaryMobile?->full_name_ar ?? '—');
        $canSwipeEditDec = ($canUpdateDecisions ?? $canManageDecisions ?? false);
        $hasSwipePreviewDec = (bool) $decVerMobile;
    @endphp
    <div class="decision-row px-3 py-2.5 bg-white text-xs cursor-pointer select-none hover:bg-slate-50 transition space-y-1 {{ ! $decIsActive ? 'opacity-65' : '' }}"
         onclick="selectDecisionRow(this, event)"
         ondblclick="previewSelectedDecisionRow(this, event)"
         data-swipe-row
         @if($hasSwipePreviewDec)
         data-swipe-right-action="decision-preview"
         data-swipe-right-label="معاينة"
         data-swipe-right-icon="fa-solid fa-eye"
         data-swipe-right-tone="emerald"
         @endif
         @if($canSwipeEditDec)
         data-swipe-left-url="{{ route('decisions.edit', $dec->decision_id) }}"
         data-swipe-left-label="تعديل"
         data-swipe-left-icon="fa-solid fa-pen-to-square"
         data-swipe-left-tone="amber"
         @endif
         data-edit-url="{{ $canSwipeEditDec ? route('decisions.edit', $dec->decision_id) : '' }}"
         data-update-url="{{ ($canUpdateDecisions ?? $canManageDecisions ?? false) ? route('decisions.update', $dec->decision_id) : '' }}"
         data-delete-url="{{ ($canDeleteDecisions ?? false) ? route('decisions.destroy', $dec->decision_id) : '' }}"
         data-is-active="{{ $decIsActive ? '1' : '0' }}"
         data-preview-url="{{ $decVerMobile ? route('archive.preview', $decVerMobile->document_version_id) : '' }}"
         data-download-url="{{ $hasFileMobile ? route('archive.download', $decVerMobile->document_version_id) : '' }}"
         data-dec="{{ $dec->toJson() }}"
         data-viewer="{{ json_encode($decViewerMobile, JSON_UNESCAPED_UNICODE) }}">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 min-w-0 flex-1">
                <span class="font-mono font-bold text-primary shrink-0">{{ $dec->decision_number ?: '—' }}</span>
                <span class="text-slate-300">·</span>
                <span class="font-bold text-slate-800 truncate">{{ $dec->type?->type_name_ar ?? 'عام' }}</span>
            </div>
            <x-status-badge :label="$dec->effective_status_label" :tone="$dec->effective_status_tone" class="shrink-0" />
        </div>
        <div class="flex items-center justify-between gap-2 text-2xs-plus text-slate-500">
            <span class="font-semibold text-slate-700 truncate">{{ $empSummary }}</span>
            <span class="font-mono text-slate-400 shrink-0" dir="ltr">{{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}</span>
        </div>
    </div>
@empty
    @if(($startIndex ?? 0) === 0)
        <x-empty-state title="لا توجد قرارات مطابقة لمعايير البحث." />
    @endif
@endforelse
