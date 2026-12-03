@props(['employee'])

@if($employee->academicStaff && $employee->administrativeStaff)
    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
        أكاديمي وإداري
    </span>
@elseif($employee->academicStaff)
    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
        أكاديمي
    </span>
@elseif($employee->administrativeStaff)
    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
        إداري
    </span>
@elseif($employee->hourlyContractor)
    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
        متعاقد بالساعة
    </span>
@else
    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
        غير محدد
    </span>
@endif
