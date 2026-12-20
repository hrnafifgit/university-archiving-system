@extends('layouts.app')

@section('title', 'جامعة إب - استيراد الكوادر من ملفات Excel')

@section('content')
<div class="flex-1 flex flex-col gap-2.5 min-h-0 overflow-y-auto pb-3 lg:pb-4">

    {{-- شريط الإجراءات --}}
    <div class="bg-white border border-slate-200 p-2.5 px-3 rounded-lg shadow-xs flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-extrabold text-slate-800 flex items-center gap-2">
            <i class="fa-solid fa-file-import text-primary"></i>
            استيراد الكادر (Excel / CSV)
        </span>

        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
            <x-button :href="route('employees.import.template')" variant="success" size="sm" class="px-3" icon="fa-solid fa-download">
                تنزيل القالب
            </x-button>
            <x-button :href="route('employees.index')" variant="secondary" size="sm" class="px-3 hover:bg-slate-100">
                رجوع
            </x-button>
        </div>
    </div>

    {{-- نموذج رفع الملف للمعاينة --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-3">
        <form method="POST" action="{{ route('employees.import.preview') }}" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-4 gap-2.5 items-end text-xs">
            @csrf

            <div class="md:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">الملف <span class="text-rose-600">*</span></label>
                <input type="file" name="excel_file" required accept=".xlsx,.csv,.txt"
                       @class(['w-full bg-slate-50 border border-slate-300 rounded-md p-1 text-xs file:py-1 file:px-3 file:bg-primary file:text-white file:border-0 file:rounded file:font-bold', 'border-rose-500' => $errors->has('excel_file')])>
                @error('excel_file')<p class="text-2xs text-rose-600 mt-0.5">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">السجلات المطابقة</label>
                <select name="mode" class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 font-bold text-slate-700 focus:border-primary focus:outline-none">
                    <option value="skip_existing" @selected(old('mode', $preview['mode'] ?? 'skip_existing') === 'skip_existing')>تخطي الموجود</option>
                    <option value="update_existing" @selected(old('mode', $preview['mode'] ?? '') === 'update_existing')>تحديث الموجود</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">التصنيف الافتراضي</label>
                <select name="default_staff_type" class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 font-bold text-slate-700 focus:border-primary focus:outline-none">
                    <option value="">حسب الملف</option>
                    <option value="academic" @selected(old('default_staff_type') === 'academic')>أكاديمي</option>
                    <option value="administrative" @selected(old('default_staff_type') === 'administrative')>إداري</option>
                    <option value="hourly" @selected(old('default_staff_type') === 'hourly')>متعاقد</option>
                </select>
            </div>

            <div class="md:col-span-4 flex justify-end pt-2 border-t border-slate-100">
                <x-button type="submit" variant="primary" size="sm" class="w-full sm:w-auto justify-center px-4" icon="fa-solid fa-magnifying-glass-chart">
                    فحص ومعاينة
                </x-button>
            </div>
        </form>
    </div>

    {{-- نتائج المعاينة والاعتماد --}}
    @if(!empty($preview))
        @php
            $stats = $preview['stats'];
            $canCommit = ($stats['valid_create'] + $stats['valid_update']) > 0;
        @endphp

        <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-3 sm:p-4 space-y-3">
            <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center justify-between gap-2.5 border-b border-slate-200 pb-3">
                <div class="space-y-2 w-full sm:w-auto">
                    <div class="font-bold text-slate-800 text-xs">
                        نتيجة فحص: <span class="font-mono text-primary">{{ $uploadedFilename ?? 'Excel' }}</span>
                    </div>
                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-1.5 text-compact">
                        <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 font-bold text-slate-700 flex items-center justify-between gap-2"><span>الإجمالي</span><strong class="font-mono text-slate-900">{{ $stats['total'] }}</strong></span>
                        <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 font-bold text-slate-700 flex items-center justify-between gap-2"><span>إضافة جديدة</span><strong class="font-mono text-primary">{{ $stats['valid_create'] }}</strong></span>
                        <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 font-bold text-slate-700 flex items-center justify-between gap-2"><span>تحديث قائم</span><strong class="font-mono text-slate-900">{{ $stats['valid_update'] }}</strong></span>
                        <span class="px-2.5 py-1 rounded-md bg-slate-50 border border-slate-200 font-bold text-slate-700 flex items-center justify-between gap-2"><span>تخطي</span><strong class="font-mono text-slate-600">{{ $stats['skipped'] }}</strong></span>
                        <span class="col-span-2 sm:col-span-1 px-2.5 py-1 rounded-md {{ $stats['errors'] > 0 ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-slate-50 text-slate-700 border-slate-200' }} border font-bold flex items-center justify-between gap-2"><span>أخطاء</span><strong class="font-mono">{{ $stats['errors'] }}</strong></span>
                    </div>
                </div>

                @if($canCommit)
                    <form method="POST" action="{{ route('employees.import.commit') }}" data-confirm="تأكيد حفظ السجلات الصالحة في قاعدة البيانات؟" class="w-full sm:w-auto">
                        @csrf
                        <input type="hidden" name="import_token" value="{{ $preview['token'] }}">
                        <x-button type="submit" variant="success" size="md" class="w-full sm:w-auto justify-center px-5 py-2 text-xs rounded-md shadow-sm gap-2" icon="fa-solid fa-check-double text-emerald-200">
                            اعتماد وحفظ السجلات الصالحة ({{ $stats['valid_create'] + $stats['valid_update'] }})
                        </x-button>
                    </form>
                @else
                    <span class="text-xs font-bold text-rose-700 bg-rose-50 border border-rose-200 px-3 py-1.5 rounded w-full sm:w-auto text-center">
                        لا توجد سجلات صالحة للحفظ؛ يرجى تصحيح الأخطاء وإعادة الرفع.
                    </span>
                @endif
            </div>

            <!-- بطاقات المعاينة للهاتف -->
            <div class="md:hidden space-y-2.5">
                @foreach($preview['rows'] as $row)
                    @php
                        $p = $row['payload'];
                        $act = $row['action'];
                        $badge = match($act) {
                            'create' => ['bg-emerald-50 text-emerald-800 border-emerald-200', 'إضافة جديدة'],
                            'update' => ['bg-primary-surface text-primary-dark border-primary/20', 'تحديث'],
                            'skip' => ['bg-amber-50 text-amber-800 border-amber-200', 'تخطي'],
                            default => ['bg-rose-50 text-rose-800 border-rose-200', 'مرفوض'],
                        };
                    @endphp
                    <div class="border border-slate-200 rounded-lg p-2.5 bg-slate-50/40 text-xs space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-extrabold text-slate-900 truncate">{{ $p['full_name_ar'] ?: '—' }}</span>
                            <span class="px-2 py-0.5 rounded border text-2xs font-bold shrink-0 {{ $badge[0] }}">{{ $badge[1] }} (#{{ $row['line'] }})</span>
                        </div>
                        <div class="grid grid-cols-2 gap-1.5 text-compact text-slate-700">
                            <div><span class="text-slate-400">الرقم:</span> <strong class="font-mono">{{ $p['employee_number'] ?? 'تلقائي' }}</strong></div>
                            <div><span class="text-slate-400">التصنيف:</span> <strong>{{ !empty($p['subtypes']) ? implode(' + ', $p['subtypes']) : '—' }}</strong></div>
                            <div class="col-span-2"><span class="text-slate-400">الجهة:</span> <strong>{{ collect([$p['faculty'], $p['department']])->filter()->implode(' / ') ?: 'الجامعة' }}</strong></div>
                        </div>
                        <div class="text-compact {{ !empty($row['errors']) ? 'text-rose-700 font-bold' : 'text-emerald-700' }}">
                            {{ !empty($row['errors']) ? implode(' • ', $row['errors']) : 'سجل سليم وجاهز' }}
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto max-h-[430px] border border-slate-200 rounded-md">
                <table class="w-full text-right text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 sticky top-0 text-compact">
                        <tr>
                            <th class="p-2 text-center w-14">السطر</th>
                            <th class="p-2 text-center w-28">الإجراء</th>
                            <th class="p-2 font-mono">الرقم الوظيفي</th>
                            <th class="p-2">الاسم الكامل</th>
                            <th class="p-2">التصنيف (ISA)</th>
                            <th class="p-2">الكلية / القسم</th>
                            <th class="p-2">الرتبة / المسمى</th>
                            <th class="p-2">ملاحظات التحقق</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($preview['rows'] as $row)
                            @php
                                $p = $row['payload'];
                                $act = $row['action'];
                                $badge = match($act) {
                                    'create' => ['bg-emerald-50 text-emerald-800 border-emerald-200', 'إضافة جديدة'],
                                    'update' => ['bg-primary-surface text-primary-dark border-primary/20', 'تحديث'],
                                    'skip' => ['bg-amber-50 text-amber-800 border-amber-200', 'تخطي'],
                                    default => ['bg-rose-50 text-rose-800 border-rose-200', 'مرفوض'],
                                };
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="p-2 text-center font-mono text-slate-500">{{ $row['line'] }}</td>
                                <td class="p-2 text-center">
                                    <span class="px-2 py-0.5 rounded border text-2xs-plus font-bold {{ $badge[0] }}">{{ $badge[1] }}</span>
                                </td>
                                <td class="p-2 font-mono text-slate-700">{{ $p['employee_number'] ?? 'تلقائي' }}</td>
                                <td class="p-2 font-bold text-slate-900">{{ $p['full_name_ar'] ?: '—' }}</td>
                                <td class="p-2 text-slate-700">{{ !empty($p['subtypes']) ? implode(' + ', $p['subtypes']) : '—' }}</td>
                                <td class="p-2 text-slate-700">{{ collect([$p['faculty'], $p['department']])->filter()->implode(' / ') ?: 'الجامعة' }}</td>
                                <td class="p-2 text-slate-700">{{ collect([$p['academic_rank'], $p['job_title']])->filter()->implode(' / ') ?: '—' }}</td>
                                <td class="p-2 text-rose-700 font-medium">
                                    {{ !empty($row['errors']) ? implode(' • ', $row['errors']) : 'سجل سليم وجاهز' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>
@endsection
