@props([
    'prefix',
    'colleges',
    'statuses' => null,
    'includeStatus' => true,
    'startDateLabel' => 'تاريخ المباشرة / التعيين *',
    'startDateName' => 'start_date',
])

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 bg-slate-50 border border-slate-200 rounded-lg p-3">
    <div>
        <label class="block text-[11px] font-bold text-slate-700 mb-1">الجهة / الكلية / المركز</label>
        <select id="{{ $prefix }}_faculty_select"
                onchange="filterDeptSelect('{{ $prefix }}_faculty_select', '{{ $prefix }}_dept_select');"
                class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs text-slate-800 font-bold focus:border-primary focus:outline-none">
            <option value="">-- اختر الجهة العليا --</option>
            @foreach($colleges as $col)
                <option value="{{ $col->organizational_unit_id }}">{{ $col->unit_name_ar }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label class="block text-[11px] font-bold text-slate-700 mb-1">القسم / الوحدة الإدارية *</label>
        <select id="{{ $prefix }}_dept_select"
                name="organizational_unit_id"
                data-canonical-name="organizational_unit_id"
                data-required="true"
                class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs text-slate-800 font-bold focus:border-primary focus:outline-none">
            <option value="">-- اختر القسم / الجهة المباشرة --</option>
            @foreach($colleges as $col)
                <option value="{{ $col->organizational_unit_id }}" data-parent="{{ $col->organizational_unit_id }}" data-self="1">
                    {{ $col->unit_name_ar }} (عام)
                </option>
                @foreach($col->children as $dept)
                    <option value="{{ $dept->organizational_unit_id }}" data-parent="{{ $col->organizational_unit_id }}">
                        {{ $col->unit_name_ar }} — {{ $dept->unit_name_ar }}
                    </option>
                @endforeach
            @endforeach
        </select>
    </div>

    @if($includeStatus && $statuses)
        <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">الحالة الوظيفية *</label>
            <select id="{{ $prefix }}_status_select"
                    name="employment_status_id"
                    data-canonical-name="employment_status_id"
                    data-required="true"
                    class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs text-slate-800 font-bold focus:border-primary focus:outline-none">
                @foreach($statuses as $st)
                    <option value="{{ $st->employment_status_id }}">{{ $st->status_name_ar }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">{{ $startDateLabel }}</label>
            <input type="date"
                   id="{{ $prefix }}_start_date"
                   name="{{ $startDateName }}"
                   data-canonical-name="{{ $startDateName }}"
                   data-required="true"
                   value="{{ old($startDateName, date('Y-m-d')) }}"
                   class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs font-mono text-slate-800 focus:border-primary focus:outline-none">
        </div>
    @else
        <div class="md:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ بداية العقد *</label>
                <input type="date"
                       id="{{ $prefix }}_contract_start"
                       name="contract_start_date"
                       data-canonical-name="contract_start_date"
                       data-required="true"
                       value="{{ old('contract_start_date', date('Y-m-d')) }}"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs font-mono text-slate-800 focus:border-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ انتهاء العقد</label>
                <input type="date"
                       id="{{ $prefix }}_contract_end"
                       name="contract_end_date"
                       data-canonical-name="contract_end_date"
                       value="{{ old('contract_end_date') }}"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs font-mono text-slate-800 focus:border-primary focus:outline-none">
            </div>
        </div>
    @endif
</div>
