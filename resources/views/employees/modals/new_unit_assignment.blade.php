<x-modal id="modal-unit-assignment" title="تسجيل انتقال / وحدة تنظيمية (يعمل_في)" titleId="unit_modal_title" icon="fa-solid fa-sitemap" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-md" :staticBackdrop="true">
        <form id="form-unit-assignment" method="POST" action="{{ route('employees.units.store', $employee->employee_id) }}" data-live-form="employees" data-live-modal="modal-unit-assignment" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="_method" id="unit_form_method" value="POST">

            <div class="space-y-1">
                <label class="block text-compact font-bold text-slate-700">الوحدة التنظيمية (الكلية / القسم / الوحدة الفرعية) <span class="text-rose-600">*</span></label>
                <x-unit-tree-dropdown
                    id="unit_modal_org_tree"
                    name="organizational_unit_id"
                    :options="$unitHierarchyOptions ?? []"
                    required
                    placeholder="-- اختر الوحدة التنظيمية من الشجرة --"
                    inputClass="uas-control w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 text-xs text-slate-800 focus:outline-none focus:bg-white focus:border-primary transition-colors" />
            </div>

            <x-form.input type="date" name="start_date" id="unit_modal_start_date" label="تاريخ البدء" required :value="date('Y-m-d')" class="font-mono" />

            <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                <input type="checkbox" name="is_primary_unit" id="unit_modal_is_primary" value="1" checked class="rounded text-primary">
                <span>وحدة تنظيمية أساسية للكادر</span>
            </label>

            <x-modal-footer closeId="modal-unit-assignment" submitLabel="حفظ الحركة" submitIcon="" />
        </form>
</x-modal>
