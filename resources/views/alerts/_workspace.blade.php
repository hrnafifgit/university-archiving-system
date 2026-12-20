@php
    $categoryLabels = [
        'all' => ['label' => 'الكل', 'icon' => 'fa-layer-group'],
        'hourly_contract' => ['label' => 'عقود المتعاقدين', 'icon' => 'fa-file-contract'],
        'decision_expiry' => ['label' => 'القرارات الإدارية', 'icon' => 'fa-gavel'],
        'change_request' => ['label' => 'طلبات الاعتماد', 'icon' => 'fa-code-pull-request'],
        'backup' => ['label' => 'النسخ الاحتياطي', 'icon' => 'fa-database'],
        'integrity' => ['label' => 'سلامة الأرشيف', 'icon' => 'fa-shield-halved'],
    ];

    $severityMeta = [
        'danger' => ['label' => 'عاجل', 'dot' => 'bg-rose-600', 'badge' => 'text-rose-700 border-rose-200 bg-rose-50'],
        'warning' => ['label' => 'تحذير', 'dot' => 'bg-amber-500', 'badge' => 'text-amber-800 border-amber-200 bg-amber-50'],
        'info' => ['label' => 'معلومة', 'dot' => 'bg-primary-light', 'badge' => 'text-primary-dark border-primary/20 bg-primary-surface'],
    ];

    $dangerCount = (int) ($severityCounts['danger'] ?? 0);
    $warningCount = (int) ($severityCounts['warning'] ?? 0);
    $infoCount = (int) ($severityCounts['info'] ?? 0);

    $persistedTypeMeta = \App\Models\Alert::TYPE_LABELS;
    $persistedStatusMeta = [
        'open' => ['label' => 'مفتوح', 'class' => 'text-rose-700 border-rose-200 bg-rose-50'],
        'in_progress' => ['label' => 'قيد المعالجة', 'class' => 'text-amber-800 border-amber-200 bg-amber-50'],
        'resolved' => ['label' => 'تمت المعالجة', 'class' => 'text-emerald-700 border-emerald-200 bg-emerald-50'],
        'dismissed' => ['label' => 'متجاهل', 'class' => 'text-slate-600 border-slate-200 bg-slate-100'],
    ];
    $persistedTotalAll = array_sum($persistedStatusCounts ?? []);
@endphp

    {{-- الترويسة الرئيسية وإجراءات إدارة الإشعارات --}}
    <div class="bg-white border border-slate-200 rounded-lg px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shrink-0">
        <div class="flex items-center gap-3 min-w-0">
            <div class="uas-page-icon w-10 h-10 rounded-xl flex items-center justify-center shrink-0">
                <i class="fa-regular fa-bell text-base"></i>
            </div>
            <div class="min-w-0">
                <h1 class="sr-only">مركز الإشعارات والتنبيهات التشغيلية</h1>
                <div class="text-compact flex flex-wrap items-center gap-1.5">
                    <span class="uas-meta uas-meta--primary" title="التنبيهات الفورية"><i class="fa-solid fa-bolt"></i> <strong class="font-mono">{{ $totalActiveCount }}</strong></span>
                    <span class="uas-meta uas-meta--gold" title="الدورية المفتوحة"><i class="fa-solid fa-calendar-check"></i> <strong class="font-mono">{{ $persistedOpenCount ?? 0 }}</strong></span>
                    <span class="uas-meta" title="المخفية"><i class="fa-regular fa-eye-slash"></i> <strong class="font-mono">{{ $dismissedCount }}</strong></span>
                    @if($scannedAt !== '')
                        <span class="uas-meta" title="آخر فحص"><i class="fa-solid fa-satellite-dish"></i> <strong class="font-mono" dir="ltr">{{ $scannedAt }}</strong></span>
                    @endif
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0 text-xs">
            @if($canScan)
                <form method="POST" action="{{ route('alerts.scan') }}" class="inline m-0" data-live-form="alerts" data-live-refresh-target="#alerts-live-workspace">
                    @csrf
                    <x-button type="submit" variant="primary" size="sm" icon="fa-solid fa-rotate text-compact">
                        فحص وتحديث
                    </x-button>
                </form>
            @endif

            @if($totalActiveCount > 0)
                <form method="POST" action="{{ route('alerts.dismiss') }}" class="inline m-0" data-live-form="alerts" data-live-refresh-target="#alerts-live-workspace">
                    @csrf
                    <input type="hidden" name="alert_key" value="__all__">
                    <x-button type="submit" variant="secondary" size="sm" icon="fa-regular fa-eye-slash text-compact">
                        تجاهل الكل
                    </x-button>
                </form>
            @endif

            @if($dismissedCount > 0)
                <form method="POST" action="{{ route('alerts.reset') }}" class="inline m-0" data-live-form="alerts" data-live-refresh-target="#alerts-live-workspace">
                    @csrf
                    <x-button type="submit" variant="secondary" size="sm" class="text-primary border-primary/30" icon="fa-solid fa-rotate-left text-compact">
                        استعادة المخفية ({{ $dismissedCount }})
                    </x-button>
                </form>
            @endif
        </div>
    </div>

    {{-- بطاقات الملخص السريع --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 shrink-0">
        <a href="{{ route('alerts.index', ['category' => $selectedCategory, 'severity' => 'all', 'search' => $searchQuery]) }}"
           class="bg-white border {{ $selectedSeverity === 'all' ? 'border-primary ring-1 ring-primary/20' : 'border-slate-200 hover:border-slate-300' }} rounded-lg px-3 py-2.5 flex items-center justify-between gap-2 transition">
            <div class="min-w-0">
                <div class="text-compact font-bold text-slate-500">إجمالي النشطة</div>
                <div class="text-lg font-black font-mono text-slate-900 mt-0.5">{{ $totalActiveCount }}</div>
            </div>
            <span class="uas-page-icon w-8 h-8 rounded-xl flex items-center justify-center shrink-0">
                <i class="fa-regular fa-bell text-xs"></i>
            </span>
        </a>

        <a href="{{ route('alerts.index', ['category' => $selectedCategory, 'severity' => 'danger', 'search' => $searchQuery]) }}"
           class="bg-white border {{ $selectedSeverity === 'danger' ? 'border-rose-400 ring-1 ring-rose-200' : 'border-slate-200 hover:border-slate-300' }} rounded-lg px-3 py-2.5 flex items-center justify-between gap-2 transition">
            <div class="min-w-0">
                <div class="text-compact font-bold text-slate-500">تنبيهات عاجلة</div>
                <div class="text-lg font-black font-mono text-rose-700 mt-0.5">{{ $dangerCount }}</div>
            </div>
            <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-circle-exclamation text-xs"></i>
            </span>
        </a>

        <a href="{{ route('alerts.index', ['category' => $selectedCategory, 'severity' => 'warning', 'search' => $searchQuery]) }}"
           class="bg-white border {{ $selectedSeverity === 'warning' ? 'border-amber-400 ring-1 ring-amber-200' : 'border-slate-200 hover:border-slate-300' }} rounded-lg px-3 py-2.5 flex items-center justify-between gap-2 transition">
            <div class="min-w-0">
                <div class="text-compact font-bold text-slate-500">تحذيرات قريبة</div>
                <div class="text-lg font-black font-mono text-amber-700 mt-0.5">{{ $warningCount }}</div>
            </div>
            <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-triangle-exclamation text-xs"></i>
            </span>
        </a>

        <a href="{{ route('alerts.index', ['category' => $selectedCategory, 'severity' => 'info', 'search' => $searchQuery]) }}"
           class="bg-white border {{ $selectedSeverity === 'info' ? 'border-primary/40 ring-1 ring-primary/20' : 'border-slate-200 hover:border-slate-300' }} rounded-lg px-3 py-2.5 flex items-center justify-between gap-2 transition">
            <div class="min-w-0">
                <div class="text-compact font-bold text-slate-500">معلومات ومهام</div>
                <div class="text-lg font-black font-mono text-primary mt-0.5">{{ $infoCount }}</div>
            </div>
            <span class="w-8 h-8 rounded-lg bg-primary-surface text-primary-light flex items-center justify-center shrink-0">
                <i class="fa-solid fa-circle-info text-xs"></i>
            </span>
        </a>
    </div>

    {{-- التنبيهات الدورية المحفوظة (جدول alerts) --}}
    @if(($activeTab ?? 'all') !== 'live')
        <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
            <div class="px-4 py-2.5 uas-card-head border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                <div class="flex items-center gap-2">
                    <span class="w-7 h-7 rounded-md bg-amber-50 text-amber-700 border border-amber-200 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-calendar-check text-xs"></i>
                    </span>
                    <div>
                        <h2 class="text-xs sm:text-sm font-extrabold text-slate-900">التنبيهات الدورية والمتابعة (السجل الشهري)</h2>
                        <p class="mt-1 text-2xs flex flex-wrap items-center gap-1">
                            <span class="uas-meta uas-meta--gold" title="مفتوح"><i class="fa-regular fa-folder-open"></i> {{ (int) ($persistedStatusCounts['open'] ?? 0) }}</span>
                            <span class="uas-meta" title="قيد المعالجة"><i class="fa-solid fa-spinner"></i> {{ (int) ($persistedStatusCounts['in_progress'] ?? 0) }}</span>
                            <span class="uas-meta uas-meta--primary" title="تمت المعالجة"><i class="fa-solid fa-check"></i> {{ (int) ($persistedStatusCounts['resolved'] ?? 0) }}</span>
                            <span class="uas-meta" title="متجاهل"><i class="fa-regular fa-eye-slash"></i> {{ (int) ($persistedStatusCounts['dismissed'] ?? 0) }}</span>
                        </p>
                    </div>
                </div>

                <form method="GET" action="{{ route('alerts.index') }}" class="flex flex-wrap items-center gap-2 m-0 text-xs">
                    <input type="hidden" name="category" value="{{ $selectedCategory }}">
                    <input type="hidden" name="severity" value="{{ $selectedSeverity }}">
                    <input type="hidden" name="search" value="{{ $searchQuery }}">
                    <input type="hidden" name="tab" value="{{ $activeTab ?? 'all' }}">

                    <select name="alert_type" onchange="this.form.submit()" class="bg-white border border-slate-300 rounded-md px-2.5 py-1.5 text-xs font-semibold text-slate-700">
                        <option value="all" @selected(($selectedPersistedType ?? 'all') === 'all')>كل الأنواع ({{ $persistedTotalAll }})</option>
                        @foreach($persistedTypeMeta as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" @selected(($selectedPersistedType ?? 'all') === $typeKey)>
                                {{ $typeLabel }} ({{ (int) ($persistedTypeCounts[$typeKey] ?? 0) }})
                            </option>
                        @endforeach
                    </select>

                    <select name="status" onchange="this.form.submit()" class="bg-white border border-slate-300 rounded-md px-2.5 py-1.5 text-xs font-semibold text-slate-700">
                        <option value="open_all" @selected(($selectedPersistedStatus ?? 'open_all') === 'open_all')>المفتوحة وقيد المعالجة ({{ $persistedOpenCount ?? 0 }})</option>
                        <option value="all" @selected(($selectedPersistedStatus ?? 'open_all') === 'all')>جميع الحالات ({{ $persistedTotalAll }})</option>
                        @foreach($persistedStatusMeta as $statusKey => $sMeta)
                            <option value="{{ $statusKey }}" @selected(($selectedPersistedStatus ?? 'open_all') === $statusKey)>
                                {{ $sMeta['label'] }} ({{ (int) ($persistedStatusCounts[$statusKey] ?? 0) }})
                            </option>
                        @endforeach
                    </select>
                </form>
            </div>

            <div class="divide-y divide-slate-200">
                @forelse($persistedAlerts as $pAlert)
                    @php
                        $pStatusMeta = $persistedStatusMeta[$pAlert->status] ?? $persistedStatusMeta['open'];
                        $pTypeLabel = $persistedTypeMeta[$pAlert->alert_type] ?? $pAlert->alert_type;
                    @endphp
                    <div class="p-3.5 sm:px-4 hover:bg-slate-50/70 transition flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded border text-2xs font-bold {{ $pStatusMeta['class'] }}">
                                    {{ $pStatusMeta['label'] }}
                                </span>
                                <span class="px-2 py-0.5 rounded border border-slate-200 bg-slate-50 text-slate-700 text-2xs font-semibold">
                                    {{ $pTypeLabel }}
                                </span>
                                @if($pAlert->due_date)
                                    <span class="px-2 py-0.5 rounded border border-slate-200 bg-white text-slate-600 text-2xs font-mono" dir="ltr">
                                        تاريخ الاستحقاق: {{ $pAlert->due_date->format('Y-m-d') }}
                                    </span>
                                @endif
                            </div>

                            <div class="font-extrabold text-xs sm:text-sm text-slate-900 leading-snug">
                                @if($pAlert->employee)
                                    <a href="{{ route('employees.show', $pAlert->employee->employee_id) }}" class="hover:text-primary hover:underline">
                                        {{ $pAlert->title }}
                                    </a>
                                @else
                                    {{ $pAlert->title }}
                                @endif
                            </div>

                            @if($pAlert->summary)
                                <p class="text-xs text-slate-600 leading-relaxed">{{ $pAlert->summary }}</p>
                            @endif

                            @if($pAlert->handledBy || $pAlert->handled_at)
                                <div class="text-2xs text-slate-500 flex flex-wrap items-center gap-2 pt-0.5">
                                    <span>عولج بواسطة: <strong class="text-slate-700">{{ $pAlert->handledBy?->employee?->full_name_ar ?? $pAlert->handledBy?->username ?? 'مستخدم' }}</strong></span>
                                    @if($pAlert->handled_at)
                                        <span>•</span>
                                        <span class="font-mono" dir="ltr">{{ $pAlert->handled_at->format('Y-m-d H:i') }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0">
                            @if($pAlert->status !== 'in_progress')
                                <form method="POST" action="{{ route('alerts.status.update', $pAlert->alert_id) }}" class="inline m-0" data-live-form="alerts" data-live-refresh-target="#alerts-live-workspace">
                                    @csrf
                                    <input type="hidden" name="status" value="in_progress">
                                    <x-button type="submit" variant="secondary" size="xs" class="px-2.5 text-amber-700 border-amber-200 hover:bg-amber-50">
                                        قيد المعالجة
                                    </x-button>
                                </form>
                            @endif

                            @if($pAlert->status !== 'resolved')
                                <form method="POST" action="{{ route('alerts.status.update', $pAlert->alert_id) }}" class="inline m-0" data-live-form="alerts" data-live-refresh-target="#alerts-live-workspace">
                                    @csrf
                                    <input type="hidden" name="status" value="resolved">
                                    <x-button type="submit" variant="primary-soft" size="xs" class="px-2.5 text-emerald-700 border-emerald-200 hover:bg-emerald-50">
                                        تمت المعالجة
                                    </x-button>
                                </form>
                            @endif

                            @if($pAlert->status !== 'dismissed')
                                <form method="POST" action="{{ route('alerts.status.update', $pAlert->alert_id) }}" class="inline m-0" data-live-form="alerts" data-live-refresh-target="#alerts-live-workspace">
                                    @csrf
                                    <input type="hidden" name="status" value="dismissed">
                                    <x-button type="submit" variant="secondary" size="xs" class="px-2.5 text-slate-600 hover:bg-slate-100">
                                        تجاهل
                                    </x-button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="py-8 px-4 text-center text-xs text-slate-500">
                        لا توجد تنبيهات دورية محفوظة مطابقة لخيارات التصفية الحالية.
                    </div>
                @endforelse
            </div>

            @if($persistedAlerts->hasPages())
                <div class="px-4 py-2.5 border-t border-slate-200 bg-slate-50/50">
                    {{ $persistedAlerts->links() }}
                </div>
            @endif
        </div>
    @endif

    {{-- شريط التصفية حسب التصنيف والبحث للتنبيهات التشغيلية الفورية --}}
    <div class="bg-white border border-slate-200 rounded-lg p-2.5 px-3 flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 shrink-0">
        <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-0.5 lg:pb-0">
            @foreach($categoryLabels as $catKey => $catMeta)
                @php
                    $catCount = $catKey === 'all' ? $totalActiveCount : (int) ($categoryCounts[$catKey] ?? 0);
                    $isCatActive = $selectedCategory === $catKey;
                @endphp
                @if($catKey === 'all' || $catCount > 0 || $isCatActive)
                    <a href="{{ route('alerts.index', ['category' => $catKey, 'severity' => $selectedSeverity, 'search' => $searchQuery]) }}"
                       class="px-2.5 py-1 rounded-md text-xs font-bold inline-flex items-center gap-1.5 whitespace-nowrap shrink-0 transition {{ $isCatActive ? 'bg-primary text-white' : 'bg-slate-50 text-slate-700 border border-slate-200 hover:bg-slate-100' }}">
                        <i class="fa-solid {{ $catMeta['icon'] }} text-compact {{ $isCatActive ? 'text-gold' : 'text-slate-400' }}"></i>
                        <span>{{ $catMeta['label'] }}</span>
                        <span class="font-mono text-2xs px-1.5 py-0.2 rounded {{ $isCatActive ? 'bg-white/20 text-white' : 'bg-slate-200/70 text-slate-700' }}">{{ $catCount }}</span>
                    </a>
                @endif
            @endforeach
        </div>
    </div>

    {{-- قائمة الإشعارات النظيفة --}}
    <div class="bg-white border border-slate-200 rounded-lg divide-y divide-slate-200 overflow-hidden">
        @forelse($alerts as $alert)
            @php
                $sev = $severityMeta[$alert['severity'] ?? 'info'] ?? $severityMeta['info'];
                $cat = $categoryLabels[$alert['category'] ?? ''] ?? ['label' => 'تنبيه', 'icon' => 'fa-bell'];
            @endphp
            <div class="p-3.5 sm:px-4 hover:bg-slate-50/70 transition flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0 flex-1">
                    <span class="w-2.5 h-2.5 rounded-full {{ $sev['dot'] }} mt-1.5 shrink-0"></span>
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded border text-2xs font-bold {{ $sev['badge'] }}">
                                {{ $sev['label'] }}
                            </span>
                            <span class="px-2 py-0.5 rounded border border-slate-200 bg-slate-50 text-slate-700 text-2xs font-semibold inline-flex items-center gap-1">
                                <i class="fa-solid {{ $cat['icon'] }} text-primary text-micro-plus"></i>
                                <span>{{ $cat['label'] }}</span>
                            </span>
                        </div>

                        <a href="{{ $alert['url'] ?? '#' }}" class="block font-extrabold text-xs sm:text-sm text-slate-900 hover:text-primary hover:underline leading-snug">
                            {{ $alert['title'] ?? '' }}
                        </a>

                        @if(!empty($alert['summary']))
                            <p class="text-xs text-slate-600 leading-relaxed">{{ $alert['summary'] }}</p>
                        @endif
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                    @if(!empty($alert['url']) && $alert['url'] !== '#')
                        <x-button :href="$alert['url']" variant="primary-soft" size="sm" class="px-3" icon="fa-solid fa-arrow-up-right-from-square text-2xs">
                            فتح
                        </x-button>
                    @endif

                    <form method="POST" action="{{ route('alerts.dismiss') }}" class="inline m-0" data-live-form="alerts" data-live-refresh-target="#alerts-live-workspace">
                        @csrf
                        <input type="hidden" name="alert_key" value="{{ $alert['alert_key'] ?? '' }}">
                        <x-button type="submit" variant="secondary" size="sm" class="px-3 text-slate-600 hover:bg-slate-100 font-semibold" icon="fa-regular fa-eye-slash text-2xs">
                            تجاهل
                        </x-button>
                    </form>
                </div>
            </div>
        @empty
            <div class="py-12 px-4 text-center space-y-3">
                <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center mx-auto">
                    <i class="fa-regular fa-circle-check text-xl"></i>
                </div>
                <div class="space-y-1">
                    <p class="text-sm font-bold text-slate-800">لا توجد إشعارات مطابقة حالياً</p>
                    <p class="text-xs text-slate-500">جميع التنبيهات ضمن نطاق صلاحياتك مقروءة أو خالية من الملاحظات.</p>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                    @if($selectedCategory !== 'all' || $selectedSeverity !== 'all' || $searchQuery !== '')
                        <a href="{{ route('alerts.index') }}" class="px-3 py-1.5 rounded-md bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                            عرض جميع الإشعارات
                        </a>
                    @endif
                    @if($dismissedCount > 0)
                        <form method="POST" action="{{ route('alerts.reset') }}" class="inline m-0" data-live-form="alerts" data-live-refresh-target="#alerts-live-workspace">
                            @csrf
                            <x-button type="submit" variant="primary" size="sm" class="px-3">
                                استعادة الإشعارات المخفية ({{ $dismissedCount }})
                            </x-button>
                        </form>
                    @endif
                </div>
            </div>
        @endforelse
    </div>
