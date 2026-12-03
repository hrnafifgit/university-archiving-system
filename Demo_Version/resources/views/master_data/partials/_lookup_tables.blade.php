@php
    $appliesLabels = [
        'employee' => 'ملف الكادر',
        'qualification' => 'المؤهل العلمي',
        'decision' => 'القرارات الإدارية',
        'employment' => 'التكليف الوظيفي',
        'general' => 'عام',
    ];
@endphp

{{-- 1.5 أنواع الوحدات التنظيمية --}}
<div id="md-panel-unit_types" data-tab-panel="unit_types" class="{{ $tab === 'unit_types' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">أنواع الوحدات التنظيمية</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-unittype')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة نوع وحدة</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse(($unitTypes ?? collect()) as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->type_name_ar }}</span>
                    <div class="flex items-center gap-1">
                        <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">{{ $item->type_code }}</span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>
                        {{ $item->is_top_branch ? 'جهة عليا' : 'وحدة فرعية' }}
                        • {{ (int) ($item->organizational_units_count ?? 0) }} وحدة
                    </span>
                    <div class="inline-flex items-center gap-1">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.unit_types.update', $item->unit_type_id) }}" data-payload='@json($item)' onclick="openEditUnitType(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete') && $item->type_code !== 'university')
                            <form method="POST" action="{{ route('master_data.unit_types.destroy', $item->unit_type_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد أنواع وحدات مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الرمز</th>
                    <th class="px-3 py-2">النوع بالعربية</th>
                    <th class="px-3 py-2">النوع بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">التصنيف</th>
                    <th class="px-3 py-2 text-center">الوحدات</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse(($unitTypes ?? collect()) as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono">{{ $item->type_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->type_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->type_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_top_branch ? 'جهة عليا' : 'وحدة فرعية'" :tone="$item->is_top_branch ? 'info' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center font-mono">{{ (int) ($item->organizational_units_count ?? 0) }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.unit_types.update', $item->unit_type_id) }}" data-payload='@json($item)' onclick="openEditUnitType(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete') && $item->type_code !== 'university')
                                <form method="POST" action="{{ route('master_data.unit_types.destroy', $item->unit_type_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="7" title="لا توجد أنواع وحدات مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 2. الرتب العلمية --}}
<div id="md-panel-ranks" data-tab-panel="ranks" class="{{ $tab === 'ranks' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">الرتب الأكاديمية</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-rank')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة رتبة</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($ranks as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->rank_name_ar }}</span>
                    <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">#{{ $item->rank_order }} • {{ $item->rank_code }}</span>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->rank_name_en ?: '—' }}</span>
                    <div class="inline-flex items-center gap-1">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.ranks.update', $item->academic_rank_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-rank', 'modal-edit-rank', {rank_code:'edit_rank_code', rank_name_ar:'edit_rank_name_ar', rank_name_en:'edit_rank_name_en', rank_order:'edit_rank_order'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.ranks.destroy', $item->academic_rank_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد رتب مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الترتيب</th>
                    <th class="px-3 py-2">الرمز</th>
                    <th class="px-3 py-2">الاسم بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($ranks as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono font-bold">{{ $item->rank_order }}</td>
                        <td class="px-3 py-2 font-mono">{{ $item->rank_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->rank_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->rank_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.ranks.update', $item->academic_rank_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-rank', 'modal-edit-rank', {rank_code:'edit_rank_code', rank_name_ar:'edit_rank_name_ar', rank_name_en:'edit_rank_name_en', rank_order:'edit_rank_order'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.ranks.destroy', $item->academic_rank_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="5" title="لا توجد رتب مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 3. الدرجات الوظيفية --}}
<div id="md-panel-grades" data-tab-panel="grades" class="{{ $tab === 'grades' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">الدرجات الوظيفية (الخدمة المدنية)</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-grade')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة درجة</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($grades as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->grade_name_ar }}</span>
                    <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">{{ $item->grade_code }}</span>
                </div>
                @if($item->grade_name_en)
                    <div class="text-[11px] text-slate-500 font-mono">{{ $item->grade_name_en }}</div>
                @endif
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->description ?: '—' }}</span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.grades.update', $item->job_grade_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-grade', 'modal-edit-grade', {grade_code:'edit_grade_code', grade_name_ar:'edit_grade_name_ar', grade_name_en:'edit_grade_name_en', description:'edit_grade_description'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.grades.destroy', $item->job_grade_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد درجات وظيفية</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">المسمى بالعربية</th>
                    <th class="px-3 py-2">المسمى بالإنجليزية</th>
                    <th class="px-3 py-2">الوصف</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($grades as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono">{{ $item->grade_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->grade_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->grade_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->description ?: '—' }}</td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.grades.update', $item->job_grade_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-grade', 'modal-edit-grade', {grade_code:'edit_grade_code', grade_name_ar:'edit_grade_name_ar', grade_name_en:'edit_grade_name_en', description:'edit_grade_description'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.grades.destroy', $item->job_grade_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="5" title="لا توجد درجات وظيفية" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 4. الحالات الوظيفية --}}
<div id="md-panel-statuses" data-tab-panel="statuses" class="{{ $tab === 'statuses' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">الحالات الوظيفية</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-status')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة حالة</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($statuses as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->status_name_ar }}</span>
                    <x-status-badge :label="$item->is_active_status ? 'نشط' : 'غير نشط'" :tone="$item->is_active_status ? 'success' : 'neutral'" />
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span class="font-mono">{{ $item->status_code }}{{ $item->status_name_en ? ' • ' . $item->status_name_en : '' }}</span>
                    <div class="inline-flex items-center gap-1">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.statuses.update', $item->employment_status_id) }}" data-payload='@json($item)' onclick="openEditStatus(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.statuses.destroy', $item->employment_status_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد حالات مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">اسم الحالة بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">تُحتسب ضمن رأس العمل</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($statuses as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono">{{ $item->status_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->status_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->status_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_active_status ? 'نعم (نشط)' : 'لا (غير نشط)'" :tone="$item->is_active_status ? 'success' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.statuses.update', $item->employment_status_id) }}" data-payload='@json($item)' onclick="openEditStatus(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.statuses.destroy', $item->employment_status_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="5" title="لا توجد حالات مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 5. المواقف الوظيفية (جديد وفق المخطط) --}}
<div id="md-panel-job_positions" data-tab-panel="job_positions" class="{{ $tab === 'job_positions' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">المواقف الوظيفية</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-position')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة موقف</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($jobPositions as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->position_name_ar }}</span>
                    <div class="flex items-center gap-1.5">
                        <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">{{ $item->position_code }}</span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->position_name_en ?: '—' }}</span>
                    <div class="inline-flex items-center gap-1">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.positions.update', $item->job_position_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-position', 'modal-edit-position', {position_code:'edit_position_code', position_name_ar:'edit_position_name_ar', position_name_en:'edit_position_name_en', is_active:'edit_position_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.positions.destroy', $item->job_position_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد مواقف وظيفية مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">المسمى بالعربية</th>
                    <th class="px-3 py-2">المسمى بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($jobPositions as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono">{{ $item->position_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->position_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->position_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.positions.update', $item->job_position_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-position', 'modal-edit-position', {position_code:'edit_position_code', position_name_ar:'edit_position_name_ar', position_name_en:'edit_position_name_en', is_active:'edit_position_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.positions.destroy', $item->job_position_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="5" title="لا توجد مواقف وظيفية مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 6. حالات كشف الراتب (جديد وفق المخطط) --}}
<div id="md-panel-payroll_statuses" data-tab-panel="payroll_statuses" class="{{ $tab === 'payroll_statuses' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">حالات كشف الراتب</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-payrollstatus')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة حالة راتب</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($payrollStatuses as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->status_name_ar }}</span>
                    <div class="flex items-center gap-1.5">
                        <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">{{ $item->status_code }}</span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>النطاق: {{ $item->scope === 'academic' ? 'أكاديمي' : ($item->scope === 'administrative' ? 'إداري' : 'الجميع') }}</span>
                    <div class="inline-flex items-center gap-1">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.payroll_statuses.update', $item->payroll_status_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-payrollstatus', 'modal-edit-payrollstatus', {status_code:'edit_ps_code', status_name_ar:'edit_ps_name_ar', scope:'edit_ps_scope', is_active:'edit_ps_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.payroll_statuses.destroy', $item->payroll_status_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد حالات كشف راتب مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">الحالة</th>
                    <th class="px-3 py-2">النطاق</th>
                    <th class="px-3 py-2 text-center">مفعلة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($payrollStatuses as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono">{{ $item->status_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->status_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ $item->scope === 'academic' ? 'أكاديمي' : ($item->scope === 'administrative' ? 'إداري' : 'الجميع') }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.payroll_statuses.update', $item->payroll_status_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-payrollstatus', 'modal-edit-payrollstatus', {status_code:'edit_ps_code', status_name_ar:'edit_ps_name_ar', scope:'edit_ps_scope', is_active:'edit_ps_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.payroll_statuses.destroy', $item->payroll_status_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="5" title="لا توجد حالات كشف راتب مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 7. أنواع الوثائق --}}
<div id="md-panel-doc_types" data-tab-panel="doc_types" class="{{ $tab === 'doc_types' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">أنواع الوثائق الأرشيفية</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-doctype')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة نوع وثيقة</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($documentTypes as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->type_name_ar }}</span>
                    <div class="flex items-center gap-1">
                        @if($item->is_required_by_default)
                            <x-status-badge label="إلزامي" tone="amber" />
                        @endif
                        <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">{{ $item->type_code }}</span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $appliesLabels[$item->applies_to] ?? $item->applies_to }}{{ $item->type_name_en ? ' • ' . $item->type_name_en : '' }}</span>
                    <div class="inline-flex items-center gap-1">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.doctypes.update', $item->document_type_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-doctype', 'modal-edit-doctype', {type_code:'edit_doctype_code', type_name_ar:'edit_doctype_name_ar', type_name_en:'edit_doctype_name_en', applies_to:'edit_doctype_applies_to', is_required_by_default:'edit_doctype_is_required', is_active:'edit_doctype_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.doctypes.destroy', $item->document_type_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد أنواع وثائق</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">اسم النوع بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2">ينطبق على</th>
                    <th class="px-3 py-2 text-center">مطلوب افتراضياً</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($documentTypes as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono">{{ $item->type_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->type_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->type_name_en ?: '—' }}</td>
                        <td class="px-3 py-2">{{ $appliesLabels[$item->applies_to] ?? $item->applies_to }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_required_by_default ? 'نعم' : 'اختياري'" :tone="$item->is_required_by_default ? 'amber' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.doctypes.update', $item->document_type_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-doctype', 'modal-edit-doctype', {type_code:'edit_doctype_code', type_name_ar:'edit_doctype_name_ar', type_name_en:'edit_doctype_name_en', applies_to:'edit_doctype_applies_to', is_required_by_default:'edit_doctype_is_required', is_active:'edit_doctype_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.doctypes.destroy', $item->document_type_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="7" title="لا توجد أنواع وثائق" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 8. المسميات الوظيفية --}}
<div id="md-panel-job_titles" data-tab-panel="job_titles" class="{{ $tab === 'job_titles' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">المسميات الوظيفية</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-jobtitle')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة مسمى</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($jobTitles as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->title_name_ar }}</span>
                    <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->title_name_en ?: '—' }}</span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.jobtitles.update', $item->job_title_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-jobtitle', 'modal-edit-jobtitle', {title_name_ar:'edit_jobtitle_name_ar', title_name_en:'edit_jobtitle_name_en', is_active:'edit_jobtitle_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.jobtitles.destroy', $item->job_title_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد مسميات وظيفية</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">المسمى بالعربية</th>
                    <th class="px-3 py-2">المسمى بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($jobTitles as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->title_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->title_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.jobtitles.update', $item->job_title_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-jobtitle', 'modal-edit-jobtitle', {title_name_ar:'edit_jobtitle_name_ar', title_name_en:'edit_jobtitle_name_en', is_active:'edit_jobtitle_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.jobtitles.destroy', $item->job_title_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="4" title="لا توجد مسميات وظيفية" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 7. أنواع القرارات --}}
<div id="md-panel-decision_types" data-tab-panel="decision_types" class="{{ $tab === 'decision_types' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">أنواع القرارات الإدارية</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-decisiontype')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة نوع قرار</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($decisionTypes as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->type_name_ar }}</span>
                    <div class="flex items-center gap-1">
                        <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">{{ $item->type_code }}</span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->type_name_en ? $item->type_name_en . ' • ' : '' }}تاريخ انتهاء: <strong class="text-slate-700">{{ $item->requires_end_date ? 'نعم' : 'لا' }}</strong></span>
                    <div class="inline-flex items-center gap-1">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.decisiontypes.update', $item->decision_type_id) }}" data-payload='@json($item)' onclick="openEditDecisionType(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.decisiontypes.destroy', $item->decision_type_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد أنواع قرارات</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">اسم النوع بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">يتطلب تاريخ انتهاء</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($decisionTypes as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono">{{ $item->type_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->type_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->type_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->requires_end_date ? 'نعم' : 'لا'" :tone="$item->requires_end_date ? 'info' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.decisiontypes.update', $item->decision_type_id) }}" data-payload='@json($item)' onclick="openEditDecisionType(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.decisiontypes.destroy', $item->decision_type_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="6" title="لا توجد أنواع قرارات" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 8. الجامعات المانحة --}}
<div id="md-panel-universities" data-tab-panel="universities" class="{{ $tab === 'universities' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">الجامعات المانحة للمؤهلات</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-university')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة جامعة</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($universities as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="font-bold text-slate-900">{{ $item->university_name_ar }}</div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->country?->country_name_ar ?? '—' }}</span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.universities.update', $item->university_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-university', 'modal-edit-university', {university_name_ar:'edit_university_name_ar', country_id:'edit_university_country_id'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.universities.destroy', $item->university_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد جامعات مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">اسم الجامعة</th>
                    <th class="px-3 py-2">الدولة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($universities as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->university_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ $item->country?->country_name_ar ?? '—' }}</td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.universities.update', $item->university_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-university', 'modal-edit-university', {university_name_ar:'edit_university_name_ar', country_id:'edit_university_country_id'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.universities.destroy', $item->university_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="3" title="لا توجد جامعات مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 9. التخصصات العلمية --}}
<div id="md-panel-specializations" data-tab-panel="specializations" class="{{ $tab === 'specializations' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">التخصصات العلمية (العامة والدقيقة)</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-specialization')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة تخصص</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($specializations as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->specialization_name_ar }}</span>
                    <div class="flex items-center gap-1">
                        <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        <x-status-badge :label="$item->specialization_type === 'general' ? 'تخصص عام' : 'تخصص دقيق'" :tone="$item->specialization_type === 'general' ? 'info' : 'neutral'" />
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->parent?->specialization_name_ar ?? ($item->specialization_name_en ?: '—') }}</span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.specializations.update', $item->specialization_id) }}" data-payload='@json($item)' onclick="openEditSpecialization(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.specializations.destroy', $item->specialization_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد تخصصات مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">التخصص بالعربية</th>
                    <th class="px-3 py-2">التخصص بالإنجليزية</th>
                    <th class="px-3 py-2">النوع</th>
                    <th class="px-3 py-2">التخصص الرئيسي</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($specializations as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->specialization_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->specialization_name_en ?: '—' }}</td>
                        <td class="px-3 py-2">
                            <x-status-badge :label="$item->specialization_type === 'general' ? 'تخصص عام' : 'تخصص دقيق'" :tone="$item->specialization_type === 'general' ? 'info' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2">{{ $item->parent?->specialization_name_ar ?? '—' }}</td>
                        <td class="px-3 py-2 text-center">
                            <x-status-badge :label="$item->is_active ? 'مفعل' : 'معطل'" :tone="$item->is_active ? 'success' : 'neutral'" />
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.specializations.update', $item->specialization_id) }}" data-payload='@json($item)' onclick="openEditSpecialization(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.specializations.destroy', $item->specialization_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="6" title="لا توجد تخصصات مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 10. المستويات العلمية --}}
<div id="md-panel-qualification_levels" data-tab-panel="qualification_levels" class="{{ $tab === 'qualification_levels' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">المستويات العلمية للمؤهلات</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-quallevel')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة مستوى علمي</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($qualificationLevels as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->level_name_ar }}</span>
                    <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">#{{ $item->level_order }} • {{ $item->level_code }}</span>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->level_name_en ?: '—' }}</span>
                    <div class="inline-flex items-center gap-1">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.quallevels.update', $item->qualification_level_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-quallevel', 'modal-edit-quallevel', {level_code:'edit_quallevel_code', level_name_ar:'edit_quallevel_name_ar', level_name_en:'edit_quallevel_name_en', level_order:'edit_quallevel_order'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.quallevels.destroy', $item->qualification_level_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد مستويات علمية مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الترتيب</th>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">المستوى بالعربية</th>
                    <th class="px-3 py-2">المستوى بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($qualificationLevels as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono font-bold">{{ $item->level_order }}</td>
                        <td class="px-3 py-2 font-mono">{{ $item->level_code }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->level_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->level_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.quallevels.update', $item->qualification_level_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-quallevel', 'modal-edit-quallevel', {level_code:'edit_quallevel_code', level_name_ar:'edit_quallevel_name_ar', level_name_en:'edit_quallevel_name_en', level_order:'edit_quallevel_order'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.quallevels.destroy', $item->qualification_level_id) }}" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="5" title="لا توجد مستويات علمية مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 11. الدول والجنسيات --}}
<div id="md-panel-countries" data-tab-panel="countries" class="{{ $tab === 'countries' ? '' : 'hidden' }} bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">دليل الدول والجنسيات (Countries)</h3>
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
            <button type="button" onclick="openModal('modal-add-country')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة دولة</button>
        @endif
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        @forelse($countries as $item)
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900">{{ $item->country_name_ar }}</span>
                    <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded uppercase">{{ $item->iso_code ?: '—' }}</span>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $item->country_name_en ?: '—' }}</span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                            <button type="button" data-update-url="{{ route('master_data.countries.update', $item->country_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-country', 'modal-edit-country', {country_name_ar:'edit_country_name_ar', country_name_en:'edit_country_name_en', iso_code:'edit_country_iso_code'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        @endif
                        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                            <form method="POST" action="{{ route('master_data.countries.destroy', $item->country_id) }}" class="inline" onsubmit="return confirm('تأكيد حذف الدولة؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد دول مسجلة</div>
        @endforelse
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2 w-24">رمز ISO</th>
                    <th class="px-3 py-2">اسم الدولة بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($countries as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono uppercase">{{ $item->iso_code ?: '—' }}</td>
                        <td class="px-3 py-2 font-bold text-slate-800">{{ $item->country_name_ar }}</td>
                        <td class="px-3 py-2 text-slate-500">{{ $item->country_name_en ?: '—' }}</td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                                <button type="button" data-update-url="{{ route('master_data.countries.update', $item->country_id) }}" data-payload='@json($item)' onclick="openEditModalFromBtn(this, 'form-edit-country', 'modal-edit-country', {country_name_ar:'edit_country_name_ar', country_name_en:'edit_country_name_en', iso_code:'edit_country_iso_code'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            @endif
                            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                                <form method="POST" action="{{ route('master_data.countries.destroy', $item->country_id) }}" class="inline" onsubmit="return confirm('تأكيد حذف الدولة؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="4" title="لا توجد دول مسجلة" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>
