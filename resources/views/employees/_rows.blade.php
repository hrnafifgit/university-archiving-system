@forelse($employees as $index => $emp)
    @php
        $rowNum = isset($startIndex) ? ($startIndex + $loop->iteration) : ($loop->iteration);
        $unit = $emp->current_unit;
        $branchUnit = $unit?->rootBranchUnit();
        $subDeptUnit = $unit?->subUnitOrDepartment();
        $collegeName = $branchUnit?->unit_name_ar ?? $unit?->unit_name_ar ?? '—';
        $deptName = $subDeptUnit?->unit_name_ar ?? ($unit?->unit_name_ar ?? '—');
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
            <div class="flex items-center gap-2 min-w-0">
                @if($emp->photoDocument?->currentVersion)
                    <img src="{{ route('archive.preview', $emp->photoDocument->currentVersion->document_version_id) }}" class="w-6 h-6 rounded-full object-cover shrink-0 border border-slate-200" alt="">
                @else
                    <span class="w-6 h-6 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-2xs shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                @endif
                <span class="truncate max-w-[220px]" title="{{ $emp->full_name_ar }}">{{ $emp->full_name_ar }}</span>
                @if($emp->hasDualRoleConflict())
                    <span class="px-1.5 py-0.5 rounded text-2xs font-semibold border shrink-0 bg-white text-rose-700 border-rose-200" title="{{ $emp->dual_role_conflict_note }}">
                        تضارب مسار
                    </span>
                @endif
            </div>
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            <x-staff-type-badge :employee="$emp" variant="compact" />
        </td>
        <td class="py-2.5 px-2.5 text-slate-700 truncate max-w-[200px]" title="{{ $collegeName }}{{ $deptName !== '—' && $deptName !== $collegeName ? ' — ' . $deptName : '' }}">
            {{ $deptName !== '—' && $deptName !== $collegeName ? $deptName : $collegeName }}
        </td>
        <td class="py-2.5 px-2.5 text-slate-800 font-medium truncate max-w-[150px]">
            @if($emp->isAcademic())
                <span class="text-slate-800 font-semibold">{{ $acadRank?->rank_name_ar ?? 'عضو هيئة تدريس' }}</span>
            @elseif($emp->isAdministrative())
                <span class="text-slate-800 font-semibold">{{ $empRec?->jobTitle?->title_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'كادر إداري' }}</span>
            @elseif($emp->isHourly())
                <span class="text-slate-700 font-medium text-compact">{{ $emp->hourlyContractor?->weekly_hours ? $emp->hourlyContractor->weekly_hours . ' ساعة/أسبوع' : 'متعاقد تدريس' }}</span>
            @else
                <span class="text-slate-400">—</span>
            @endif
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            @php $isEmpActive = (bool) ($empRec?->employmentStatus?->is_active_status ?? $emp->is_active_record); @endphp
            <x-status-badge
                :label="$empRec?->employmentStatus?->status_name_ar ?? ($emp->is_active_record ? 'على رأس العمل' : 'مؤرشف')"
                :tone="$isEmpActive ? 'success' : 'neutral'"
                class="select-none" />
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap" onclick="event.stopPropagation()">
            <div class="inline-flex items-center justify-center gap-1">
                <x-button :href="route('employees.show', $emp->employee_id)" variant="secondary" size="icon-xs" class="border-slate-200 text-slate-600 hover:text-primary hover:bg-slate-100" icon="fa-solid fa-eye" title="عرض ملف الكادر" />
                @if(!$emp->is_active_record && \App\Models\AppUser::current()?->isSystemOwner() && \App\Models\AppUser::canCurrent('employees.delete'))
                    <form method="POST" action="{{ route('employees.restore', $emp->employee_id) }}" data-confirm="هل أنت متأكد من رغبتك في إعادة تنشيط هذا الملف؟" class="inline">
                        @csrf
                        <x-button type="submit" variant="secondary" size="icon-xs" class="border-slate-200 text-primary hover:bg-primary/5" icon="fa-solid fa-rotate-left" title="تنشيط الملف" />
                    </form>
                @endif
                <x-button :href="route('reports.index', ['employee_id' => $emp->employee_id])" variant="secondary" size="icon-xs" class="border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-100" icon="fa-solid fa-print" title="طباعة بيان الحالة" />
            </div>
        </td>
    </tr>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <x-empty-state id="empty-records-row" colspan="9" icon="fa-solid fa-folder-open" title="لا توجد نتائج مطابقة لمعايير البحث." />
    @endif
@endforelse
