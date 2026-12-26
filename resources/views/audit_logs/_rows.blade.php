@forelse($logs as $log)
<tr class="hover:bg-slate-50/80 transition-colors"
    @if($log->old_values || $log->new_values)
    data-swipe-row
    data-swipe-right-action="audit-details"
    data-swipe-right-label="التفاصيل"
    data-swipe-right-icon="fa-solid fa-eye"
    data-swipe-right-tone="emerald"
    @endif>
    <td class="p-2.5 text-center font-mono text-slate-400 font-bold text-compact">
        {{ $log->audit_log_id }}
    </td>
    <td class="p-2.5 font-mono text-compact text-slate-600 text-right" dir="ltr">
        <span class="block text-slate-900 font-bold">{{ $log->occurred_at ? $log->occurred_at->format('Y-m-d H:i:s') : '—' }}</span>
        <span class="text-2xs text-slate-400">{{ $log->occurred_at ? $log->occurred_at->diffForHumans() : '' }}</span>
    </td>
    <td class="p-2.5">
        @if($log->user)
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-6 h-6 rounded-full bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center text-2xs font-black shrink-0">
                    {{ mb_strtoupper(mb_substr($log->user->username, 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <span class="font-bold text-slate-900 block leading-tight truncate">{{ $log->user->username }}</span>
                    @if($log->user->employee)
                        <span class="text-2xs text-slate-500 block truncate">{{ $log->user->employee->full_name_ar }}</span>
                    @else
                        <span class="text-2xs text-slate-500 font-medium block">حساب نظامي</span>
                    @endif
                </div>
            </div>
        @else
            <span class="inline-flex items-center gap-1 text-compact text-slate-400 italic">
                <i class="fa-solid fa-robot text-2xs"></i> النظام التلقائي
            </span>
        @endif
    </td>
    <td class="p-2.5">
        <span class="text-xs font-bold {{ $log->actionBadgeClass() }}">
            {{ $log->actionLabel() }}
        </span>
    </td>
    <td class="p-2.5">
        <span class="inline-flex items-center px-2 py-0.5 rounded border text-2xs font-bold {{ $log->actionResultBadgeClass() }}">
            {{ $log->actionResultLabel() }}
        </span>
    </td>
    <td class="p-2.5">
        <span class="font-medium text-slate-700 text-compact">
            {{ $log->entityLabel() }}
        </span>
    </td>
    <td class="p-2.5 font-mono text-compact text-slate-500 truncate max-w-[130px]" dir="ltr" title="{{ $log->entity_id }}">
        {{ $log->entity_id ? Str::limit($log->entity_id, 12) : '—' }}
    </td>
    <td class="p-2.5 font-mono text-compact text-slate-600 text-right" dir="ltr">
        {{ $log->ip_address ?: '127.0.0.1' }}
    </td>
    <td class="p-2.5 text-center">
        @if($log->old_values || $log->new_values)
            <x-button type="button"
                variant="subtle"
                size="xs"
                data-audit-payload="{{ json_encode($log->payloadMeta(), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}"
                onclick="openPayloadModalFromBtn(this)"
                class="px-2.5 border-slate-200 hover:bg-primary-surface hover:text-primary hover:border-primary/30 rounded"
                icon="fa-solid fa-code-compare text-2xs">
                استعراض
            </x-button>
        @else
            <span class="text-slate-300 text-compact">—</span>
        @endif
    </td>
</tr>
@empty
@if(!request()->ajax() && request()->get('ajax') != '1')
    <x-empty-state colspan="9" icon="fa-solid fa-clipboard-list" title="لا توجد عمليات مسجلة في سجل التدقيق حالياً" />
@endif
@endforelse
