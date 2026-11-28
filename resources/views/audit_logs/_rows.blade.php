@forelse($logs as $log)
<tr class="hover:bg-slate-50/80 transition-colors">
    <td class="p-2.5 text-center font-mono text-slate-400 font-bold text-[11px]">
        {{ $log->audit_log_id }}
    </td>
    <td class="p-2.5 font-mono text-[11px] text-slate-600 text-right" dir="ltr">
        <span class="block text-slate-900 font-bold">{{ $log->occurred_at ? $log->occurred_at->format('Y-m-d H:i:s') : '—' }}</span>
        <span class="text-[10px] text-slate-400">{{ $log->occurred_at ? $log->occurred_at->diffForHumans() : '' }}</span>
    </td>
    <td class="p-2.5">
        @if($log->user)
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-6 h-6 rounded-full bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center text-[10px] font-black shrink-0">
                    {{ mb_strtoupper(mb_substr($log->user->username, 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <span class="font-bold text-slate-900 block leading-tight truncate">{{ $log->user->username }}</span>
                    @if($log->user->employee)
                        <span class="text-[10px] text-slate-500 block truncate">{{ $log->user->employee->full_name_ar }}</span>
                    @else
                        <span class="text-[10px] text-purple-700 font-bold block">حساب نظامي</span>
                    @endif
                </div>
            </div>
        @else
            <span class="inline-flex items-center gap-1 text-[11px] text-slate-400 italic">
                <i class="fa-solid fa-robot text-[10px]"></i> النظام التلقائي
            </span>
        @endif
    </td>
    <td class="p-2.5">
        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono font-bold border {{ $log->actionBadgeClass() }}">
            {{ $log->action_code }}
        </span>
    </td>
    <td class="p-2.5">
        <span class="font-mono text-slate-800 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded text-[11px] font-semibold">
            {{ $log->entity_name }}
        </span>
    </td>
    <td class="p-2.5 font-mono text-[11px] text-slate-500 truncate max-w-[130px]" dir="ltr" title="{{ $log->entity_id }}">
        {{ $log->entity_id ? Str::limit($log->entity_id, 12) : '—' }}
    </td>
    <td class="p-2.5 font-mono text-[11px] text-slate-600 text-right" dir="ltr">
        {{ $log->ip_address ?: '127.0.0.1' }}
    </td>
    <td class="p-2.5 text-center">
        @if($log->old_values || $log->new_values)
            <button type="button"
                data-audit-payload="{{ json_encode($log->payloadMeta(), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}"
                onclick="openPayloadModalFromBtn(this)"
                class="px-2.5 py-1 bg-slate-100 hover:bg-primary-surface hover:text-primary text-slate-700 border border-slate-200 hover:border-primary/30 rounded text-[11px] font-bold transition-colors inline-flex items-center gap-1 cursor-pointer">
                <i class="fa-solid fa-code-compare text-[10px]"></i>
                <span>استعراض</span>
            </button>
        @else
            <span class="text-slate-300 text-[11px]">—</span>
        @endif
    </td>
</tr>
@empty
@if(!request()->ajax() && request()->get('ajax') != '1')
    <x-empty-state colspan="8" icon="fa-solid fa-clipboard-list" title="لا توجد عمليات مسجلة في سجل التدقيق حالياً" />
@endif
@endforelse
