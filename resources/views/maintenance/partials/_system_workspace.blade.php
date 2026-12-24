    {{-- مؤشرات الحالة --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 text-xs shrink-0">
        <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-2xs">
            <div class="flex items-center justify-between text-slate-500 text-compact font-semibold">
                <span>قاعدة البيانات</span>
                <span class="font-mono font-bold text-emerald-700">{{ strtoupper($dbHealth['driver']) }}</span>
            </div>
            <div class="font-mono font-black text-base text-slate-900 mt-0.5" dir="ltr">{{ $dbHealth['db_size_mb'] }} MB</div>
            <div class="text-compact text-slate-500">اتصالات نشطة: <strong class="font-mono text-slate-700">{{ $dbHealth['active_connections'] ?? '—' }}</strong></div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-2xs">
            <div class="flex items-center justify-between text-slate-500 text-compact font-semibold">
                <span>فهارس البحث (pg_trgm)</span>
                <span class="font-mono font-bold {{ $dbHealth['pg_trgm_version'] ? 'text-emerald-700' : 'text-rose-700' }}">
                    {{ $dbHealth['pg_trgm_version'] ? 'v' . $dbHealth['pg_trgm_version'] : 'غير مفعل' }}
                </span>
            </div>
            <div class="font-mono font-black text-base text-slate-900 mt-0.5">{{ $dbHealth['pg_trgm_indexes'] }} GIN</div>
            <div class="text-compact text-slate-500">الكاش: <span class="font-mono">v{{ $cacheStats['stats_version'] }}</span></div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-2xs">
            <div class="flex items-center justify-between text-slate-500 text-compact font-semibold">
                <span>الطابور</span>
                <span class="font-mono text-slate-600">{{ $queueStats['connection'] }}</span>
            </div>
            <div class="flex items-baseline gap-2.5 mt-0.5">
                <span class="font-mono font-black text-base text-slate-900">{{ $queueStats['pending_jobs'] }} منتظرة</span>
                <span class="font-mono font-bold text-xs {{ $queueStats['failed_jobs_count'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">
                    {{ $queueStats['failed_jobs_count'] }} فاشلة
                </span>
            </div>
            <div class="text-compact text-slate-500">النسخ: <strong class="font-mono text-slate-700">{{ $runtime['backups_count'] }}</strong></div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 shadow-2xs">
            <div class="flex items-center justify-between text-slate-500 text-compact font-semibold">
                <span>الخادم والقرص</span>
                <span class="font-mono font-bold text-primary">PHP {{ PHP_MAJOR_VERSION }}.{{ PHP_MINOR_VERSION }}</span>
            </div>
            <div class="font-mono font-black text-base text-slate-900 mt-0.5">{{ $runtime['disk_free_gb'] }} GB <span class="text-compact font-medium text-slate-400">متاح</span></div>
            <div class="text-compact text-slate-500 font-mono">Laravel {{ $runtime['laravel_version'] }}</div>
        </div>
    </div>

    {{-- سياسات وضوابط الكادر --}}
    @if(!empty($policies) && $policies->isNotEmpty())
        @php
            $sysCanUpdatePolicies = \App\Models\AppUser::canCurrent('audit_logs.create');
            $sysModeLabels = [
                'block' => 'منع',
                'warn' => 'تحذير',
                'off' => 'معطّل',
            ];
        @endphp
        <form method="POST"
              action="{{ route('maintenance.system.policies.update') }}"
              data-live-form="maintenance"
              class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden shrink-0">
            @csrf
            @method('PUT')

            <div class="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2 text-xs">
                <span class="font-bold text-slate-800 flex items-center gap-1.5">
                    <i class="fa-solid fa-sliders text-slate-500"></i>
                    <span>سياسات وضوابط الكادر</span>
                </span>
                @if($sysCanUpdatePolicies)
                    <x-button type="submit" variant="primary" size="xs" class="px-3 rounded-md" icon="fa-solid fa-check text-2xs">
                        حفظ
                    </x-button>
                @endif
            </div>

            <div class="p-3 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5 text-xs">
                @foreach($policies as $policy)
                    <div class="flex items-center justify-between gap-3 px-3 py-2 rounded-md border border-slate-200/80 bg-slate-50/40">
                        <label for="sys_policy_{{ $policy->policy_key }}" class="font-semibold text-slate-800 leading-snug min-w-0">
                            {{ $policy->label_ar }}
                        </label>
                        @if($policy->value_type === 'mode')
                            <select id="sys_policy_{{ $policy->policy_key }}"
                                    name="policies[{{ $policy->policy_key }}]"
                                    @disabled(! $sysCanUpdatePolicies)
                                    class="w-24 shrink-0 bg-white border border-slate-300 rounded px-2 py-1 text-compact font-bold text-slate-800 focus:border-primary focus:outline-none">
                                @foreach($sysModeLabels as $modeVal => $modeText)
                                    <option value="{{ $modeVal }}" @selected($policy->policy_value === $modeVal)>{{ $modeText }}</option>
                                @endforeach
                            </select>
                        @elseif($policy->value_type === 'integer')
                            <input type="number"
                                   id="sys_policy_{{ $policy->policy_key }}"
                                   name="policies[{{ $policy->policy_key }}]"
                                   value="{{ $policy->policy_value }}"
                                   min="0"
                                   max="100"
                                   dir="ltr"
                                   @disabled(! $sysCanUpdatePolicies)
                                   class="w-20 shrink-0 bg-white border border-slate-300 rounded px-2 py-1 text-compact font-mono font-bold text-center text-slate-800 focus:border-primary focus:outline-none">
                        @endif
                    </div>
                @endforeach
            </div>
        </form>
    @endif

    {{-- المهام المجدولة (تُعرض عند وجود مهام مسجلة) --}}
    @if(count($scheduledTasks) > 0)
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden shrink-0">
        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs">
            <span class="font-bold text-slate-800 flex items-center gap-1.5">
                <i class="fa-regular fa-clock text-primary"></i> المهام المجدولة
            </span>
            <span class="font-mono text-compact text-slate-500">{{ count($scheduledTasks) }}</span>
        </div>

        <div class="md:hidden divide-y divide-slate-100">
            @foreach($scheduledTasks as $t)
                <div class="p-2.5 text-xs flex items-center justify-between gap-2">
                    <span class="font-mono font-bold text-slate-900 truncate" dir="ltr">{{ $t['command'] }}</span>
                    <span class="font-mono text-compact text-primary font-bold shrink-0" dir="ltr">{{ $t['expression'] }}</span>
                </div>
            @endforeach
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact">
                    <tr>
                        <th class="p-2 px-3">الأمر</th>
                        <th class="p-2 px-3 font-mono w-40 text-center">Cron</th>
                        <th class="p-2 px-3 font-mono w-40 text-center">المنطقة الزمنية</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($scheduledTasks as $t)
                        <tr class="hover:bg-slate-50/70">
                            <td class="p-2 px-3 font-mono font-bold text-slate-800 text-right" dir="ltr">{{ $t['command'] }}</td>
                            <td class="p-2 px-3 font-mono text-primary font-bold text-center" dir="ltr">{{ $t['expression'] }}</td>
                            <td class="p-2 px-3 font-mono text-slate-500 text-center" dir="ltr">{{ $t['timezone'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- المهام الفاشلة --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden shrink-0">
        <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="font-bold text-slate-800 flex items-center gap-1.5">
                <i class="fa-solid fa-triangle-exclamation {{ $queueStats['failed_jobs_count'] > 0 ? 'text-rose-600' : 'text-slate-400' }}"></i>
                <span>المهام الفاشلة</span>
                <span class="font-mono text-compact text-slate-500">({{ $queueStats['failed_jobs_count'] }})</span>
            </span>
            @if($queueStats['failed_jobs_count'] > 0 && \App\Models\AppUser::canCurrent('audit_logs.delete'))
                <form method="POST" action="{{ route('maintenance.system.flush_failed') }}" data-live-form="maintenance" data-confirm="تأكيد تفريغ كافة المهام الفاشلة؟">
                    @csrf
                    <x-button type="submit" variant="danger-soft" size="xs" class="px-2.5 rounded">
                        تفريغ الكل
                    </x-button>
                </form>
            @endif
        </div>

        @if($queueStats['failed_jobs_count'] > 0)
            <div class="divide-y divide-slate-100 text-xs">
                @foreach($queueStats['failed_jobs'] as $fj)
                    <div class="p-2.5 px-3 flex flex-col sm:flex-row sm:items-start justify-between gap-2 hover:bg-slate-50/50">
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-mono font-bold text-slate-900 flex flex-wrap items-center gap-2 text-compact">
                                <span>#{{ $fj->id }}</span>
                                <span>{{ $fj->queue }} ({{ $fj->connection }})</span>
                                <span class="text-slate-400 font-normal" dir="ltr">{{ $fj->failed_at }}</span>
                            </div>
                            <div class="font-mono text-compact text-rose-700 truncate" dir="ltr">
                                {{ strtok((string) $fj->exception, "\n") }}
                            </div>
                            @if(str_contains((string) $fj->exception, "\n"))
                                <details class="text-compact">
                                    <summary class="text-slate-500 hover:text-primary font-bold cursor-pointer select-none">التفاصيل</summary>
                                    <pre class="mt-1 p-2 bg-slate-900 text-slate-100 rounded overflow-x-auto font-mono text-2xs-plus max-h-48 text-left" dir="ltr">{{ $fj->exception }}</pre>
                                </details>
                            @endif
                        </div>
                        @if(\App\Models\AppUser::canCurrent('audit_logs.create'))
                            <form method="POST" action="{{ route('maintenance.system.retry_failed', $fj->uuid ?: $fj->id) }}" data-live-form="maintenance" class="shrink-0">
                                @csrf
                                <x-button type="submit" variant="info-soft" size="xs" class="px-2.5 rounded" icon="fa-solid fa-rotate-right ml-1">
                                    إعادة
                                </x-button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <div class="px-3 py-3 text-xs text-slate-500 flex items-center gap-2">
                <i class="fa-solid fa-circle-check text-emerald-500"></i>
                <span>لا توجد مهام فاشلة.</span>
            </div>
        @endif
    </div>
