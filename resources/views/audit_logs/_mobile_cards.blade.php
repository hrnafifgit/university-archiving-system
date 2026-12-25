@forelse($logs as $log)
    <div class="px-3 py-2.5 bg-white space-y-1 text-xs"
         @if($log->old_values || $log->new_values)
         data-swipe-row
         data-swipe-right-action="audit-details"
         data-swipe-right-label="التفاصيل"
         data-swipe-right-icon="fa-solid fa-eye"
         data-swipe-right-tone="emerald"
         @endif>
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 min-w-0 flex-1">
                <span class="text-compact font-bold shrink-0 {{ $log->actionBadgeClass() }}">
                    {{ $log->actionLabel() }}
                </span>
                <span class="text-slate-300">·</span>
                <span class="font-medium text-slate-700 truncate">
                    {{ $log->entityLabel() }}
                </span>
            </div>
            <span class="px-1.5 py-0.5 rounded border text-2xs font-bold shrink-0 {{ $log->actionResultBadgeClass() }}">
                {{ $log->actionResultLabel() }}
            </span>
        </div>

        <div class="flex items-center justify-between gap-2 text-2xs-plus text-slate-500">
            <div class="min-w-0 truncate">
                @if($log->user)
                    <strong class="text-slate-700">{{ $log->user->username }}</strong>
                @else
                    <span class="text-slate-400">النظام التلقائي</span>
                @endif
                <span>·</span>
                <span class="font-mono text-slate-400" dir="ltr">{{ $log->occurred_at ? $log->occurred_at->format('m-d H:i') : '—' }}</span>
            </div>
            @if($log->old_values || $log->new_values)
                <button type="button"
                        data-audit-payload="{{ json_encode($log->payloadMeta(), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}"
                        onclick="openPayloadModalFromBtn(this)"
                        class="text-primary font-bold hover:underline shrink-0 cursor-pointer">
                    التفاصيل
                </button>
            @endif
        </div>
    </div>
@empty
    @if(!request()->ajax() && request()->get('ajax') != '1')
        <x-empty-state icon="fa-solid fa-clipboard-list" title="لا توجد عمليات مسجلة في سجل التدقيق حالياً" />
    @endif
@endforelse
