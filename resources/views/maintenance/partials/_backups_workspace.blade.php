    {{-- فحص سلامة الأرشيف (ملخص مبسط) --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-3 sm:p-3.5 shrink-0">
        @php
            $issuesCount = (int) ($integrityReport['issues_count'] ?? 0);
            $totalVersions = (int) ($integrityReport['total_versions'] ?? 0);
            $healthyCount = (int) ($integrityReport['healthy_count'] ?? 0);
            $missingCount = (int) ($integrityReport['missing_count'] ?? 0);
            $mismatchCount = (int) ($integrityReport['mismatch_count'] ?? 0);
            $missingList = $integrityReport['missing_files'] ?? [];
            $mismatchList = $integrityReport['checksum_mismatches'] ?? [];
            $detailsCap = 50;
        @endphp

        <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
            <div class="flex items-center gap-2 min-w-0">
                <i class="fa-solid fa-shield-halved text-primary shrink-0"></i>
                <span class="text-xs sm:text-sm font-extrabold text-slate-800">سلامة ملفات الأرشيف</span>
                @if(!empty($integrityReport))
                    <span class="px-2 py-0.5 rounded-full text-2xs sm:text-compact font-bold border {{ $issuesCount === 0 ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : ($mismatchCount > 0 ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-amber-50 text-amber-800 border-amber-200') }}">
                        {{ $issuesCount === 0 ? 'جميع الملفات سليمة' : 'تحتاج مراجعة (' . number_format($issuesCount) . ')' }}
                    </span>
                @endif
            </div>
            @if(!empty($integrityReport['checked_at']))
                <span class="text-2xs sm:text-compact text-slate-500">
                    آخر فحص:
                    <span class="font-mono" dir="ltr">{{ \Carbon\Carbon::parse($integrityReport['checked_at'])->format('Y-m-d H:i') }}</span>
                </span>
            @endif
        </div>

        @if(!empty($integrityReport))
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                <div class="bg-slate-50/70 border border-slate-200 rounded-lg p-2 px-3">
                    <div class="text-slate-500 text-2xs sm:text-compact">إجمالي الملفات</div>
                    <div class="font-mono font-black text-sm sm:text-base text-slate-900">{{ number_format($totalVersions) }}</div>
                </div>
                <div class="bg-slate-50/70 border border-slate-200 rounded-lg p-2 px-3">
                    <div class="text-slate-500 text-2xs sm:text-compact flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-primary inline-block"></span> سليمة
                    </div>
                    <div class="font-mono font-black text-sm sm:text-base text-primary">{{ number_format($healthyCount) }}</div>
                </div>
                <div class="bg-slate-50/70 border border-slate-200 rounded-lg p-2 px-3">
                    <div class="text-slate-500 text-2xs sm:text-compact flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full {{ $missingCount > 0 ? 'bg-amber-500' : 'bg-slate-300' }} inline-block"></span> غير موجودة
                    </div>
                    <div class="font-mono font-black text-sm sm:text-base {{ $missingCount > 0 ? 'text-amber-700' : 'text-slate-400' }}">{{ number_format($missingCount) }}</div>
                </div>
                <div class="bg-slate-50/70 border border-slate-200 rounded-lg p-2 px-3" title="ملفات تغيّرت عن بصمتها الأصلية (SHA-256)">
                    <div class="text-slate-500 text-2xs sm:text-compact flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full {{ $mismatchCount > 0 ? 'bg-rose-500' : 'bg-slate-300' }} inline-block"></span> ملفات متغيرة
                    </div>
                    <div class="font-mono font-black text-sm sm:text-base {{ $mismatchCount > 0 ? 'text-rose-700' : 'text-slate-400' }}">{{ number_format($mismatchCount) }}</div>
                </div>
            </div>

            @if($issuesCount === 0)
                <p class="mt-2.5 text-xs text-emerald-700 font-semibold">
                    <i class="fa-solid fa-circle-check ml-1"></i>
                    كافة ملفات الأرشيف موجودة ولم يطرأ عليها أي تغيير.
                </p>
            @else
                @php
                    $summaryParts = [];
                    if ($missingCount > 0) {
                        $summaryParts[] = number_format($missingCount) . ' ملف غير موجود في التخزين';
                    }
                    if ($mismatchCount > 0) {
                        $summaryParts[] = number_format($mismatchCount) . ' ملف متغير عن بصمته الأصلية';
                    }
                    $displayMissing = array_slice($missingList, 0, $detailsCap);
                    $remainingForMismatch = max(0, $detailsCap - count($displayMissing));
                    $displayMismatch = array_slice($mismatchList, 0, $remainingForMismatch);
                    $shownCount = count($displayMissing) + count($displayMismatch);
                @endphp
                <div class="mt-2.5 rounded-lg border {{ $mismatchCount > 0 ? 'border-rose-200 bg-rose-50/50 text-rose-900' : 'border-amber-200 bg-amber-50/50 text-amber-900' }} px-3 py-2 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold">
                            <i class="fa-solid {{ $mismatchCount > 0 ? 'fa-triangle-exclamation text-rose-600' : 'fa-circle-info text-amber-600' }} ml-1"></i>
                            تم رصد {{ implode(' و ', $summaryParts) }}.
                        </span>
                    </div>

                    <details class="mt-2 group">
                        <summary class="inline-flex items-center gap-1.5 text-compact font-bold cursor-pointer select-none hover:underline">
                            <i class="fa-solid fa-chevron-left text-2xs transition-transform group-open:-rotate-90"></i>
                            <span>عرض التفاصيل عند الحاجة ({{ number_format($issuesCount) }})</span>
                        </summary>

                        <div class="mt-2 bg-white border border-slate-200 rounded-md overflow-hidden">
                            <div class="overflow-auto max-h-56">
                                <table class="w-full text-right text-xs border-collapse">
                                    <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact sticky top-0">
                                        <tr>
                                            <th class="p-2 w-28">الحالة</th>
                                            <th class="p-2">الوثيقة</th>
                                            <th class="p-2 hidden sm:table-cell">الكادر</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach($displayMismatch as $bad)
                                            <tr class="bg-rose-50/40">
                                                <td class="p-2 font-bold text-rose-800 whitespace-nowrap">ملف متغير</td>
                                                <td class="p-2 font-semibold text-slate-900">{{ $bad['document_title'] }}</td>
                                                <td class="p-2 text-slate-600 hidden sm:table-cell">{{ $bad['employee_name'] }}</td>
                                            </tr>
                                        @endforeach
                                        @foreach($displayMissing as $miss)
                                            <tr class="bg-amber-50/30">
                                                <td class="p-2 font-bold text-amber-800 whitespace-nowrap">غير موجود</td>
                                                <td class="p-2 font-semibold text-slate-900">{{ $miss['document_title'] }}</td>
                                                <td class="p-2 text-slate-600 hidden sm:table-cell">{{ $miss['employee_name'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @if($issuesCount > $shownCount)
                                <div class="px-3 py-1.5 bg-slate-50 border-t border-slate-200 text-2xs text-slate-600">
                                    يُعرض أول {{ number_format($shownCount) }} ملاحظة فقط من أصل {{ number_format($issuesCount) }} لتسهيل القراءة وتسريع الصفحة.
                                </div>
                            @endif
                        </div>
                    </details>
                </div>
            @endif
        @else
            <div class="text-xs text-slate-500">لم يتم تشغيل فحص سلامة الملفات بعد.</div>
        @endif
    </div>

    {{-- حزم النسخ الاحتياطي --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs md:overflow-hidden md:flex-1 flex flex-col md:min-h-[220px]">
        <div class="uas-card-head border-b border-slate-200 px-3 py-2 flex items-center justify-between text-xs shrink-0">
            <span class="font-bold text-slate-800">النسخ المحفوظة ({{ count($backups) }})</span>
        </div>

        <div class="md:hidden divide-y divide-slate-200">
            @forelse($backups as $idx => $bkp)
                @php
                    $sizeLabel = $bkp['size_bytes'] >= 1048576
                        ? number_format($bkp['size_bytes'] / 1048576, 2) . ' MB'
                        : number_format(max(1, $bkp['size_bytes'] / 1024), 1) . ' KB';
                @endphp
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="font-mono font-bold text-primary break-all" dir="ltr">{{ $bkp['filename'] }}</div>
                        @if($idx === 0)
                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-2xs font-bold shrink-0">الأحدث</span>
                        @endif
                    </div>
                    <div class="grid grid-cols-2 gap-1.5 text-compact bg-slate-50 rounded p-2">
                        <div><span class="text-slate-400">الطريقة:</span> <strong class="font-mono">{{ $bkp['db_dump_method'] }}</strong></div>
                        <div><span class="text-slate-400">الأرشيف:</span> <strong class="font-mono">{{ !empty($bkp['include_archives']) ? $bkp['archived_files_count'] . ' ملف' : 'قاعدة بيانات' }}</strong></div>
                        <div><span class="text-slate-400">الحجم:</span> <strong class="font-mono" dir="ltr">{{ $sizeLabel }}</strong></div>
                        <div><span class="text-slate-400">التاريخ:</span> <strong class="font-mono" dir="ltr">{{ \Carbon\Carbon::parse($bkp['created_at'])->format('Y-m-d H:i') }}</strong></div>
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
                            <x-button :href="route('maintenance.backups.download', $bkp['filename'])" variant="secondary" size="sm" class="px-3 rounded text-compact" icon="fa-solid fa-download">
                                تنزيل
                            </x-button>
                        @endif
                        @if(\App\Models\AppUser::canCurrent('audit_logs.delete'))
                            <x-delete-button :action="route('maintenance.backups.destroy', $bkp['filename'])" confirm="تأكيد حذف هذه النسخة الاحتياطية؟" liveForm="maintenance" btnClass="px-2.5 py-1.5 rounded bg-rose-50 border border-rose-200 text-rose-600 text-compact cursor-pointer" />
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-6 text-center text-slate-400 text-xs">لا توجد نسخ احتياطية محفوظة.</div>
            @endforelse
        </div>

        <div class="hidden md:block overflow-auto no-scrollbar flex-1">
            <table class="w-full min-w-[780px] text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact sticky top-0 z-10">
                    <tr>
                        <th class="p-2.5 w-10 text-center font-mono text-slate-400">#</th>
                        <th class="p-2.5">الملف</th>
                        <th class="p-2.5 text-center">الطريقة</th>
                        <th class="p-2.5 text-center">الأرشيف</th>
                        <th class="p-2.5 text-center">الحجم</th>
                        <th class="p-2.5">SHA-256</th>
                        <th class="p-2.5 text-center">التاريخ</th>
                        <th class="p-2.5 text-center w-36">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($backups as $idx => $bkp)
                        @php
                            $sizeLabel = $bkp['size_bytes'] >= 1048576
                                ? number_format($bkp['size_bytes'] / 1048576, 2) . ' MB'
                                : number_format(max(1, $bkp['size_bytes'] / 1024), 1) . ' KB';
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="p-2.5 text-center font-mono text-slate-400">{{ $idx + 1 }}</td>
                            <td class="p-2.5 font-mono font-bold text-primary">
                                <span dir="ltr">{{ $bkp['filename'] }}</span>
                                @if($idx === 0)
                                    <span class="mr-1 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-sans text-2xs font-bold">الأحدث</span>
                                @endif
                            </td>
                            <td class="p-2.5 text-center">
                                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-compact">{{ $bkp['db_dump_method'] }}</span>
                            </td>
                            <td class="p-2.5 text-center font-mono">
                                {{ !empty($bkp['include_archives']) ? $bkp['archived_files_count'] . ' ملف' : 'قاعدة بيانات' }}
                            </td>
                            <td class="p-2.5 text-center font-mono text-slate-700" dir="ltr">{{ $sizeLabel }}</td>
                            <td class="p-2.5 font-mono text-compact text-slate-500">
                                <div class="inline-flex items-center gap-1.5">
                                    <span dir="ltr" title="{{ $bkp['sha256'] }}">{{ substr((string) $bkp['sha256'], 0, 16) }}...</span>
                                    @if(!empty($bkp['sha256']))
                                        <x-button type="button" variant="icon-ghost" size="inline" class="text-slate-400 px-1" onclick="copyBackupSha(this, @js((string) $bkp['sha256']))" title="نسخ">
                                            <i class="fa-regular fa-copy"></i>
                                        </x-button>
                                    @endif
                                </div>
                            </td>
                            <td class="p-2.5 text-center font-mono text-slate-600 text-compact" dir="ltr">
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
                                        <x-button :href="route('maintenance.backups.download', $bkp['filename'])" variant="secondary" size="xs" class="rounded hover:text-primary" title="تنزيل" icon="fa-solid fa-download" />
                                    @endif
                                    @if(\App\Models\AppUser::canCurrent('audit_logs.delete'))
                                        <x-delete-button :action="route('maintenance.backups.destroy', $bkp['filename'])" confirm="تأكيد حذف هذه النسخة الاحتياطية؟" liveForm="maintenance" btnClass="px-2 py-1 rounded bg-white border border-slate-300 text-slate-400 hover:text-rose-600 hover:border-rose-200 text-compact cursor-pointer transition" />
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-6 text-center text-slate-400 text-xs">لا توجد نسخ احتياطية محفوظة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
