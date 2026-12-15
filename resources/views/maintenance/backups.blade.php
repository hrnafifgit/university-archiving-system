@extends('layouts.app')

@section('title', 'جامعة إب - النسخ الاحتياطي وسلامة الأرشيف')

@section('subnav_actions')
    <x-subnav-toolbar :crud="false">
        <x-slot:actions>
            <span class="sr-only">النسخ الاحتياطي وسلامة الأرشيف</span>
            @if(\App\Models\AppUser::canCurrent('audit_logs.create'))
                <form method="POST" action="{{ route('maintenance.archive.verify') }}" class="inline m-0 shrink-0">
                    @csrf
                    <x-subnav-action type="submit" icon="fa-solid fa-fingerprint text-primary" label="فحص" title="فحص السلامة" />
                </form>

                <form method="POST" action="{{ route('maintenance.backups.store') }}" class="m-0 inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-lg pr-2 pl-0.5 py-0.5 max-w-full">
                    @csrf
                    <label class="inline-flex items-center gap-1 font-bold text-slate-700 cursor-pointer whitespace-nowrap text-compact">
                        <input type="checkbox" name="include_archives" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary">
                        <span>الأرشيف</span>
                    </label>
                    <x-subnav-action type="submit" variant="primary" icon="fa-solid fa-cloud-arrow-down" label="نسخ" title="نسخ احتياطي" />
                </form>
            @endif
        </x-slot:actions>
    </x-subnav-toolbar>
@endsection

@section('content')
<div class="flex-1 flex flex-col gap-2 min-h-0 overflow-y-auto no-scrollbar pb-2 lg:pb-4">

    {{-- فحص سلامة الأرشيف --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-2.5 sm:p-3 shrink-0">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                <i class="fa-solid fa-shield-halved text-primary"></i>
                <span>فحص بصمات SHA-256</span>
            </span>
            <div class="flex items-center gap-1.5">
                @if(!empty($integrityReport))
                    <span class="px-2 py-0.5 rounded text-2xs sm:text-compact font-bold {{ ($integrityReport['issues_count'] ?? 0) === 0 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200 font-mono' }}">
                        {{ ($integrityReport['issues_count'] ?? 0) === 0 ? 'سليم' : $integrityReport['issues_count'] . ' ملاحظة' }}
                    </span>
                @endif
                @if(!empty($integrityReport['checked_at']))
                    <span class="text-2xs sm:text-compact font-mono text-slate-500" dir="ltr">
                        {{ \Carbon\Carbon::parse($integrityReport['checked_at'])->format('Y-m-d H:i') }}
                    </span>
                @endif
            </div>
        </div>

        @if(!empty($integrityReport))
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5 sm:gap-2 text-xs">
                <div class="bg-slate-50/60 border border-slate-200 rounded-md p-2 px-2.5">
                    <div class="text-slate-500 text-2xs sm:text-compact">الإصدارات</div>
                    <div class="font-mono font-black text-sm sm:text-base text-slate-900">{{ number_format($integrityReport['total_versions']) }}</div>
                </div>
                <div class="bg-slate-50/60 border border-slate-200 rounded-md p-2 px-2.5">
                    <div class="text-slate-500 text-2xs sm:text-compact flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-primary inline-block"></span> سليمة
                    </div>
                    <div class="font-mono font-black text-sm sm:text-base text-primary">{{ number_format($integrityReport['healthy_count']) }}</div>
                </div>
                <div class="bg-slate-50/60 border border-slate-200 rounded-md p-2 px-2.5">
                    <div class="text-slate-500 text-2xs sm:text-compact flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full {{ ($integrityReport['missing_count'] ?? 0) > 0 ? 'bg-amber-500' : 'bg-slate-300' }} inline-block"></span> مفقودة
                    </div>
                    <div class="font-mono font-black text-sm sm:text-base {{ ($integrityReport['missing_count'] ?? 0) > 0 ? 'text-amber-700' : 'text-slate-400' }}">{{ number_format($integrityReport['missing_count']) }}</div>
                </div>
                <div class="bg-slate-50/60 border border-slate-200 rounded-md p-2 px-2.5">
                    <div class="text-slate-500 text-2xs sm:text-compact flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full {{ ($integrityReport['mismatch_count'] ?? 0) > 0 ? 'bg-rose-500' : 'bg-slate-300' }} inline-block"></span> تضارب SHA-256
                    </div>
                    <div class="font-mono font-black text-sm sm:text-base {{ ($integrityReport['mismatch_count'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-400' }}">{{ number_format($integrityReport['mismatch_count']) }}</div>
                </div>
            </div>

            @if(($integrityReport['issues_count'] ?? 0) > 0)
                <div class="md:hidden space-y-2 mt-2">
                    @foreach($integrityReport['missing_files'] ?? [] as $miss)
                        <div class="border border-amber-200 bg-amber-50/40 rounded p-2 text-xs space-y-0.5">
                            <div class="font-bold text-amber-800">مفقود: {{ $miss['document_title'] }}</div>
                            <div class="text-compact text-slate-700">{{ $miss['employee_name'] }}</div>
                            <div class="font-mono text-2xs-plus text-slate-500 break-all" dir="ltr">{{ $miss['storage_key'] ?? $miss['file_name'] }}</div>
                        </div>
                    @endforeach
                    @foreach($integrityReport['checksum_mismatches'] ?? [] as $bad)
                        <div class="border border-rose-200 bg-rose-50/40 rounded p-2 text-xs space-y-0.5">
                            <div class="font-bold text-rose-800">تضارب: {{ $bad['document_title'] }}</div>
                            <div class="text-compact text-slate-700">{{ $bad['employee_name'] }}</div>
                            <div class="font-mono text-2xs-plus text-rose-700 break-all" dir="ltr">{{ $bad['file_name'] }}</div>
                        </div>
                    @endforeach
                </div>

                <div class="hidden md:block overflow-x-auto border border-slate-200 rounded mt-2 max-h-48">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-compact sticky top-0">
                            <tr>
                                <th class="p-2 w-32">الحالة</th>
                                <th class="p-2">الوثيقة</th>
                                <th class="p-2">الكادر</th>
                                <th class="p-2">الملف</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($integrityReport['missing_files'] ?? [] as $miss)
                                <tr class="bg-amber-50/30">
                                    <td class="p-2 font-bold text-amber-800">ملف مفقود</td>
                                    <td class="p-2 font-bold text-slate-900">{{ $miss['document_title'] }}</td>
                                    <td class="p-2 text-slate-700">{{ $miss['employee_name'] }}</td>
                                    <td class="p-2 font-mono text-compact text-slate-600 text-left" dir="ltr">{{ $miss['storage_key'] ?? $miss['file_name'] }}</td>
                                </tr>
                            @endforeach
                            @foreach($integrityReport['checksum_mismatches'] ?? [] as $bad)
                                <tr class="bg-rose-50/40">
                                    <td class="p-2 font-bold text-rose-800">تضارب SHA-256</td>
                                    <td class="p-2 font-bold text-slate-900">{{ $bad['document_title'] }}</td>
                                    <td class="p-2 text-slate-700">{{ $bad['employee_name'] }}</td>
                                    <td class="p-2 font-mono text-compact text-rose-700 text-left" dir="ltr">{{ $bad['file_name'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @else
            <div class="text-xs text-slate-500">لم يتم تشغيل الفحص بعد.</div>
        @endif
    </div>

    {{-- حزم النسخ الاحتياطي --}}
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
                            <form method="POST" action="{{ route('maintenance.backups.verify', $bkp['filename']) }}" class="flex-1">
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
                            <x-delete-button :action="route('maintenance.backups.destroy', $bkp['filename'])" confirm="تأكيد حذف هذه النسخة الاحتياطية؟" btnClass="px-2.5 py-1.5 rounded bg-rose-50 border border-rose-200 text-rose-600 text-compact cursor-pointer" />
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
                                        <form method="POST" action="{{ route('maintenance.backups.verify', $bkp['filename']) }}" class="inline">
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
                                        <x-delete-button :action="route('maintenance.backups.destroy', $bkp['filename'])" confirm="تأكيد حذف هذه النسخة الاحتياطية؟" btnClass="px-2 py-1 rounded bg-white border border-slate-300 text-slate-400 hover:text-rose-600 hover:border-rose-200 text-compact cursor-pointer transition" />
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

</div>
@endsection
