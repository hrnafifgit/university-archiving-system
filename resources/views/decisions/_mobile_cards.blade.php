@forelse($decisions as $index => $dec)
    @php
        $decDocMobile = $dec->documents->first();
        $decVerMobile = $decDocMobile?->currentVersion;
        $visibleMembersMobile = $dec->employees ?? collect();
        $visiblePrimaryMobile = $visibleMembersMobile->firstWhere('pivot.is_primary', true)
            ?? $visibleMembersMobile->first();
        $decViewerMobile = $decDocMobile && $decVerMobile
            ? $decDocMobile->toViewerPayload($decVerMobile, $dec->type?->type_name_ar ?? 'قرار إداري', $dec->decision_number) + ['employeeName' => $visiblePrimaryMobile?->full_name_ar]
            : null;
    @endphp
    <div class="p-3 space-y-2 text-xs">
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-1.5">
                    <span class="font-mono font-black text-primary">{{ $dec->decision_number ?: '—' }}</span>
                    <span class="text-slate-400">•</span>
                    <span class="font-bold text-slate-800">{{ $dec->type?->type_name_ar ?? 'عام' }}</span>
                </div>
                @if($visibleMembersMobile->count() > 1)
                    <span class="font-bold text-slate-800 block mt-0.5 truncate" title="{{ $visibleMembersMobile->pluck('full_name_ar')->implode('، ') }}">
                        قرار جماعي ({{ $visibleMembersMobile->count() }} كوادر)
                    </span>
                @elseif($visiblePrimaryMobile)
                    @if($decViewerMobile)
                        <a href="{{ route('archive.preview', $decVerMobile->document_version_id) }}"
                           data-doc-viewer="{{ json_encode($decViewerMobile, JSON_UNESCAPED_UNICODE) }}"
                           class="font-bold text-primary hover:underline block mt-0.5 truncate">
                            {{ $visiblePrimaryMobile->full_name_ar }} <span class="text-2xs-plus text-slate-400 font-mono">({{ $visiblePrimaryMobile->employee_number }})</span>
                        </a>
                    @else
                        <span class="font-bold text-slate-800 block mt-0.5 truncate">
                            {{ $visiblePrimaryMobile->full_name_ar }} <span class="text-2xs-plus text-slate-400 font-mono">({{ $visiblePrimaryMobile->employee_number }})</span>
                        </span>
                    @endif
                @endif
            </div>
            <x-status-badge :label="$dec->is_valid ? 'سارٍ' : 'غير سارٍ'" :tone="$dec->is_valid ? 'success' : 'neutral'" class="shrink-0" />
        </div>

        <div class="grid grid-cols-3 gap-1.5 text-compact bg-slate-50 rounded p-2">
            <div><span class="text-slate-400 block text-2xs">الإصدار</span> <strong class="font-mono">{{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}</strong></div>
            <div><span class="text-slate-400 block text-2xs">النفاذ</span> <strong class="font-mono">{{ $dec->effective_start_date ? $dec->effective_start_date->format('Y-m-d') : '—' }}</strong></div>
            <div>
                <span class="text-slate-400 block text-2xs">الانتهاء</span>
                <strong class="font-mono {{ $dec->is_valid && $dec->effective_end_date && $dec->effective_end_date->lte(now()->addDays(30)) ? ($dec->effective_end_date->isPast() ? 'text-rose-600' : 'text-amber-700') : '' }}">
                    {{ $dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'مفتوح' }}
                </strong>
            </div>
        </div>

        @if($dec->statement || $dec->notes)
            <p class="text-compact text-slate-600 leading-snug">{{ $dec->statement ?: $dec->notes }}</p>
        @endif

        <div class="flex items-center justify-end gap-2 pt-1 border-t border-slate-100">
            @if($dec->documents->count() > 0 && ($decDoc = $dec->documents->first()) && ($decVer = $decDoc->currentVersion))
                @php
                    $decViewerMob = $decDoc->toViewerPayload($decVer, $dec->type?->type_name_ar ?? 'قرار إداري', $dec->decision_number) + ['employeeName' => $visiblePrimaryMobile?->full_name_ar];
                @endphp
                <x-button :href="route('archive.preview', $decVer->document_version_id)"
                          :data-doc-viewer="json_encode($decViewerMob, JSON_UNESCAPED_UNICODE)"
                          variant="ghost" size="xs" class="px-2.5 bg-primary-surface text-primary"
                          icon="fa-solid fa-file-pdf">الوثيقة</x-button>
            @endif
            @if($canManageDecisions)
                <x-button variant="subtle" size="xs" class="px-2.5 border-slate-200"
                          data-update-url="{{ route('decisions.update', $dec->decision_id) }}"
                          :data-dec="$dec->toJson()"
                          onclick="editDecision(this)"
                          icon="fa-solid fa-pen-to-square">تعديل</x-button>
            @endif
            @if($canDeleteDecisions)
                <x-delete-button :action="route('decisions.destroy', $dec->decision_id)" confirm="تأكيد حذف هذا القرار؟" title="حذف القرار" btnClass="px-2.5 py-1 bg-rose-50 text-rose-600 rounded border border-rose-200 font-bold cursor-pointer" />
            @endif
        </div>
    </div>
@empty
    @if(($startIndex ?? 0) === 0)
        <x-empty-state title="لا توجد قرارات مطابقة لمعايير البحث." />
    @endif
@endforelse
