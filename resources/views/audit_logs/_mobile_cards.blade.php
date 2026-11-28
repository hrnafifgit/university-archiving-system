@forelse($logs as $log)
    <div class="p-3 space-y-2 text-xs">
        <div class="flex items-start justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                <span class="font-mono text-slate-400 font-bold text-[11px]">#{{ $log->audit_log_id }}</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10.5px] font-mono font-bold border {{ $log->actionBadgeClass() }}">
                    {{ $log->action_code }}
                </span>
                <span class="font-mono text-slate-800 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded text-[10.5px] font-semibold">
                    {{ $log->entity_name }}
                </span>
            </div>
            <span class="font-mono text-[10.5px] text-slate-500 shrink-0" dir="ltr">{{ $log->ip_address ?: '127.0.0.1' }}</span>
        </div>

        <div class="flex items-center justify-between gap-2 text-[11px]">
            <div class="min-w-0 truncate">
                @if($log->user)
                    <strong class="text-slate-900">{{ $log->user->username }}</strong>
                    @if($log->user->employee)
                        <span class="text-slate-500">({{ $log->user->employee->full_name_ar }})</span>
                    @endif
                @else
                    <span class="text-slate-400 italic"><i class="fa-solid fa-robot text-[10px] ml-1"></i>النظام التلقائي</span>
                @endif
            </div>
            <span class="font-mono text-[10.5px] text-slate-500 shrink-0" dir="ltr">
                {{ $log->occurred_at ? $log->occurred_at->format('Y-m-d H:i') : '—' }}
            </span>
        </div>

        @if($log->entity_id || $log->old_values || $log->new_values)
            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-100">
                <span class="font-mono text-[10.5px] text-slate-400 truncate" dir="ltr">{{ $log->entity_id ? 'ID: ' . Str::limit($log->entity_id, 16) : '' }}</span>
                @if($log->old_values || $log->new_values)
                    <button type="button"
                            data-audit-payload="{{ json_encode($log->payloadMeta(), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}"
                            onclick="openPayloadModalFromBtn(this)"
                            class="px-2.5 py-1 bg-slate-100 hover:bg-primary-surface hover:text-primary text-slate-700 border border-slate-200 rounded text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition">
                        <i class="fa-solid fa-code-compare text-[10px]"></i>
                        <span>استعراض التغييرات</span>
                    </button>
                @endif
            </div>
        @endif
    </div>
@empty
    @if(!request()->ajax() && request()->get('ajax') != '1')
        <x-empty-state icon="fa-solid fa-clipboard-list" title="لا توجد عمليات مسجلة في سجل التدقيق حالياً" />
    @endif
@endforelse
