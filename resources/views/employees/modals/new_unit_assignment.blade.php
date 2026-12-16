<x-modal id="modal-unit-assignment" title="تسجيل انتقال / وحدة تنظيمية (يعمل_في)" titleId="unit_modal_title" icon="fa-solid fa-sitemap" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-md">
        <form id="form-unit-assignment" method="POST" action="{{ route('employees.units.store', $employee->employee_id) }}" data-live-form="employees" data-live-modal="modal-unit-assignment" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="_method" id="unit_form_method" value="POST">

            <x-form.select name="organizational_unit_id" id="unit_modal_org_id" label="الوحدة التنظيمية (الكلية / القسم / المركز)" required placeholder="-- اختر الوحدة التنظيمية --" class="font-bold">
                @foreach($unitHierarchyOptions ?? [] as $opt)
                    <option value="{{ $opt['id'] }}" title="{{ $opt['full_path'] }}">
                        {{ $opt['depth'] <= 2 ? $opt['name'].' (عام)' : $opt['indented_label'] }}
                    </option>
                @endforeach
            </x-form.select>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.input type="date" name="start_date" id="unit_modal_start_date" label="تاريخ البدء" required :value="date('Y-m-d')" class="font-mono" />
                <x-form.input type="date" name="end_date" id="unit_modal_end_date" label="تاريخ الانتهاء" class="font-mono" />
            </div>

            <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                <input type="checkbox" name="is_primary_unit" id="unit_modal_is_primary" value="1" checked class="rounded text-primary">
                <span>وحدة تنظيمية أساسية للكادر</span>
            </label>

            <x-modal-footer closeId="modal-unit-assignment" submitLabel="حفظ الحركة" submitIcon="" />
        </form>
</x-modal>
