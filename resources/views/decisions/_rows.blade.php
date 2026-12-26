@forelse($decisions as $index => $dec)
    @php
        $rowNumber = ($startIndex ?? 0) + $index + 1;
        $decDocRow = $dec->documents->first();
        $decVerRow = $decDocRow?->currentVersion;
        $hasFileRow = $decVerRow && ! empty($decVerRow->storage_key);
        $visibleMembersRow = $dec->employees ?? collect();
        $visiblePrimaryRow = $visibleMembersRow->firstWhere('pivot.is_primary', true)
            ?? $visibleMembersRow->first();
        $decViewerRow = $decDocRow && $decVerRow
            ? $decDocRow->toViewerPayload($decVerRow, $dec->type?->type_name_ar ?? 'قرار إداري', $dec->decision_number) + ['employeeName' => $visiblePrimaryRow?->full_name_ar]
            : null;
    @endphp
    @php
        $decIsActive = (bool) ($dec->is_active ?? true);
        $canSwipeEditDec = ($canUpdateDecisions ?? $canManageDecisions ?? false);
    @endphp
    <tr class="decision-row cursor-pointer select-none hover:bg-slate-50/80 transition {{ $rowNumber % 2 === 1 ? 'bg-white' : 'bg-slate-50/30' }} {{ ! $decIsActive ? 'opacity-65' : '' }}"
        onclick="selectDecisionRow(this, event)"
        ondblclick="previewSelectedDecisionRow(this, event)"
        data-swipe-row
        @if($decVerRow)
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
        data-preview-url="{{ $decVerRow ? route('archive.preview', $decVerRow->document_version_id) : '' }}"
        data-download-url="{{ $hasFileRow ? route('archive.download', $decVerRow->document_version_id) : '' }}"
        data-dec="{{ $dec->toJson() }}"
        data-viewer="{{ json_encode($decViewerRow, JSON_UNESCAPED_UNICODE) }}">
        <td class="py-2.5 px-3 text-center text-slate-400 font-mono text-xs">{{ $rowNumber }}</td>
        <td class="py-2.5 px-3 font-mono font-bold text-primary text-center text-xs truncate" title="{{ $dec->decision_number ?: '—' }}">
            {{ $dec->decision_number ?: '—' }}
        </td>
        <td class="py-2.5 px-3 text-slate-800 font-bold truncate" title="{{ $dec->type?->type_name_ar ?? 'عام' }}">
            {{ $dec->type?->type_name_ar ?? 'عام' }}
        </td>
        <td class="py-2.5 px-3 max-w-0 truncate">
            @if($visibleMembersRow->count() > 1)
                <span class="font-bold text-slate-900 block truncate" title="{{ $visibleMembersRow->pluck('full_name_ar')->implode('، ') }}">
                    قرار جماعي ({{ $visibleMembersRow->count() }} كوادر)
                </span>
            @elseif($visiblePrimaryRow)
                @if($decViewerRow)
                    <a href="{{ route('archive.preview', $decVerRow->document_version_id) }}"
                       data-doc-viewer="{{ json_encode($decViewerRow, JSON_UNESCAPED_UNICODE) }}"
                       class="font-bold text-primary hover:underline block truncate"
                       title="فتح وثيقة القرار {{ $dec->decision_number ?: '' }}">
                        {{ $visiblePrimaryRow->full_name_ar }}
                    </a>
                @else
                    <span class="font-bold text-slate-800 block truncate" title="{{ $visiblePrimaryRow->full_name_ar }} ({{ $visiblePrimaryRow->employee_number }})">
                        {{ $visiblePrimaryRow->full_name_ar }}
                    </span>
                @endif
            @else
                <span class="text-slate-300">—</span>
            @endif
        </td>
        <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap font-normal" dir="ltr">
            {{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}
        </td>
        <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap font-normal" dir="ltr">
            {{ $dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'مفتوح' }}
        </td>
        <td class="py-2.5 px-3 text-center whitespace-nowrap">
            <x-status-badge :label="$dec->effective_status_label" :tone="$dec->effective_status_tone" />
        </td>
        <td class="py-2.5 px-3 text-slate-700 max-w-0 truncate overflow-hidden" title="{{ $dec->statement ?? '' }}">
            {{ $dec->statement ?: '—' }}
        </td>
    </tr>
@empty
    @if(($startIndex ?? 0) === 0)
        <x-empty-state colspan="8" title="لا توجد قرارات مطابقة لمعايير البحث." />
    @endif
@endforelse
