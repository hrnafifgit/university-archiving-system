    {{-- شريط موجز: الجدولة التلقائية + بصمة المفتاح --}}
    <div class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5 text-compact text-slate-600 flex flex-wrap items-center justify-between gap-2 shrink-0">
        <span class="inline-flex items-center gap-1.5 font-semibold whitespace-nowrap">
            <i class="fa-regular fa-clock text-primary"></i>
            <span>نسخ يومي تلقائي:</span>
            <strong class="font-mono text-slate-800" dir="ltr">{{ config('services.backup.daily_at', '00:00') }}</strong>
            <span class="text-slate-400">({{ max(1, (int) config('services.backup.keep_count', 30)) }} نسخة محفوظة)</span>
        </span>
        @if(!empty($keyFingerprint))
            <span class="inline-flex items-center gap-1.5 font-mono text-2xs text-slate-500 whitespace-nowrap" title="بصمة مفتاح التشفير APP_KEY — احفظ ملف .uas-key منفصلاً للنقل لخادم جديد">
                <i class="fa-solid fa-key text-amber-600"></i>
                <strong class="text-slate-700" dir="ltr">{{ $keyFingerprint }}</strong>
            </span>
        @endif
    </div>

    {{-- فحص سلامة الأرشيف (صف مدمج بدون حشو) --}}
    @php
        $issuesCount = (int) ($integrityReport['issues_count'] ?? 0);
        $realIssuesCount = (int) ($integrityReport['real_issues_count'] ?? $issuesCount);
        $healthyCount = (int) ($integrityReport['healthy_count'] ?? 0);
        $realMissingCount = (int) ($integrityReport['real_missing_count'] ?? ($integrityReport['missing_count'] ?? 0));
        $seededMissingCount = (int) ($integrityReport['seeded_missing_count'] ?? 0);
        $mismatchCount = (int) ($integrityReport['mismatch_count'] ?? 0);
        $missingList = $integrityReport['missing_files'] ?? [];
        $mismatchList = $integrityReport['checksum_mismatches'] ?? [];
        $realMissingItems = array_values(array_filter($missingList, fn ($m) => empty($m['is_seeded'])));
    @endphp
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs px-3 py-2 shrink-0 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <i class="fa-solid fa-shield-halved text-primary shrink-0"></i>
                <span class="font-extrabold text-slate-800 whitespace-nowrap">سلامة الأرشيف</span>
                @if(!empty($integrityReport))
                    <span class="px-2 py-0.5 rounded-full text-2xs font-bold border whitespace-nowrap {{ $realIssuesCount === 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($mismatchCount > 0 ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-800 border-amber-200') }}">
                        {{ $realIssuesCount === 0 ? 'سليم' : $realIssuesCount . ' ملاحظة' }}
                    </span>
                    <span class="text-compact text-slate-500 whitespace-nowrap">
                        <strong class="font-mono text-primary">{{ number_format($healthyCount) }}</strong> سليم
                        · <strong class="font-mono {{ $realMissingCount > 0 ? 'text-amber-700' : 'text-slate-600' }}">{{ number_format($realMissingCount) }}</strong> مفقود
                        · <strong class="font-mono {{ $mismatchCount > 0 ? 'text-rose-700' : 'text-slate-600' }}">{{ number_format($mismatchCount) }}</strong> متغير
                        @if($seededMissingCount > 0)
                            · <span class="text-slate-400" title="سجلات بذور تجريبية (seeded/) لا تملك ملفات فعلية">{{ number_format($seededMissingCount) }} تجريبي</span>
                        @endif
                    </span>
                @else
                    <span class="text-slate-400 text-compact">لم يُشغّل الفحص بعد</span>
                @endif
            </div>
            @if(!empty($integrityReport['checked_at']))
                <span class="text-2xs font-mono text-slate-400 whitespace-nowrap" dir="ltr">
                    {{ \Carbon\Carbon::parse($integrityReport['checked_at'])->format('Y-m-d H:i') }}
                </span>
            @endif
        </div>

        @if($realIssuesCount > 0)
            <details class="mt-2 group">
                <summary class="inline-flex items-center gap-1.5 text-compact font-bold text-amber-800 cursor-pointer select-none hover:underline">
                    <i class="fa-solid fa-chevron-left text-2xs transition-transform group-open:-rotate-90"></i>
                    <span>عرض الملفات المتأثرة ({{ number_format($realIssuesCount) }})</span>
                </summary>
                <div class="mt-2 bg-white border border-slate-200 rounded-md overflow-auto max-h-48">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact sticky top-0">
                            <tr>
                                <th class="p-2 w-24">الحالة</th>
                                <th class="p-2">الوثيقة</th>
                                <th class="p-2 hidden sm:table-cell">الكادر</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($mismatchList as $bad)
                                <tr class="bg-rose-50/40">
                                    <td class="p-2 font-bold text-rose-800 whitespace-nowrap">متغير</td>
                                    <td class="p-2 font-semibold text-slate-900">{{ $bad['document_title'] }}</td>
                                    <td class="p-2 text-slate-600 hidden sm:table-cell">{{ $bad['employee_name'] }}</td>
                                </tr>
                            @endforeach
                            @foreach($realMissingItems as $miss)
                                <tr class="bg-amber-50/30">
                                    <td class="p-2 font-bold text-amber-800 whitespace-nowrap">مفقود</td>
                                    <td class="p-2 font-semibold text-slate-900">{{ $miss['document_title'] }}</td>
                                    <td class="p-2 text-slate-600 hidden sm:table-cell">{{ $miss['employee_name'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </div>

    {{-- حزم النسخ الاحتياطي (جدول نظيف بسطر واحد لكل صف) --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs md:overflow-hidden md:flex-1 flex flex-col md:min-h-[220px]">
        <div class="bg-slate-50 border-b border-slate-200 px-3 py-2 flex items-center justify-between text-xs shrink-0">
            <span class="font-bold text-slate-800">النسخ المحفوظة ({{ count($backups) }})</span>
        </div>

        <div class="md:hidden divide-y divide-slate-200">
            @forelse($backups as $idx => $bkp)
                @php
                    $sizeLabel = $bkp['size_bytes'] >= 1048576
                        ? number_format($bkp['size_bytes'] / 1048576, 2) . ' MB'
                        : number_format(max(1, $bkp['size_bytes'] / 1024), 1) . ' KB';
                    $isPgDump = ($bkp['db_dump_method'] ?? '') === 'pg_dump_sql';
                @endphp
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="font-mono font-bold text-primary break-all" dir="ltr">{{ $bkp['filename'] }}</div>
                        @if($idx === 0)
                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-2xs font-bold shrink-0">الأحدث</span>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-compact text-slate-600">
                        <span class="px-1.5 py-0.5 rounded border font-bold {{ $isPgDump ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                            {{ $isPgDump ? 'SQL' : 'JSON' }}
                        </span>
                        <span class="font-mono">{{ $sizeLabel }}</span>
                        @if(!empty($bkp['include_archives']))
                            <span>{{ $bkp['archived_files_count'] }} ملف</span>
                        @endif
                        @if(!empty($bkp['include_ai']))
                            <span>AI: {{ $bkp['ai_files_count'] ?? 0 }}</span>
                        @endif
                        <span class="font-mono text-slate-400" dir="ltr">{{ \Carbon\Carbon::parse($bkp['created_at'])->format('Y-m-d H:i') }}</span>
                    </div>
                    <div class="flex items-center gap-2 pt-1 border-t border-slate-100">
                        @if(\App\Models\AppUser::canCurrent('audit_logs.create'))
                            <form method="POST" action="{{ route('maintenance.backups.verify', $bkp['filename']) }}" data-live-form="maintenance" class="flex-1">
                                @csrf
                                <x-button type="submit" variant="success-soft" size="sm" class="w-full rounded text-compact" icon="fa-solid fa-check-double">
                                    تحقق
                                </x-button>
                            </form>
                        @endif
                        @if(\App\Models\AppUser::canCurrent('audit_logs.export'))
                            <x-button :href="route('maintenance.backups.download', $bkp['filename'])" onclick="return window.uasDownloadBackupToPath ? window.uasDownloadBackupToPath(event, this) : true" data-filename="{{ $bkp['filename'] }}" variant="secondary" size="sm" class="px-3 rounded text-compact" icon="fa-solid fa-download">
                                حفظ
                            </x-button>
                        @endif
                        @if(\App\Models\AppUser::canCurrent('audit_logs.delete'))
                            <x-delete-button :action="route('maintenance.backups.destroy', $bkp['filename'])" confirm="تأكيد حذف هذه النسخة؟" liveForm="maintenance" btnClass="px-2.5 py-1.5 rounded bg-rose-50 border border-rose-200 text-rose-600 text-compact cursor-pointer" />
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-6 text-center text-slate-400 text-xs">لا توجد نسخ محفوظة.</div>
            @endforelse
        </div>

        <div class="hidden md:block overflow-auto no-scrollbar flex-1">
            <table class="w-full min-w-[820px] text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact sticky top-0 z-10">
                    <tr>
                        <th class="p-2.5 w-10 text-center font-mono text-slate-400">#</th>
                        <th class="p-2.5">الملف</th>
                        <th class="p-2.5 text-center whitespace-nowrap">النوع</th>
                        <th class="p-2.5 text-center whitespace-nowrap">المحتوى</th>
                        <th class="p-2.5 text-center whitespace-nowrap">الحجم</th>
                        <th class="p-2.5 text-center whitespace-nowrap">SHA-256</th>
                        <th class="p-2.5 text-center whitespace-nowrap">التاريخ</th>
                        <th class="p-2.5 text-center w-36 whitespace-nowrap">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($backups as $idx => $bkp)
                        @php
                            $sizeLabel = $bkp['size_bytes'] >= 1048576
                                ? number_format($bkp['size_bytes'] / 1048576, 2) . ' MB'
                                : number_format(max(1, $bkp['size_bytes'] / 1024), 1) . ' KB';
                            $isPgDump = ($bkp['db_dump_method'] ?? '') === 'pg_dump_sql';
                            $isComplete = !empty($bkp['is_complete']);
                            $contentParts = [];
                            if (!empty($bkp['include_archives'])) {
                                $contentParts[] = $bkp['archived_files_count'] . ' ملف';
                            }
                            if (!empty($bkp['include_ai'])) {
                                $contentParts[] = 'AI: ' . ($bkp['ai_files_count'] ?? 0);
                            }
                            $contentLabel = $contentParts !== [] ? implode(' · ', $contentParts) : 'قاعدة بيانات فقط';
                            $shaTooltip = trim(($bkp['sha256'] ?? '') . (!empty($bkp['key_fingerprint']) ? ' | key: ' . $bkp['key_fingerprint'] : ''));
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="p-2.5 text-center font-mono text-slate-400">{{ $idx + 1 }}</td>
                            <td class="p-2.5 font-mono font-bold text-primary whitespace-nowrap">
                                <span dir="ltr">{{ $bkp['filename'] }}</span>
                                @if($idx === 0)
                                    <span class="mr-1.5 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-sans text-2xs font-bold">الأحدث</span>
                                @endif
                                @if(!empty($bkp['warnings']))
                                    <i class="fa-solid fa-triangle-exclamation text-amber-600 mr-1" title="{{ implode(' | ', $bkp['warnings']) }}"></i>
                                @endif
                            </td>
                            <td class="p-2.5 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded border text-compact font-bold {{ $isPgDump ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                    {{ $isPgDump ? ($isComplete ? 'كاملة' : 'SQL') : 'ناقصة (JSON)' }}
                                </span>
                            </td>
                            <td class="p-2.5 text-center text-compact text-slate-600 font-medium whitespace-nowrap">
                                {{ $contentLabel }}
                            </td>
                            <td class="p-2.5 text-center font-mono text-slate-700 whitespace-nowrap" dir="ltr">{{ $sizeLabel }}</td>
                            <td class="p-2.5 text-center font-mono text-compact text-slate-500 whitespace-nowrap">
                                <div class="inline-flex items-center gap-1" title="{{ $shaTooltip }}">
                                    <span dir="ltr">{{ substr((string) ($bkp['sha256'] ?? ''), 0, 10) }}…</span>
                                    @if(!empty($bkp['sha256']))
                                        <x-button type="button" variant="icon-ghost" size="inline" class="text-slate-400 px-1" onclick="copyBackupSha(this, @js((string) $bkp['sha256']))" title="نسخ SHA-256">
                                            <i class="fa-regular fa-copy"></i>
                                        </x-button>
                                    @endif
                                </div>
                            </td>
                            <td class="p-2.5 text-center font-mono text-slate-600 text-compact whitespace-nowrap" dir="ltr">
                                {{ \Carbon\Carbon::parse($bkp['created_at'])->format('Y-m-d H:i') }}
                            </td>
                            <td class="p-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if(\App\Models\AppUser::canCurrent('audit_logs.create'))
                                        <form method="POST" action="{{ route('maintenance.backups.verify', $bkp['filename']) }}" data-live-form="maintenance" class="inline">
                                            @csrf
                                            <x-button type="submit" variant="success-soft" size="xs" class="rounded" icon="fa-solid fa-check-double">
                                                تحقق
                                            </x-button>
                                        </form>
                                    @endif
                                    @if(\App\Models\AppUser::canCurrent('audit_logs.export'))
                                        <x-button :href="route('maintenance.backups.download', $bkp['filename'])" onclick="return window.uasDownloadBackupToPath ? window.uasDownloadBackupToPath(event, this) : true" data-filename="{{ $bkp['filename'] }}" variant="secondary" size="xs" class="rounded hover:text-primary" title="حفظ إلى مسار محدد على جهازك" icon="fa-solid fa-download" />
                                    @endif
                                    @if(\App\Models\AppUser::canCurrent('audit_logs.delete'))
                                        <x-delete-button :action="route('maintenance.backups.destroy', $bkp['filename'])" confirm="تأكيد حذف هذه النسخة؟" liveForm="maintenance" btnClass="px-2 py-1 rounded bg-white border border-slate-300 text-slate-400 hover:text-rose-600 hover:border-rose-200 text-compact cursor-pointer transition" />
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-6 text-center text-slate-400 text-xs">لا توجد نسخ محفوظة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
