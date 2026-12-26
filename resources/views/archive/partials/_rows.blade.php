@forelse($documents as $index => $doc)
    @php
        $v = $doc->currentVersion ?? $doc->versions->first();
        $hasFile = $v && ! empty($v->storage_key);
        $viewerRowData = $v ? $doc->toViewerPayload($v) : null;
        $canSwipeEditArchive = (bool) ($canUpdateArchive ?? false);
    @endphp
    <tr class="archive-doc-row cursor-pointer select-none hover:bg-slate-50/80 transition {{ $index % 2 == 0 ? 'bg-white' : 'bg-slate-50/30' }}"
        onclick="selectArchiveRow(this, event)"
        ondblclick="previewSelectedArchiveRow(this, event)"
        data-swipe-row
        @if($v)
        data-swipe-right-action="archive-preview"
        data-swipe-right-label="معاينة"
        data-swipe-right-icon="fa-solid fa-eye"
        data-swipe-right-tone="emerald"
        @endif
        @if($canSwipeEditArchive)
        data-swipe-left-action="archive-edit"
        data-swipe-left-label="تعديل"
        data-swipe-left-icon="fa-solid fa-pen-to-square"
        data-swipe-left-tone="amber"
        @endif
        data-preview-url="{{ $v ? route('archive.preview', $v->document_version_id) : '' }}"
        data-download-url="{{ $hasFile ? route('archive.download', $v->document_version_id) : '' }}"
        data-update-url="{{ ($canUpdateArchive ?? false) ? route('archive.update_metadata', $doc->document_id) : '' }}"
        data-upgrade-url="{{ ($canCreateArchive ?? false) ? route('archive.versions.store', $doc->document_id) : '' }}"
        data-delete-url="{{ ($canDeleteArchive ?? false) ? route('archive.destroy', $doc->document_id) : '' }}"
        data-doc="{{ $doc->toJson() }}"
        data-viewer="{{ json_encode($viewerRowData, JSON_UNESCAPED_UNICODE) }}">
        <td class="py-2.5 px-3 min-w-0">
            <span class="font-bold text-slate-800 flex items-center gap-1.5 min-w-0">
                <i class="fa-regular fa-file-lines text-slate-400 text-sm shrink-0"></i>
                <span class="truncate" title="{{ $doc->document_title }}">{{ $doc->document_title }}</span>
                @if($doc->is_confidential)
                    <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-micro-plus font-bold shrink-0">سري</span>
                @endif
            </span>
        </td>
        <td class="py-2.5 px-2 min-w-0">
            @if($doc->employee)
                <a href="{{ route('employees.show', $doc->employee->employee_id) }}" class="font-bold text-primary hover:underline flex items-center gap-1 min-w-0" title="{{ $doc->employee->full_name_ar }}">
                    <span class="truncate">{{ $doc->employee->full_name_ar }}</span>
                </a>
            @else
                <span class="text-slate-400 font-normal">سجل عام</span>
            @endif
        </td>
        <td class="hidden xl:table-cell py-2.5 px-2 text-slate-700 font-medium min-w-0">
            <span class="inline-block max-w-full truncate bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-compact border border-slate-200" title="{{ $doc->documentType?->type_name_ar ?? 'عام' }}">
                {{ $doc->documentType?->type_name_ar ?? 'عام' }}
            </span>
        </td>
    </tr>
@empty
    @if($documents->currentPage() === 1)
        <x-empty-state colspan="3" icon="fa-solid fa-inbox" title="لا توجد وثائق مؤرشفة مطابقة للبحث أو التصفية." />
    @endif
@endforelse
