@php
    $isEdit = $prefix === 'edit';
@endphp

<div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
    <x-form.input
        name="username"
        :id="$isEdit ? 'edit_username' : null"
        label="اسم الدخول"
        required
        maxlength="100"
        dir="ltr"
        labelClass="block text-compact font-bold text-slate-600 mb-1"
        :autocomplete="$isEdit ? null : 'off'"
        :placeholder="$isEdit ? null : 'ahmed.ali'"
        class="bg-white font-mono font-bold" />

    <x-form.input
        type="password"
        name="password"
        :label="$isEdit ? 'كلمة مرور جديدة (اختياري)' : 'كلمة المرور'"
        :required="!$isEdit"
        minlength="8"
        dir="ltr"
        autocomplete="new-password"
        labelClass="block text-compact font-bold text-slate-600 mb-1"
        :placeholder="$isEdit ? 'اتركه فارغاً للإبقاء' : '8+ أحرف وأرقام'"
        class="bg-white font-mono" />

    <div class="sm:col-span-2">
        <x-form.select
            name="role_id"
            :id="$prefix . '_role_id'"
            label="الدور الوظيفي (يضبط الصلاحيات والنطاق الافتراضي)"
            required
            placeholder="-- اختر الدور الوظيفي --"
            labelClass="block text-compact font-bold text-slate-600 mb-1"
            onchange="syncRoleFormFields('{{ $prefix }}')"
            class="bg-white py-2 font-bold text-slate-800">
            @foreach($roles as $r)
                @php $rProf = \App\Support\StaffConstants::ROLE_PROFILES[$r->role_code] ?? null; @endphp
                <option value="{{ $r->role_id }}"
                        data-role-code="{{ $r->role_code }}"
                        data-summary="{{ $rProf['summary'] ?? $r->description }}"
                        data-scope-level="{{ $r->effectiveScopeLevel() }}"
                        data-default-unit-id="{{ $r->effectiveScopeUnitId() ?? '' }}"
                        data-staff-types='@json($r->effectiveStaffTypes())'
                        data-requires-unit="{{ $r->effectiveScopeLevel() !== 'self' ? '1' : '0' }}"
                        data-requires-emp="{{ ($r->effectiveScopeLevel() === 'self' || !empty($rProf['requires_employee'])) ? '1' : '0' }}">
                    {{ $r->role_name }}
                </option>
            @endforeach
        </x-form.select>
        <div id="{{ $prefix }}_role_summary" class="hidden mt-1.5 px-2.5 py-1.5 rounded bg-primary-surface border border-primary/20 text-primary text-compact font-semibold"></div>
    </div>

    <x-form.select
        name="scope_level"
        :id="$prefix . '_scope_level'"
        label="النطاق المكاني"
        labelClass="block text-compact font-bold text-slate-600 mb-1"
        onchange="syncScopeUnitField('{{ $prefix }}')"
        class="bg-white font-bold">
        @foreach(($allScopeLevels ?? \App\Support\StaffConstants::assignableScopeLevels(false)) as $sKey => $sLabel)
            <option value="{{ $sKey }}">{{ $sLabel }}</option>
        @endforeach
    </x-form.select>

    <div>
        <label class="block text-compact font-bold text-slate-600 mb-1">الفئات النوعية المسموحة (صنفان فقط)</label>
        <div class="flex flex-wrap items-center gap-2 pt-1">
            @foreach(\App\Support\StaffConstants::STAFF_CATEGORY_OPTIONS as $catKey => $catLabel)
                <label class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded px-2 py-1 cursor-pointer">
                    <input type="checkbox" name="allowed_staff_types[]" value="{{ $catKey }}" @checked(!$isEdit) class="{{ $prefix }}-staff-type-chk rounded text-primary focus:ring-primary">
                    <span class="font-bold text-slate-700">{{ $catLabel }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div id="{{ $prefix }}_unit_wrapper" class="sm:col-span-2 hidden space-y-2">
        <div>
            <label for="{{ $prefix }}_scope_unit_id" class="block text-compact font-bold text-slate-600 mb-1">الوحدة التنظيمية المرتبطة بالنطاق (من كيان الوحدات) <span class="text-rose-600">*</span></label>
            <select name="scope_unit_id" id="{{ $prefix }}_scope_unit_id" onchange="syncUnitSelectionToScope('{{ $prefix }}')"
                    class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs focus:border-primary focus:outline-none">
                <option value="">-- حدد الوحدة التنظيمية --</option>
                @foreach($units as $u)
                    @php $uScopeLevel = $u->effectiveScopeLevel(); @endphp
                    <option value="{{ $u->organizational_unit_id }}"
                            data-scope-level="{{ $uScopeLevel }}"
                            data-is-root="{{ $u->isRootUniversity() ? '1' : '0' }}"
                            data-manager-user-id="{{ $u->activeManager?->user_id ?? '' }}"
                            data-manager-username="{{ $u->activeManager?->username ?? '' }}">
                        {{ $u->unit_name_ar }} ({{ $u->unit_type_name }}){{ $u->activeManager ? ' — المدير الحالي: ' . $u->activeManager->username : '' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div id="{{ $prefix }}_unit_manager_row" class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 border border-slate-200 rounded px-2.5 py-1.5">
            <label for="{{ $prefix }}_is_unit_manager" class="inline-flex items-center gap-2 cursor-pointer">
                <input type="hidden" name="is_unit_manager" value="0">
                <input type="checkbox" name="is_unit_manager" value="1" id="{{ $prefix }}_is_unit_manager"
                       onchange="syncUnitManagerNotice('{{ $prefix }}')"
                       class="rounded text-primary focus:ring-primary">
                <span class="font-bold text-slate-700">تعيين كمدير الوحدة الوحيد (صلاحية اعتماد ومسؤول مباشر)</span>
            </label>
            <span id="{{ $prefix }}_unit_manager_notice" class="text-2xs font-semibold text-slate-500"></span>
        </div>
    </div>

    <div id="{{ $prefix }}_emp_wrapper" class="sm:col-span-2 relative" data-exclude-user-id="">
        <label class="block text-compact font-bold text-slate-600 mb-1">
            ربط بملف الكادر
            <span id="{{ $prefix }}_emp_hint" class="text-2xs font-normal text-slate-400">(اختياري — مطلوب لحساب الموظف العادي لعرض ملفه الشخصي)</span>
        </label>
        <input type="hidden" name="employee_id" id="{{ $prefix }}_employee_id" value="">
        <div id="{{ $prefix }}_emp_selected" class="hidden mb-1.5 flex items-center justify-between gap-2 bg-primary/5 border border-primary/25 rounded px-2.5 py-1.5 text-xs">
            <span id="{{ $prefix }}_emp_selected_label" class="font-bold text-primary truncate"></span>
            <x-button onclick="clearEmployeeSelection('{{ $prefix }}')" variant="ghost" size="xs" class="text-rose-600 hover:text-rose-800 hover:bg-transparent px-0 py-0 shrink-0" icon="fa-solid fa-xmark ml-0.5">
                إلغاء الربط
            </x-button>
        </div>
        <div class="relative">
            <input type="text" id="{{ $prefix }}_emp_search" autocomplete="off"
                   placeholder="ابحث بالاسم أو الرقم الوظيفي (حرفان على الأقل)..."
                   oninput="handleEmployeeSearchInput('{{ $prefix }}', this.value)"
                   class="w-full bg-white border border-slate-300 rounded pr-7 pl-2.5 py-1.5 text-xs focus:border-primary focus:outline-none">
            <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
        </div>
        <div id="{{ $prefix }}_emp_results" class="hidden absolute z-30 left-0 right-0 mt-1 bg-white border border-slate-300 rounded-md shadow-lg max-h-48 overflow-y-auto no-scrollbar divide-y divide-slate-100 text-xs"></div>
    </div>

    <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1 border-t border-slate-100">
        <div>
            <label for="{{ $prefix }}_session_timeout_minutes" class="block text-compact font-bold text-slate-600 mb-1">مهلة الجلسة (بالدقائق — اختياري)</label>
            <input type="number" name="session_timeout_minutes" id="{{ $prefix }}_session_timeout_minutes"
                   min="1" max="1440" placeholder="افتراضي النظام"
                   class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs font-mono focus:border-primary focus:outline-none">
        </div>
        <div class="flex flex-col justify-end gap-1.5 pb-1">
            <label for="{{ $prefix }}_force_password_change" class="inline-flex items-center gap-2 cursor-pointer">
                <input type="hidden" name="force_password_change" value="0">
                <input type="checkbox" name="force_password_change" value="1" id="{{ $prefix }}_force_password_change" class="rounded text-primary focus:ring-primary">
                <span class="font-bold text-slate-700 text-xs">إلزام تغيير كلمة المرور عند الدخول</span>
            </label>
            <div class="flex items-center gap-2">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(!$isEdit) id="{{ $prefix }}_is_active" class="rounded text-primary focus:ring-primary">
                <label for="{{ $prefix }}_is_active" class="font-bold text-slate-700 text-xs cursor-pointer">حساب نشط</label>
            </div>
        </div>
    </div>
</div>
