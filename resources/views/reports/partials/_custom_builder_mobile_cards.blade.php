@forelse($customReportData as $idx => $row)
    <div class="border border-slate-200 rounded-lg bg-white p-3 shadow-2xs text-xs space-y-2">
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-1.5">
            <span data-mobile-col-field="full_name_ar"
                  class="font-bold text-slate-900 truncate rounded px-1">{{ $row['full_name_ar'] ?? ('سجل #' . ($idx + 1)) }}</span>
            <span data-mobile-col-field="serial"
                  class="px-1.5 py-0.5 rounded bg-slate-100 font-mono text-2xs text-slate-600 shrink-0">#{{ $row['serial'] ?? ($idx + 1) }}</span>
        </div>
        <div class="grid grid-cols-2 gap-1.5 text-compact">
            @foreach($selectedColumns as $cKey)
                @if($cKey !== 'serial' && $cKey !== 'full_name_ar')
                    <div data-mobile-col-field="{{ $cKey }}"
                         class="bg-slate-50/80 border border-slate-100 rounded px-2 py-1 min-w-0">
                        <span class="block text-2xs text-slate-500 truncate">{{ $availableColumns[$cKey] ?? $cKey }}</span>
                        <strong class="text-slate-800 break-words font-semibold">
                            @if($cKey === 'doc_link' && ! empty($row['doc_name']))
                                مرفق
                            @else
                                {{ $row[$cKey] ?? '—' }}
                            @endif
                        </strong>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
@empty
    @if(! isset($isAppend) || ! $isAppend)
        <div class="p-8 text-center text-slate-400 font-bold border border-slate-200 rounded-lg bg-white">
            لا توجد نتائج مطابقة لمعايير التقرير المحددة.
        </div>
    @endif
@endforelse
