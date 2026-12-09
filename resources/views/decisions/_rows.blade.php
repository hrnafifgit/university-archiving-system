@forelse($decisions as $index => $dec)
    @php
        $rowNumber = ($startIndex ?? 0) + $index + 1;
        $decDocRow = $dec->documents->first();
        $decVerRow = $decDocRow?->currentVersion;
        $visibleMembersRow = $dec->employees ?? collect();
        $visiblePrimaryRow = $visibleMembersRow->firstWhere('pivot.is_primary', true)
            ?? $visibleMembersRow->first();
        $decViewerRow = $decDocRow && $decVerRow
            ? $decDocRow->toViewerPayload($decVerRow, $dec->type?->type_name_ar ?? 'قرار إداري', $dec->decision_number) + ['employeeName' => $visiblePrimaryRow?->full_name_ar]
            : null;
    @endphp
    <tr class="hover:bg-slate-50/80 transition {{ $rowNumber % 2 === 1 ? 'bg-white' : 'bg-slate-50/30' }}">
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
        <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap font-normal">
            {{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}
        </td>
        <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap font-normal">
            {{ $dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'مفتوح' }}
        </td>
        <td class="py-2.5 px-3 text-center whitespace-nowrap">
            <x-status-badge :label="$dec->is_valid ? 'سارٍ' : 'غير سارٍ'" :tone="$dec->is_valid ? 'success' : 'neutral'" />
        </td>
        <td class="py-2.5 px-3 text-slate-700 max-w-0 truncate overflow-hidden" title="{{ $dec->statement ?: $dec->notes }}">
            {{ $dec->statement ?: ($dec->notes ?: '—') }}
        </td>
        <td class="py-2.5 px-3 text-center whitespace-nowrap">
            <div class="flex items-center justify-center gap-1.5">
                @if($decViewerRow)
                    <x-button :href="route('archive.preview', $decVerRow->document_version_id)"
                              :data-doc-viewer="json_encode($decViewerRow, JSON_UNESCAPED_UNICODE)"
                              variant="ghost" size="icon-sm" class="border border-slate-200 hover:text-primary"
                              icon="fa-solid fa-file-pdf" title="معاينة وثيقة القرار" />
                @else
                    <span class="w-7 h-7 inline-flex items-center justify-center text-slate-300 rounded border border-dashed border-slate-200 text-xs select-none" title="لا توجد وثيقة مرفقة">
                        <i class="fa-solid fa-minus text-micro"></i>
                    </span>
                @endif
                @if($canManageDecisions)
                    <x-button variant="ghost" size="icon-sm" class="border border-slate-200"
                              data-update-url="{{ route('decisions.update', $dec->decision_id) }}"
                              :data-dec="$dec->toJson()"
                              onclick="editDecision(this)"
                              icon="fa-solid fa-pen-to-square" title="تعديل القرار" />
                @endif
                @if($canDeleteDecisions)
                    <x-delete-button :action="route('decisions.destroy', $dec->decision_id)" confirm="تأكيد حذف هذا القرار؟" title="حذف القرار" formClass="inline-flex" btnClass="w-7 h-7 inline-flex items-center justify-center text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" />
                @endif
            </div>
        </td>
    </tr>
@empty
    @if(($startIndex ?? 0) === 0)
        <x-empty-state colspan="9" title="لا توجد قرارات مطابقة لمعايير البحث." />
    @endif
@endforelse
