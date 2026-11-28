@extends('layouts.app')

@section('title', 'جامعة إب - سجل القرارات الإدارية')

@section('content')
@php
    $isSuperDec = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
    $decPerms = session('logged_permissions', []);
    $canManageDecisions = $isSuperDec || in_array('manage_decisions', $decPerms);
    $canDeleteDecisions = $isSuperDec || in_array('delete_decisions', $decPerms);
@endphp
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    {{-- شريط التحكم والفلترة والبحث --}}
    <div class="bg-white border border-slate-200 p-2 px-3 flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none">

        <form method="GET" action="{{ route('decisions.index') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1 min-w-0 text-xs flex-wrap">
            <div class="relative w-full sm:w-56 md:w-64 shrink-0">
                <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                       placeholder="بحث برقم القرار أو الكادر أو الملاحظات..."
                       class="w-full bg-slate-50 border border-slate-300 px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-8 font-medium rounded-md shadow-2xs">
                <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
            </div>

            <div class="grid grid-cols-2 sm:flex items-center gap-2 w-full sm:w-auto">
                <div class="w-full sm:w-44 shrink-0">
                    <select name="type_id" onchange="this.form.submit()" class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                        <option value="">-- كافة أنواع القرارات --</option>
                        @foreach($decisionTypes as $dt)
                            <option value="{{ $dt->decision_type_id }}" {{ (string)request('type_id') === (string)$dt->decision_type_id ? 'selected' : '' }}>
                                {{ $dt->type_name_ar }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="w-full sm:w-28 shrink-0">
                    <select name="decision_year" onchange="this.form.submit()" class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-mono font-medium rounded-md shadow-2xs">
                        <option value="">كل السنوات</option>
                        @foreach($availableYears ?? [date('Y')] as $yr)
                            <option value="{{ $yr }}" {{ (string)request('decision_year') === (string)$yr ? 'selected' : '' }}>{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="w-full sm:w-36 shrink-0">
                    <select name="is_valid" onchange="this.form.submit()" class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs">
                        <option value="">-- كافة الحالات --</option>
                        <option value="1" {{ request('is_valid') === '1' ? 'selected' : '' }}>سارٍ</option>
                        <option value="0" {{ request('is_valid') === '0' ? 'selected' : '' }}>غير سارٍ / منتهٍ</option>
                    </select>
                </div>
            </div>

            @if(request()->anyFilled(['search', 'type_id', 'decision_year', 'is_valid']))
                <a href="{{ route('decisions.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1.5 px-2.5 rounded-md text-xs transition border border-slate-300 text-center shrink-0" title="إلغاء التصفية">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            @endif
        </form>

        <div class="flex flex-wrap items-center justify-between lg:justify-end gap-2 shrink-0 text-xs">
            <span class="bg-primary/5 text-primary font-bold px-2.5 py-1.5 rounded-md border border-primary/20 font-mono">
                إجمالي القرارات: {{ $decisions->total() }}
            </span>
            @if($canManageDecisions)
                <button type="button" onclick="document.getElementById('newDecisionModal').classList.remove('hidden')" class="bg-primary hover:bg-primary-dark text-white font-bold px-3.5 py-1.5 rounded-md text-xs transition flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <i class="fa-solid fa-plus text-gold text-xs"></i> <span>إصدار قرار إداري</span>
                </button>
            @endif
        </div>
    </div>

    {{-- سجل القرارات (بطاقات للهاتف + جدول للديسكتوب) --}}
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">
        
        <!-- بطاقات الهاتف للقرارات الإدارية -->
        <div class="md:hidden divide-y divide-slate-200">
            @forelse($decisions as $index => $dec)
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-black text-primary">{{ $dec->decision_number ?: '—' }}</span>
                                <span class="text-slate-400">•</span>
                                <span class="font-bold text-slate-800">{{ $dec->type?->type_name_ar ?? 'عام' }}</span>
                            </div>
                            @if($dec->employee)
                                <a href="{{ route('employees.show', $dec->employee->employee_id) }}" class="font-bold text-primary hover:underline block mt-0.5 truncate">
                                    {{ $dec->employee->full_name_ar }} <span class="text-[10.5px] text-slate-400 font-mono">({{ $dec->employee->employee_number }})</span>
                                </a>
                            @endif
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold border shrink-0 {{ $dec->is_valid ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                            {{ $dec->is_valid ? 'سارٍ' : 'غير سارٍ' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-1.5 text-[11px] bg-slate-50 rounded p-2">
                        <div><span class="text-slate-400 block text-[10px]">الإصدار</span> <strong class="font-mono">{{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}</strong></div>
                        <div><span class="text-slate-400 block text-[10px]">النفاذ</span> <strong class="font-mono">{{ $dec->effective_start_date ? $dec->effective_start_date->format('Y-m-d') : '—' }}</strong></div>
                        <div>
                            <span class="text-slate-400 block text-[10px]">الانتهاء</span>
                            <strong class="font-mono {{ $dec->is_valid && $dec->effective_end_date && $dec->effective_end_date->lte(now()->addDays(30)) ? ($dec->effective_end_date->isPast() ? 'text-rose-600' : 'text-amber-700') : '' }}">
                                {{ $dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'مفتوح' }}
                            </strong>
                        </div>
                    </div>

                    @if($dec->notes)
                        <p class="text-[11px] text-slate-600 leading-snug">{{ $dec->notes }}</p>
                    @endif

                    <div class="flex items-center justify-end gap-2 pt-1 border-t border-slate-100">
                        @if($dec->documents->count() > 0 && $dec->documents->first()->currentVersion)
                            @php
                                $decDoc = $dec->documents->first();
                                $decVer = $decDoc->currentVersion;
                                $decViewerMob = [
                                    'title' => $decDoc->document_title,
                                    'typeName' => $dec->type?->type_name_ar ?? 'قرار إداري',
                                    'autoLinkNumber' => $dec->decision_number,
                                    'employeeName' => $dec->employee?->full_name_ar,
                                    'versionId' => $decVer->document_version_id,
                                    'versionNumber' => (int) $decVer->version_number,
                                    'mimeType' => $decVer->mime_type,
                                    'fileName' => $decVer->original_file_name,
                                    'fileSizeBytes' => (int) $decVer->file_size_bytes,
                                    'sha256' => $decVer->checksum_sha256,
                                    'previewUrl' => route('archive.preview', $decVer->document_version_id, false),
                                    'downloadUrl' => route('archive.download', $decVer->document_version_id, false),
                                    'versionsUrl' => route('archive.viewer_meta', $decDoc->document_id, false),
                                ];
                            @endphp
                            <a href="{{ route('archive.preview', $decVer->document_version_id) }}" data-doc-viewer="{{ json_encode($decViewerMob, JSON_UNESCAPED_UNICODE) }}" class="px-2.5 py-1 bg-primary-surface text-primary rounded font-bold inline-flex items-center gap-1">
                                <i class="fa-solid fa-file-pdf"></i> الوثيقة
                            </a>
                        @endif
                        @if($canManageDecisions)
                            <button type="button" data-update-url="{{ route('decisions.update', $dec->decision_id) }}" data-dec='@json($dec)' onclick="editDecision(this)" class="px-2.5 py-1 bg-slate-100 text-slate-700 rounded border border-slate-200 font-bold inline-flex items-center gap-1 cursor-pointer">
                                <i class="fa-solid fa-pen-to-square"></i> تعديل
                            </button>
                        @endif
                        @if($canDeleteDecisions)
                            <form method="POST" action="{{ route('decisions.destroy', $dec->decision_id) }}" class="inline" onsubmit="return confirm('تأكيد حذف هذا القرار؟');">
                                @csrf @method('DELETE')
                                <button type="submit" class="px-2.5 py-1 bg-rose-50 text-rose-600 rounded border border-rose-200 font-bold cursor-pointer">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="py-10 text-center text-slate-400 font-medium px-4">
                    <i class="fa-solid fa-folder-open text-3xl text-slate-300 mb-2 block"></i>
                    لا توجد قرارات مطابقة لمعايير البحث.
                </div>
            @endforelse
        </div>

        <div id="decisions-scroll-container" class="hidden md:block flex-1 overflow-x-auto overflow-y-auto min-h-0 relative">
            <table class="w-full table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        <th class="py-2.5 px-3 w-10 text-center text-slate-500 font-bold">#</th>
                        <th class="py-2.5 px-3 w-28 text-center font-mono text-slate-700">رقم القرار</th>
                        <th class="py-2.5 px-3 w-32 text-slate-700">نوع القرار</th>
                        <th class="py-2.5 px-3 w-44 text-slate-900">صادر بحق الكادر</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">تاريخ الإصدار</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">تاريخ النفاذ</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">تاريخ الانتهاء</th>
                        <th class="py-2.5 px-3 w-20 text-center text-slate-700">سارٍ</th>
                        <th class="py-2.5 px-3 text-slate-700">ملاحظات القرار</th>
                        <th class="py-2.5 px-3 w-24 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    @forelse($decisions as $index => $dec)
                        <tr class="hover:bg-slate-50/80 transition {{ $index % 2 == 0 ? 'bg-white' : 'bg-slate-50/30' }}">
                            <td class="py-2.5 px-3 text-center text-slate-400 font-mono text-xs">{{ $decisions->firstItem() + $index }}</td>
                            <td class="py-2.5 px-3 font-mono font-bold text-primary text-center text-xs whitespace-nowrap">
                                {{ $dec->decision_number ?: '—' }}
                                @if($dec->annual_number || $dec->decision_year)
                                    <span class="block text-[10px] text-slate-500 font-normal">
                                        ({{ $dec->annual_number ?: '—' }}/{{ $dec->decision_year ?: '—' }})
                                    </span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-slate-800 font-bold whitespace-nowrap">
                                {{ $dec->type?->type_name_ar ?? 'عام' }}
                            </td>
                            <td class="py-2.5 px-3">
                                @if($dec->employees->count() > 1)
                                    <span class="font-bold text-slate-900">قرار جماعي ({{ $dec->employees->count() }} كوادر)</span>
                                    <span class="block text-[10px] text-slate-500 truncate max-w-[210px]" title="{{ $dec->employees->pluck('full_name_ar')->implode('، ') }}">
                                        {{ $dec->employees->take(2)->pluck('full_name_ar')->implode('، ') }}...
                                    </span>
                                @elseif($dec->employee)
                                    <a href="{{ route('employees.show', $dec->employee->employee_id) }}" class="font-bold text-primary hover:underline flex items-center gap-1.5">
                                        <span>{{ $dec->employee->full_name_ar }}</span>
                                        <span class="text-[11px] text-slate-400 font-mono font-normal">({{ $dec->employee->employee_number }})</span>
                                    </a>
                                @else
                                    <span class="text-slate-300">—</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap">
                                {{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap">
                                {{ $dec->effective_start_date ? $dec->effective_start_date->format('Y-m-d') : '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-slate-600 whitespace-nowrap">
                                {{ $dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'مفتوح' }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[11px] font-medium border {{ $dec->is_valid ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                    {{ $dec->is_valid ? 'سارٍ' : 'غير سارٍ' }}
                                </span>
                                @if($dec->is_valid && $dec->effective_end_date && $dec->effective_end_date->lte(now()->addDays(30)))
                                    <span class="block mt-0.5 text-[10px] font-bold font-mono {{ $dec->effective_end_date->isPast() ? 'text-rose-600' : 'text-amber-700' }}">
                                        {{ $dec->effective_end_date->isPast() ? 'منتهٍ' : 'ينتهي ' . $dec->effective_end_date->format('Y-m-d') }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 max-w-0 truncate overflow-hidden" title="{{ $dec->statement ?: $dec->notes }}">
                                {{ $dec->statement ?: ($dec->notes ?: '—') }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1.5">
                                    @if($dec->documents->count() > 0 && $dec->documents->first()->currentVersion)
                                        @php
                                            $decDocRow = $dec->documents->first();
                                            $decVerRow = $decDocRow->currentVersion;
                                            $decViewerDesk = [
                                                'title' => $decDocRow->document_title,
                                                'typeName' => $dec->type?->type_name_ar ?? 'قرار إداري',
                                                'autoLinkNumber' => $dec->decision_number,
                                                'employeeName' => $dec->employee?->full_name_ar,
                                                'versionId' => $decVerRow->document_version_id,
                                                'versionNumber' => (int) $decVerRow->version_number,
                                                'mimeType' => $decVerRow->mime_type,
                                                'fileName' => $decVerRow->original_file_name,
                                                'fileSizeBytes' => (int) $decVerRow->file_size_bytes,
                                                'sha256' => $decVerRow->checksum_sha256,
                                                'previewUrl' => route('archive.preview', $decVerRow->document_version_id, false),
                                                'downloadUrl' => route('archive.download', $decVerRow->document_version_id, false),
                                                'versionsUrl' => route('archive.viewer_meta', $decDocRow->document_id, false),
                                            ];
                                        @endphp
                                        <a href="{{ route('archive.preview', $decVerRow->document_version_id) }}" data-doc-viewer="{{ json_encode($decViewerDesk, JSON_UNESCAPED_UNICODE) }}" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs" title="معاينة وثيقة القرار">
                                            <i class="fa-solid fa-file-pdf"></i>
                                        </a>
                                    @endif
                                    @if($canManageDecisions)
                                        <button type="button" data-update-url="{{ route('decisions.update', $dec->decision_id) }}" data-dec='@json($dec)' onclick="editDecision(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل القرار">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>
                                    @endif
                                    @if($canDeleteDecisions)
                                        <form method="POST" action="{{ route('decisions.destroy', $dec->decision_id) }}" class="inline" onsubmit="return confirm('تأكيد حذف هذا القرار؟');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف القرار">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="py-12 text-center text-slate-400 font-medium bg-white">
                                <i class="fa-solid fa-folder-open text-3xl text-slate-300 mb-2 block"></i>
                                لا توجد قرارات مطابقة لمعايير البحث.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($decisions->hasPages())
            <div class="p-2.5 border-t border-slate-200 bg-slate-50 text-xs">
                {{ $decisions->links() }}
            </div>
        @endif
    </div>
</div>

@if($canManageDecisions)
<!-- Modal إصدار قرار إداري رسمي -->
<div id="newDecisionModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-lg max-h-[90vh] flex flex-col shadow-2xl rounded-lg overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-stamp text-primary"></i> إصدار قرار إداري رسمي
            </span>
            <button type="button" onclick="document.getElementById('newDecisionModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>

        <form method="POST" action="{{ route('decisions.store') }}" enctype="multipart/form-data" class="p-3.5 sm:p-4 text-xs space-y-2.5 overflow-y-auto flex-1">
            @csrf

            <div>
                <label class="block font-bold mb-1 text-slate-700">الكوادر المعنية بالقرار (يشمل M:N):</label>
                <select name="employee_ids[]" multiple required size="4" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
                    @foreach($employees as $e)
                        <option value="{{ $e->employee_id }}">{{ $e->full_name_ar }} ({{ $e->employee_number }})</option>
                    @endforeach
                </select>
                <span class="text-[10px] text-slate-400">يمكن تحديد كادر واحد أو عدة كوادر للقرارات الجماعية (Ctrl/Shift).</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="font-bold text-slate-700">نوع القرار:</label>
                        <button type="button" onclick="openQuickAdd('decision_type', 'new_dec_type_select', 'اسم نوع القرار الجديد:', 'إضافة نوع قرار')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium flex items-center gap-0.5 transition cursor-pointer" title="إضافة نوع قرار جديد">
                            <i class="fa-solid fa-plus text-[9px]"></i> إضافة
                        </button>
                    </div>
                    <select name="decision_type_id" id="new_dec_type_select" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
                        @foreach($decisionTypes as $dt)
                            <option value="{{ $dt->decision_type_id }}">{{ $dt->type_name_ar }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم القرار الرسمي:</label>
                    <input type="text" name="decision_number" required placeholder="مثال: {{ $suggestedAnnualNumber ?? '1' }}/{{ date('Y') }}" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono font-medium rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">الرقم السنوي (المسلسل):</label>
                    <input type="text" name="annual_number" value="{{ $suggestedAnnualNumber ?? '' }}" placeholder="تلقائي: {{ $suggestedAnnualNumber ?? '1' }}" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">سنة القرار:</label>
                    <input type="number" name="decision_year" min="1950" max="2100" value="{{ date('Y') }}" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ الإصدار:</label>
                    <input type="date" name="issue_date" required value="{{ date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ النفاذ:</label>
                    <input type="date" name="effective_start_date" required value="{{ date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">حالة السريان:</label>
                    <select name="is_valid" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
                        <option value="1">سارٍ</option>
                        <option value="0">غير سارٍ</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block font-bold mb-1 text-slate-700">تاريخ الانتهاء (إن وجد):</label>
                <input type="date" name="effective_end_date" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
            </div>

            <div>
                <label class="block font-bold mb-1 text-slate-700">بيان القرار:</label>
                <textarea name="statement" rows="2" placeholder="البيان الرسمي للقرار..." class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary rounded-md"></textarea>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">ملاحظات ومضمون القرار:</label>
                <textarea name="notes" rows="2" placeholder="تفاصيل ومضمون القرار الإداري..." class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary rounded-md"></textarea>
            </div>

            <div>
                <label class="block font-bold mb-1 text-slate-700">وثيقة القرار المرفقة (PDF/صورة):</label>
                <input type="file" name="decision_file" accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 p-1 text-xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs text-xs">
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('newDecisionModal').classList.add('hidden')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <i class="fa-solid fa-check text-xs"></i> حفظ القرار
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal تعديل قرار إداري رسمي -->
<div id="editDecisionModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-lg max-h-[90vh] flex flex-col shadow-2xl rounded-lg overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-primary"></i> تعديل بيانات القرار الإداري
            </span>
            <button type="button" onclick="document.getElementById('editDecisionModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form id="form-edit-decision" method="POST" action="" enctype="multipart/form-data" class="p-3.5 sm:p-4 text-xs space-y-2.5 overflow-y-auto flex-1">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">نوع القرار:</label>
                    <select name="decision_type_id" id="edit_dec_type_id" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
                        @foreach($decisionTypes as $dt)
                            <option value="{{ $dt->decision_type_id }}">{{ $dt->type_name_ar }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم القرار الرسمي:</label>
                    <input type="text" name="decision_number" id="edit_dec_number" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono font-medium rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">الرقم السنوي:</label>
                    <input type="text" name="annual_number" id="edit_dec_annual_number" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">سنة القرار:</label>
                    <input type="number" name="decision_year" id="edit_dec_year" min="1950" max="2100" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ الإصدار:</label>
                    <input type="date" name="issue_date" id="edit_dec_issue_date" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ النفاذ:</label>
                    <input type="date" name="effective_start_date" id="edit_dec_effective_start_date" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">حالة السريان:</label>
                    <select name="is_valid" id="edit_dec_is_valid" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
                        <option value="1">سارٍ</option>
                        <option value="0">غير سارٍ</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">تاريخ الانتهاء (إن وجد):</label>
                <input type="date" name="effective_end_date" id="edit_dec_effective_end_date" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">بيان القرار:</label>
                <textarea name="statement" id="edit_dec_statement" rows="2" placeholder="البيان الرسمي للقرار..." class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary rounded-md"></textarea>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">ملاحظات ومضمون القرار:</label>
                <textarea name="notes" id="edit_dec_notes" rows="2" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary rounded-md"></textarea>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">إرفاق وثيقة القرار PDF/صورة (اختياري):</label>
                <input type="file" name="decision_file" accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 p-1 text-xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs text-xs">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('editDecisionModal').classList.add('hidden')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <i class="fa-solid fa-check text-xs"></i> حفظ التعديل
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@section('scripts')
<script>
    function editDecision(btnOrDec) {
        const isEl = btnOrDec instanceof HTMLElement;
        const dec = isEl ? JSON.parse(btnOrDec.getAttribute('data-dec') || '{}') : btnOrDec;
        const updateUrl = isEl ? btnOrDec.getAttribute('data-update-url') : '';
        if (updateUrl) {
            document.getElementById('form-edit-decision').action = updateUrl;
        }
        document.getElementById('edit_dec_type_id').value = dec.decision_type_id || '';
        document.getElementById('edit_dec_number').value = dec.decision_number || '';
        if (document.getElementById('edit_dec_annual_number')) document.getElementById('edit_dec_annual_number').value = dec.annual_number || '';
        if (document.getElementById('edit_dec_year')) document.getElementById('edit_dec_year').value = dec.decision_year || '';
        document.getElementById('edit_dec_issue_date').value = dec.issue_date ? dec.issue_date.substring(0, 10) : '';
        document.getElementById('edit_dec_effective_start_date').value = dec.effective_start_date ? dec.effective_start_date.substring(0, 10) : '';
        document.getElementById('edit_dec_effective_end_date').value = dec.effective_end_date ? dec.effective_end_date.substring(0, 10) : '';
        document.getElementById('edit_dec_is_valid').value = dec.is_valid ? '1' : '0';
        document.getElementById('edit_dec_notes').value = dec.notes || '';
        if (document.getElementById('edit_dec_statement')) document.getElementById('edit_dec_statement').value = dec.statement || '';
        document.getElementById('editDecisionModal').classList.remove('hidden');
    }
</script>
@endsection
