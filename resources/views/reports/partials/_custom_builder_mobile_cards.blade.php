@forelse($customReportData as $idx => $row)
    <div class="border border-slate-200 rounded-lg bg-white p-2.5 shadow-2xs text-xs space-y-1.5">
        <div class="flex items-center justify-between border-b border-slate-100 pb-1">
            <span class="font-extrabold text-primary">{{ $row['full_name_ar'] ?? ('سجل #' . ($idx + 1)) }}</span>
            <span class="px-1.5 py-0.5 rounded bg-slate-100 font-mono text-2xs text-slate-600">#{{ $row['serial'] ?? ($idx + 1) }}</span>
        </div>
        <div class="grid grid-cols-2 gap-1.5 text-compact">
            @foreach($selectedColumns as $cKey)
                @if($cKey !== 'serial' && $cKey !== 'full_name_ar')
                    <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                        <span class="block text-2xs text-slate-500 truncate">{{ $availableColumns[$cKey] ?? $cKey }}</span>
                        <strong class="text-slate-900 break-words">
                            @if($cKey === 'doc_link' && !empty($row['doc_name']))
                                <span class="text-primary">مرفق</span>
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
    @if(!isset($isAppend) || !$isAppend)
        <div class="p-6 text-center text-slate-400 font-bold border border-slate-200 rounded-lg bg-white">لا توجد نتائج مطابقة</div>
    @endif
@endforelse
