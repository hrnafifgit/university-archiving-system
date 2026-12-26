@forelse($rosterEmployees as $idx => $emp)
    @php
        $rowSerial = isset($startIndex) ? ($startIndex + $loop->iteration) : ((method_exists($rosterEmployees, 'firstItem') && $rosterEmployees->firstItem()) ? ($rosterEmployees->firstItem() + $idx) : ($idx + 1));
        $empRec = $emp->active_employment;
        $ou = $emp->current_unit;
        $faculty = $ou?->rootBranchUnit() ?? $ou;
        $dept = $ou?->subUnitOrDepartment();
        $earliestRankHistory = $emp->academicStaff?->rankHistories->sortBy('start_date')->first();
        $firstAppDate = $emp->first_appointment_date
            ?? $emp->academicStaff?->academic_appointment_date
            ?? $emp->administrativeStaff?->admin_appointment_date
            ?? $empRec?->start_date;
        $canSwipeEditRosterEmp = \App\Models\AppUser::canCurrent('employees.update');
    @endphp
    <div class="border border-slate-200 rounded-xl bg-white p-3 shadow-2xs text-xs space-y-2"
         data-swipe-row
         data-swipe-right-url="{{ route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]) }}"
         data-swipe-right-label="بيان الحالة"
         data-swipe-right-icon="fa-solid fa-file-contract"
         data-swipe-right-tone="emerald"
         @if($canSwipeEditRosterEmp)
         data-swipe-left-url="{{ route('employees.edit', $emp->employee_id) }}"
         data-swipe-left-label="تعديل"
         data-swipe-left-icon="fa-solid fa-pen-to-square"
         data-swipe-left-tone="amber"
         @endif>
        <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2">
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-1.5">
                    <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-2xs font-bold">#{{ $rowSerial }}</span>
                    <a href="{{ route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]) }}" class="font-extrabold text-primary hover:underline truncate">
                        {{ $emp->full_name_ar }}
                    </a>
                </div>
                <div class="text-compact text-slate-500 mt-0.5 truncate">
                    {{ $faculty?->unit_name_ar ?? 'غير محدد' }}{{ $dept ? ' — ' . $dept->unit_name_ar : '' }}
                </div>
            </div>
            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 text-2xs font-bold shrink-0">
                {{ $empRec?->employmentStatus?->status_name_ar ?? 'غير محدد' }}
            </span>
        </div>

        <div class="grid grid-cols-2 gap-1.5 text-compact">
            <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block text-2xs">الدرجة الحالية</span><strong class="text-primary">{{ $emp->current_academic_rank?->rank_name_ar ?? ($empRec?->jobTitle?->title_name_ar ?? '-') }}</strong></div>
            <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block text-2xs">الموقف الوظيفي</span><strong>{{ $empRec?->jobPosition?->position_name_ar ?? 'غير محدد' }}</strong></div>
            <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block text-2xs">الرقم الوظيفي / الوطني</span><strong class="font-mono">{{ $emp->employee_number ?? '-' }} / {{ $emp->national_id ?? '-' }}</strong></div>
            <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block text-2xs">المسمى الوظيفي</span><strong class="text-slate-800">{{ $empRec?->jobTitle?->title_name_ar ?? 'غير محدد' }}</strong></div>
        </div>

        <details class="text-compact">
            <summary class="text-primary font-bold cursor-pointer select-none">تفاصيل التعيين والدرجة والميلاد</summary>
            <div class="mt-1.5 pt-1.5 border-t border-slate-100 grid grid-cols-2 gap-1.5 text-slate-700">
                <div><span class="text-slate-400">الجنس / الميلاد:</span> <strong>{{ \App\Support\StaffConstants::genderLabel($emp->gender) }} ({{ $emp->date_of_birth ? $emp->date_of_birth->format('Y') : '-' }})</strong></div>
                <div><span class="text-slate-400">أول تعيين:</span> <strong class="font-mono">{{ $firstAppDate ? $firstAppDate->format('Y-m-d') : '-' }}</strong></div>
                <div><span class="text-slate-400">الدرجة الوظيفية:</span> <strong>{{ $emp->current_job_grade?->grade_name_ar ?? '-' }}</strong></div>
                <div><span class="text-slate-400">مؤهل التعيين:</span> <strong>{{ $emp->appointmentQualLevel?->level_name_ar ?? '-' }}</strong></div>
                <div><span class="text-slate-400">الرتبة المعين بها:</span> <strong>{{ $earliestRankHistory?->academicRank?->rank_name_ar ?? '-' }}</strong></div>
            </div>
        </details>
    </div>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <div class="p-6 text-center text-slate-400 font-bold border border-slate-200 rounded-lg bg-white">
            لا توجد سجلات مطابقة للفلترة الحالية.
        </div>
    @endif
@endforelse
