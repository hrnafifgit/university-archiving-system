@forelse($employees as $index => $emp)
    @php
        $rowNum = isset($startIndex) ? ($startIndex + $loop->iteration) : ($loop->iteration);
        $unit = $emp->current_unit;
        $collegeName = $unit?->parent?->unit_name_ar ?? $unit?->unit_name_ar ?? '—';
        $deptName = $unit?->parent ? $unit->unit_name_ar : ($unit?->unit_name_ar ?? '—');
        $empRec = $emp->active_employment;
        $acadRank = $emp->current_academic_rank;
    @endphp
    <tr class="hover:bg-slate-50/80 transition cursor-pointer {{ $rowNum % 2 == 0 ? 'bg-slate-50/30' : 'bg-white' }}"
        onclick="window.location='{{ route('employees.show', $emp->employee_id) }}'">
        <td class="py-2.5 px-2 text-center print:hidden" onclick="event.stopPropagation()">
            <input type="checkbox" value="{{ $emp->employee_id }}" class="emp-bulk-checkbox rounded border-slate-300 text-primary focus:ring-primary cursor-pointer" aria-label="تحديد {{ $emp->full_name_ar }}">
        </td>
        <td class="py-2.5 px-2.5 text-center text-slate-400 font-mono text-xs">{{ $rowNum }}</td>
        <td class="py-2.5 px-2.5 font-mono font-bold text-slate-800 text-center text-xs whitespace-nowrap">
            {{ $emp->employee_number ?? '—' }}
        </td>
        <td class="py-2.5 px-2.5 font-bold text-slate-900 hover:text-primary transition">
            <div class="flex items-center gap-2">
                @if($emp->photoDocument?->currentVersion)
                    <img src="{{ route('archive.preview', $emp->photoDocument->currentVersion->document_version_id) }}" class="w-6 h-6 rounded-full object-cover shrink-0 border border-slate-200" alt="">
                @else
                    <span class="w-6 h-6 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-[10px] shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                @endif
                <span class="truncate max-w-[200px]" title="{{ $emp->full_name_ar }}">{{ $emp->full_name_ar }}</span>
                @if(($emp->approval_status ?? 'approved') !== 'approved')
                    <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold border shrink-0 {{ ($emp->approval_status ?? '') === 'rejected' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                        {{ $emp->approval_status_label }}
                    </span>
                @endif
                @if($emp->hasDualRoleConflict())
                    <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold border shrink-0 bg-rose-50 text-rose-700 border-rose-200" title="{{ $emp->dual_role_conflict_note }}">
                        تضارب مسار
                    </span>
                @endif
            </div>
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            @if($emp->isAcademic() && $emp->isAdministrative())
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded text-[10.5px] font-bold bg-amber-50 text-amber-950 border border-gold/60 shadow-2xs select-none" title="أكاديمي بمهمة/منصب إداري">
                    <i class="fa-solid fa-user-graduate text-gold"></i>
                    <span>مزدوج</span>
                </span>
            @elseif($emp->isAcademic())
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded text-[10.5px] font-bold bg-primary/10 text-primary-dark border border-primary/25 select-none" title="عضو هيئة تدريس ومساعدوهم">
                    <i class="fa-solid fa-graduation-cap text-gold"></i>
                    <span>أكاديمي</span>
                </span>
            @elseif($emp->isAdministrative())
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded text-[10.5px] font-bold bg-slate-100 text-slate-800 border border-slate-300 select-none" title="الجهاز الإداري والمالي">
                    <i class="fa-solid fa-briefcase text-slate-600"></i>
                    <span>إداري</span>
                </span>
            @elseif($emp->isHourly())
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded text-[10.5px] font-bold bg-slate-100 text-slate-700 border border-slate-300 select-none" title="تدريس بنظام الساعات المعتمدة">
                    <i class="fa-solid fa-clock text-slate-500"></i>
                    <span>بالساعة</span>
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-600 border border-slate-200 select-none">
                    غير مصنف
                </span>
            @endif
        </td>
        <td class="py-2.5 px-2.5 text-slate-700 truncate max-w-[170px]" title="{{ $collegeName }}">
            {{ $collegeName }}
        </td>
        <td class="py-2.5 px-2.5 text-slate-500 truncate max-w-[150px]" title="{{ $deptName }}">
            {{ $deptName }}
        </td>
        <td class="py-2.5 px-2.5 text-slate-800 font-medium whitespace-nowrap">
            @if($emp->isAcademic() && $emp->isAdministrative())
                <div class="leading-tight">
                    <span class="text-primary font-bold text-[11px] block">{{ $acadRank?->rank_name_ar ?? 'أكاديمي' }}</span>
                    <span class="text-slate-500 text-[10px] block truncate max-w-[140px]">{{ $empRec?->jobTitle?->title_name_ar ?? $empRec?->jobPosition?->position_name_ar ?? 'مكلف إدارياً' }}</span>
                </div>
            @elseif($emp->isAcademic())
                <span class="text-slate-800 font-semibold">{{ $acadRank?->rank_name_ar ?? 'عضو هيئة تدريس' }}</span>
            @elseif($emp->isAdministrative())
                <span class="text-slate-800 font-semibold">{{ $empRec?->jobTitle?->title_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'كادر إداري' }}</span>
            @elseif($emp->isHourly())
                <span class="text-slate-700 font-medium text-[11px]">{{ $emp->hourlyContractor?->weekly_hours ? $emp->hourlyContractor->weekly_hours . ' ساعة/أسبوع' : 'متعاقد تدريس' }}</span>
            @else
                <span class="text-slate-400">—</span>
            @endif
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            <span class="px-2 py-0.5 rounded text-[11px] font-medium border select-none {{ $empRec?->employmentStatus?->is_active_status ? 'bg-primary/5 text-primary-dark border-primary/20' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                {{ $empRec?->employmentStatus?->status_name_ar ?? ($emp->is_active_record ? 'على رأس العمل' : 'مؤرشف') }}
            </span>
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            @if(($emp->documents_count ?? $emp->documents->count()) > 0)
                <span class="inline-flex items-center gap-1 text-[11px] font-mono font-bold text-primary-dark bg-primary/5 px-2 py-0.5 rounded border border-primary/20 select-none">
                    <i class="fa-solid fa-file-pdf text-gold"></i> {{ $emp->documents_count ?? $emp->documents->count() }}
                </span>
            @else
                <span class="text-slate-300 font-mono text-xs select-none">—</span>
            @endif
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap" onclick="event.stopPropagation()">
            <div class="flex items-center justify-center gap-1.5">
                <a href="{{ route('employees.show', $emp->employee_id) }}" class="px-2.5 py-1 bg-primary text-white hover:bg-primary-dark rounded transition text-xs font-bold flex items-center gap-1 shadow-2xs" title="عرض وتعديل ملف الكادر 360">
                    <i class="fa-solid fa-id-card text-gold text-[10px]"></i>
                    <span>عرض</span>
                </a>
                @if(!$emp->is_active_record && (in_array(session('logged_scope_level'), ['system', 'university']) || session('logged_role_code') === 'SUPER_ADMIN'))
                    <form method="POST" action="{{ route('employees.restore', $emp->employee_id) }}" onsubmit="return confirm('هل أنت متأكد من رغبتك في إعادة تنشيط هذا الملف؟')" class="inline">
                        @csrf
                        <button type="submit" class="px-2 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded transition text-xs font-bold flex items-center gap-1 shadow-2xs" title="تنشيط وإعادة تفعيل الملف">
                            <i class="fa-solid fa-rotate-left text-[10px]"></i>
                            <span>تنشيط</span>
                        </button>
                    </form>
                @endif
                <a href="{{ route('reports.index', ['employee_id' => $emp->employee_id]) }}" class="px-2 py-1 bg-white text-slate-700 hover:bg-slate-100 rounded border border-slate-300 transition text-xs font-medium flex items-center gap-1 shadow-2xs" title="طباعة بيان الحالة الرسمية">
                    <i class="fa-solid fa-print text-slate-500 text-[10px]"></i>
                </a>
            </div>
        </td>
    </tr>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <tr id="empty-records-row">
            <td colspan="11" class="py-12 text-center text-slate-400 font-medium bg-white">
                <i class="fa-solid fa-folder-open text-3xl text-slate-300 mb-2 block"></i>
                لا توجد نتائج مطابقة لمعايير البحث.
            </td>
        </tr>
    @endif
@endforelse
