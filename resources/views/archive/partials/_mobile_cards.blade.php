@forelse($documents as $doc)
    @php
        $v = $doc->currentVersion ?? $doc->versions->first();
        $hasFile = $v && ! empty($v->storage_key);
        $viewerRowData = $v ? $doc->toViewerPayload($v) : null;
        $canSwipeEditArchive = (bool) ($canUpdateArchive ?? false);
    @endphp
    <div class="archive-doc-row p-3 bg-white cursor-pointer select-none hover:bg-slate-50 transition text-xs"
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
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0 flex-1">
                <div class="font-extrabold text-slate-900 flex items-center gap-1.5">
                    <i class="fa-regular fa-file-lines text-primary shrink-0"></i>
                    <span class="truncate">{{ $doc->document_title }}</span>
                    @if($doc->is_confidential)
                        <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-micro-plus font-bold shrink-0">سري</span>
                    @endif
                </div>
                <div class="text-compact text-slate-500 mt-0.5 truncate">
                    @if($doc->employee)
                        <a href="{{ route('employees.show', $doc->employee->employee_id) }}" class="font-bold text-primary hover:underline">
                            {{ $doc->employee->full_name_ar }}
                        </a>
                    @else
                        <span>سجل عام</span>
                    @endif
                </div>
            </div>
            <span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-2xs border border-slate-200 shrink-0 font-bold">
                {{ $doc->documentType?->type_name_ar ?? 'عام' }}
            </span>
        </div>
    </div>
@empty
    @if($documents->currentPage() === 1)
        <x-empty-state icon="fa-solid fa-inbox" title="لا توجد وثائق مؤرشفة مطابقة للبحث أو التصفية." />
    @endif
@endforelse
