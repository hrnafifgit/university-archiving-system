{{-- 1. الوحدات التنظيمية (إضافة + تعديل) --}}
<x-modal id="modal-add-unit" title="إضافة وحدة تنظيمية جديدة" icon="fa-solid fa-sitemap">
    <form method="POST" action="{{ route('master_data.units.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">اسم الوحدة بالعربية *</label>
                <input type="text" name="unit_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">الاسم بالإنجليزية</label>
                <input type="text" name="unit_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">الكود الفريد *</label>
                <input type="text" name="unit_code" required placeholder="FAC_ENG" class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">نوع الوحدة *</label>
                <select name="unit_type_id" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                    @foreach(($activeUnitTypes ?? $unitTypes ?? collect())->where('type_code', '!=', 'university') as $ut)
                        <option value="{{ $ut->unit_type_id }}" data-code="{{ $ut->type_code }}" @selected($ut->type_code === 'faculty')>{{ $ut->type_name_ar }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div>
            <label class="block font-bold text-slate-700 mb-1">يتبع للوحدة العليا</label>
            <select name="parent_unit_id" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                @foreach($allUnitHierarchyOptions ?? [] as $opt)
                    <option value="{{ $opt['id'] }}" title="{{ $opt['full_path'] }}">
                        {{ $opt['depth'] === 1 ? $opt['name'].' (الجذر)' : $opt['indented_label'] }}
                    </option>
                @endforeach
            </select>
        </div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary">
            <span>وحدة تنظيمية نشطة ومفعلة</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-unit')" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ الوحدة</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-unit" title="تعديل بيانات الوحدة التنظيمية" icon="fa-solid fa-pen">
    <form id="form-edit-unit" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">اسم الوحدة بالعربية *</label>
                <input type="text" name="unit_name_ar" id="edit_unit_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">الاسم بالإنجليزية</label>
                <input type="text" name="unit_name_en" id="edit_unit_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">الكود الفريد *</label>
                <input type="text" name="unit_code" id="edit_unit_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">نوع الوحدة *</label>
                <select name="unit_type_id" id="edit_unit_type_id" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                    @foreach(($unitTypes ?? collect()) as $ut)
                        <option value="{{ $ut->unit_type_id }}" data-code="{{ $ut->type_code }}">{{ $ut->type_name_ar }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div>
            <label class="block font-bold text-slate-700 mb-1">يتبع للوحدة العليا</label>
            <select name="parent_unit_id" id="edit_unit_parent_id" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="">-- مستوى جذري --</option>
                @foreach($allUnitHierarchyOptions ?? [] as $opt)
                    <option value="{{ $opt['id'] }}" title="{{ $opt['full_path'] }}">
                        {{ $opt['depth'] === 1 ? $opt['name'].' (الجذر)' : $opt['indented_label'] }}
                    </option>
                @endforeach
            </select>
        </div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" id="edit_unit_is_active" value="1" class="rounded text-primary">
            <span>وحدة تنظيمية نشطة ومفعلة</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-unit')" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 1.5 أنواع الوحدات التنظيمية --}}
<x-modal id="modal-add-unittype" title="إضافة نوع وحدة تنظيمية جديد" icon="fa-solid fa-tags">
    <form method="POST" action="{{ route('master_data.unit_types.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">الرمز البرمجي (بالإنجليزية) *</label>
                <input type="text" name="type_code" required placeholder="deanery" class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono lowercase">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">الترتيب</label>
                <input type="number" name="sort_order" value="10" min="0" max="999" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">الاسم بالعربية *</label>
                <input type="text" name="type_name_ar" required placeholder="عمادة / شعبة..." class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">الاسم بالإنجليزية</label>
                <input type="text" name="type_name_en" placeholder="Deanery" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
        </div>
        <div class="flex flex-wrap gap-4 pt-1">
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="hidden" name="is_top_branch" value="0">
                <input type="checkbox" name="is_top_branch" value="1" class="rounded text-primary">
                <span>يُعد جهة عليا في الفلاتر والتقارير</span>
            </label>
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary">
                <span>مفعل</span>
            </label>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-unittype')" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ النوع</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-unittype" title="تعديل نوع الوحدة التنظيمية" icon="fa-solid fa-tags">
    <form id="form-edit-unittype" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">الرمز البرمجي *</label>
                <input type="text" name="type_code" id="edit_unittype_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono lowercase">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">الترتيب</label>
                <input type="number" name="sort_order" id="edit_unittype_sort_order" min="0" max="999" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">الاسم بالعربية *</label>
                <input type="text" name="type_name_ar" id="edit_unittype_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">الاسم بالإنجليزية</label>
                <input type="text" name="type_name_en" id="edit_unittype_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
            </div>
        </div>
        <div class="flex flex-wrap gap-4 pt-1">
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="hidden" name="is_top_branch" value="0">
                <input type="checkbox" name="is_top_branch" id="edit_unittype_is_top_branch" value="1" class="rounded text-primary">
                <span>يُعد جهة عليا في الفلاتر والتقارير</span>
            </label>
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" id="edit_unittype_is_active" value="1" class="rounded text-primary">
                <span>مفعل</span>
            </label>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-unittype')" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث النوع</button>
        </div>
    </form>
</x-modal>

{{-- 2. الرتب العلمية --}}
<x-modal id="modal-add-rank" title="إضافة رتبة علمية جديدة">
    <form method="POST" action="{{ route('master_data.ranks.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">الرمز *</label><input type="text" name="rank_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
            <div><label class="block font-bold mb-1">الترتيب *</label><input type="number" name="rank_order" value="1" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div><label class="block font-bold mb-1">الاسم بالعربية *</label><input type="text" name="rank_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="rank_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-rank')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-rank" title="تعديل الرتبة العلمية">
    <form id="form-edit-rank" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">الرمز *</label><input type="text" name="rank_code" id="edit_rank_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
            <div><label class="block font-bold mb-1">الترتيب *</label><input type="number" name="rank_order" id="edit_rank_order" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div><label class="block font-bold mb-1">الاسم بالعربية *</label><input type="text" name="rank_name_ar" id="edit_rank_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="rank_name_en" id="edit_rank_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-rank')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 3. الدرجات الوظيفية --}}
<x-modal id="modal-add-grade" title="إضافة درجة وظيفية">
    <form method="POST" action="{{ route('master_data.grades.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="grade_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">اسم الدرجة بالعربية *</label><input type="text" name="grade_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="grade_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div><label class="block font-bold mb-1">الوصف</label><input type="text" name="description" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-grade')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-grade" title="تعديل الدرجة الوظيفية">
    <form id="form-edit-grade" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="grade_code" id="edit_grade_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">اسم الدرجة بالعربية *</label><input type="text" name="grade_name_ar" id="edit_grade_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="grade_name_en" id="edit_grade_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div><label class="block font-bold mb-1">الوصف</label><input type="text" name="description" id="edit_grade_description" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-grade')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 4. الحالات الوظيفية --}}
<x-modal id="modal-add-status" title="إضافة حالة وظيفية">
    <form method="POST" action="{{ route('master_data.statuses.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="status_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">اسم الحالة بالعربية *</label><input type="text" name="status_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="status_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div>
            <label class="block font-bold mb-1">التصنيف الإحصائي *</label>
            <select name="is_active_status" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="1">على رأس العمل (نشط)</option>
                <option value="0">خارج رأس العمل / متوقف</option>
            </select>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-status')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-status" title="تعديل الحالة الوظيفية">
    <form id="form-edit-status" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="status_code" id="edit_status_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">اسم الحالة بالعربية *</label><input type="text" name="status_name_ar" id="edit_status_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="status_name_en" id="edit_status_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div>
            <label class="block font-bold mb-1">التصنيف الإحصائي *</label>
            <select name="is_active_status" id="edit_status_is_active" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="1">على رأس العمل (نشط)</option>
                <option value="0">خارج رأس العمل / متوقف</option>
            </select>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-status')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 5. أنواع الوثائق --}}
<x-modal id="modal-add-doctype" title="إضافة نوع وثيقة">
    <form method="POST" action="{{ route('master_data.doctypes.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="type_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">الاسم بالعربية *</label><input type="text" name="type_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="type_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div>
            <label class="block font-bold mb-1">النطاق *</label>
            <select name="applies_to" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="employee">ملف الكادر</option>
                <option value="qualification">المؤهل العلمي</option>
                <option value="decision">القرارات الإدارية</option>
                <option value="employment">التكليف الوظيفي</option>
                <option value="general">عام</option>
            </select>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="checkbox" name="is_required_by_default" value="1" class="rounded text-primary">
                <span>وثيقة إلزامية افتراضياً</span>
            </label>
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary">
                <span>نوع مفعل</span>
            </label>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-doctype')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-doctype" title="تعديل نوع الوثيقة">
    <form id="form-edit-doctype" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="type_code" id="edit_doctype_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">الاسم بالعربية *</label><input type="text" name="type_name_ar" id="edit_doctype_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="type_name_en" id="edit_doctype_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div>
            <label class="block font-bold mb-1">النطاق *</label>
            <select name="applies_to" id="edit_doctype_applies_to" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="employee">ملف الكادر</option>
                <option value="qualification">المؤهل العلمي</option>
                <option value="decision">القرارات الإدارية</option>
                <option value="employment">التكليف الوظيفي</option>
                <option value="general">عام</option>
            </select>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="hidden" name="is_required_by_default" value="0">
                <input type="checkbox" name="is_required_by_default" id="edit_doctype_is_required" value="1" class="rounded text-primary">
                <span>وثيقة إلزامية افتراضياً</span>
            </label>
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" id="edit_doctype_is_active" value="1" class="rounded text-primary">
                <span>نوع مفعل</span>
            </label>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-doctype')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 6. المسميات الوظيفية --}}
<x-modal id="modal-add-jobtitle" title="إضافة مسمى وظيفي">
    <form method="POST" action="{{ route('master_data.jobtitles.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">المسمى بالعربية *</label><input type="text" name="title_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">المسمى بالإنجليزية</label><input type="text" name="title_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary">
            <span>مفعل</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-jobtitle')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-jobtitle" title="تعديل المسمى الوظيفي">
    <form id="form-edit-jobtitle" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">المسمى بالعربية *</label><input type="text" name="title_name_ar" id="edit_jobtitle_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">المسمى بالإنجليزية</label><input type="text" name="title_name_en" id="edit_jobtitle_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" id="edit_jobtitle_is_active" value="1" class="rounded text-primary">
            <span>مفعل</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-jobtitle')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- المواقف الوظيفية --}}
<x-modal id="modal-add-position" title="إضافة موقف وظيفي">
    <form method="POST" action="{{ route('master_data.positions.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="position_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div><label class="block font-bold mb-1">الاسم بالعربية *</label><input type="text" name="position_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="position_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary">
            <span>مفعل</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-position')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-position" title="تعديل الموقف الوظيفي">
    <form id="form-edit-position" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="position_code" id="edit_position_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div><label class="block font-bold mb-1">الاسم بالعربية *</label><input type="text" name="position_name_ar" id="edit_position_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="position_name_en" id="edit_position_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" id="edit_position_is_active" value="1" class="rounded text-primary">
            <span>مفعل</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-position')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- حالات كشف الراتب --}}
<x-modal id="modal-add-payrollstatus" title="إضافة حالة كشف راتب">
    <form method="POST" action="{{ route('master_data.payroll_statuses.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="status_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div><label class="block font-bold mb-1">اسم الحالة *</label><input type="text" name="status_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div>
            <label class="block font-bold mb-1">النطاق *</label>
            <select name="scope" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="all">الجميع</option>
                <option value="academic">أكاديمي</option>
                <option value="administrative">إداري</option>
            </select>
        </div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary">
            <span>مفعل</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-payrollstatus')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-payrollstatus" title="تعديل حالة كشف الراتب">
    <form id="form-edit-payrollstatus" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="status_code" id="edit_ps_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div><label class="block font-bold mb-1">اسم الحالة *</label><input type="text" name="status_name_ar" id="edit_ps_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div>
            <label class="block font-bold mb-1">النطاق *</label>
            <select name="scope" id="edit_ps_scope" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="all">الجميع</option>
                <option value="academic">أكاديمي</option>
                <option value="administrative">إداري</option>
            </select>
        </div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" id="edit_ps_is_active" value="1" class="rounded text-primary">
            <span>مفعل</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-payrollstatus')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 7. أنواع القرارات --}}
<x-modal id="modal-add-decisiontype" title="إضافة نوع قرار إداري">
    <form method="POST" action="{{ route('master_data.decisiontypes.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="type_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">الاسم بالعربية *</label><input type="text" name="type_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="type_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="checkbox" name="requires_end_date" value="1" class="rounded text-primary">
                <span>يتطلب تاريخ انتهاء سريان</span>
            </label>
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary">
                <span>مفعل</span>
            </label>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-decisiontype')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-decisiontype" title="تعديل نوع القرار الإداري">
    <form id="form-edit-decisiontype" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="type_code" id="edit_decisiontype_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">الاسم بالعربية *</label><input type="text" name="type_name_ar" id="edit_decisiontype_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="type_name_en" id="edit_decisiontype_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="hidden" name="requires_end_date" value="0">
                <input type="checkbox" name="requires_end_date" id="edit_decisiontype_requires_end_date" value="1" class="rounded text-primary">
                <span>يتطلب تاريخ انتهاء سريان</span>
            </label>
            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" id="edit_decisiontype_is_active" value="1" class="rounded text-primary">
                <span>مفعل</span>
            </label>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-decisiontype')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 8. الجامعات --}}
<x-modal id="modal-add-university" title="إضافة جامعة جديدة">
    <form method="POST" action="{{ route('master_data.universities.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">اسم الجامعة *</label><input type="text" name="university_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div>
            <label class="block font-bold mb-1">الدولة</label>
            <select name="country_id" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="">-- غير محددة --</option>
                @foreach($countries as $c)
                    <option value="{{ $c->country_id }}">{{ $c->country_name_ar }}</option>
                @endforeach
            </select>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-university')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-university" title="تعديل بيانات الجامعة">
    <form id="form-edit-university" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">اسم الجامعة *</label><input type="text" name="university_name_ar" id="edit_university_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div>
            <label class="block font-bold mb-1">الدولة</label>
            <select name="country_id" id="edit_university_country_id" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                <option value="">-- غير محددة --</option>
                @foreach($countries as $c)
                    <option value="{{ $c->country_id }}">{{ $c->country_name_ar }}</option>
                @endforeach
            </select>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-university')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 9. التخصصات العلمية --}}
<x-modal id="modal-add-specialization" title="إضافة تخصص علمي">
    <form method="POST" action="{{ route('master_data.specializations.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">اسم التخصص بالعربية *</label><input type="text" name="specialization_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="specialization_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold mb-1">النوع *</label>
                <select name="specialization_type" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                    <option value="general">تخصص عام</option>
                    <option value="sub">تخصص دقيق</option>
                </select>
            </div>
            <div>
                <label class="block font-bold mb-1">التخصص الرئيسي</label>
                <select name="parent_specialization_id" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                    <option value="">-- لا يوجد (رئيسي) --</option>
                    @foreach($generalSpecializations as $ps)
                        <option value="{{ $ps->specialization_id }}">{{ $ps->specialization_name_ar }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary">
            <span>مفعل</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-specialization')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-specialization" title="تعديل التخصص العلمي">
    <form id="form-edit-specialization" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">اسم التخصص بالعربية *</label><input type="text" name="specialization_name_ar" id="edit_spec_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">الاسم بالإنجليزية</label><input type="text" name="specialization_name_en" id="edit_spec_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold mb-1">النوع *</label>
                <select name="specialization_type" id="edit_spec_type" required class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                    <option value="general">تخصص عام</option>
                    <option value="sub">تخصص دقيق</option>
                </select>
            </div>
            <div>
                <label class="block font-bold mb-1">التخصص الرئيسي</label>
                <select name="parent_specialization_id" id="edit_spec_parent_id" class="w-full border border-slate-300 rounded px-2.5 py-1.5">
                    <option value="">-- لا يوجد (رئيسي) --</option>
                    @foreach($generalSpecializations as $ps)
                        <option value="{{ $ps->specialization_id }}">{{ $ps->specialization_name_ar }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" id="edit_spec_is_active" value="1" class="rounded text-primary">
            <span>مفعل</span>
        </label>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-specialization')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 10. المستويات العلمية --}}
<x-modal id="modal-add-quallevel" title="إضافة مستوى علمي">
    <form method="POST" action="{{ route('master_data.quallevels.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="level_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
            <div><label class="block font-bold mb-1">الترتيب *</label><input type="number" name="level_order" value="1" min="1" max="50" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div><label class="block font-bold mb-1">المستوى بالعربية *</label><input type="text" name="level_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">المستوى بالإنجليزية</label><input type="text" name="level_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-quallevel')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-quallevel" title="تعديل المستوى العلمي">
    <form id="form-edit-quallevel" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">الكود *</label><input type="text" name="level_code" id="edit_quallevel_code" required class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
            <div><label class="block font-bold mb-1">الترتيب *</label><input type="number" name="level_order" id="edit_quallevel_order" min="1" max="50" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        </div>
        <div><label class="block font-bold mb-1">المستوى بالعربية *</label><input type="text" name="level_name_ar" id="edit_quallevel_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div><label class="block font-bold mb-1">المستوى بالإنجليزية</label><input type="text" name="level_name_en" id="edit_quallevel_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-quallevel')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>

{{-- 11. الدول والجنسيات --}}
<x-modal id="modal-add-country" title="إضافة دولة جديدة" icon="fa-solid fa-earth-americas">
    <form method="POST" action="{{ route('master_data.countries.store') }}" class="p-4 space-y-3 text-xs">
        @csrf
        <div><label class="block font-bold mb-1">اسم الدولة بالعربية *</label><input type="text" name="country_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">اسم الدولة بالإنجليزية</label><input type="text" name="country_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">رمز ISO (حرفان)</label><input type="text" name="iso_code" maxlength="2" placeholder="YE" class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-add-country')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">حفظ</button>
        </div>
    </form>
</x-modal>

<x-modal id="modal-edit-country" title="تعديل بيانات الدولة" icon="fa-solid fa-earth-americas">
    <form id="form-edit-country" method="POST" action="" class="p-4 space-y-3 text-xs">
        @csrf @method('PUT')
        <div><label class="block font-bold mb-1">اسم الدولة بالعربية *</label><input type="text" name="country_name_ar" id="edit_country_name_ar" required class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><label class="block font-bold mb-1">اسم الدولة بالإنجليزية</label><input type="text" name="country_name_en" id="edit_country_name_en" class="w-full border border-slate-300 rounded px-2.5 py-1.5"></div>
            <div><label class="block font-bold mb-1">رمز ISO (حرفان)</label><input type="text" name="iso_code" id="edit_country_iso_code" maxlength="2" class="w-full border border-slate-300 rounded px-2.5 py-1.5 font-mono uppercase"></div>
        </div>
        <div class="modal-footer pt-3 flex justify-end gap-2 border-t border-slate-200">
            <button type="button" onclick="closeModal('modal-edit-country')" class="px-3 py-1.5 rounded bg-slate-100 font-bold cursor-pointer">إلغاء</button>
            <button type="submit" class="px-4 py-1.5 rounded bg-primary text-white font-bold cursor-pointer">تحديث</button>
        </div>
    </form>
</x-modal>
