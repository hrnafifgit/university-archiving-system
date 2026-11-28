@extends('layouts.app')

@section('title', 'جامعة إب - إدارة المستخدمين والصلاحيات الهرمية')

@section('content')
<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    <!-- 1. شريط البحث والعمليات -->
    <div class="bg-white border border-slate-200 p-2 px-3 flex flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none">

        <form method="GET" action="{{ route('users.index') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1 min-w-0 text-xs flex-wrap">
            <div class="relative w-full sm:w-56 shrink-0">
                <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                       placeholder="بحث باسم المستخدم أو الكادر..."
                       class="w-full bg-slate-50 border border-slate-300 px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-8 font-medium rounded-md shadow-2xs">
                <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <select name="role_code" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs w-36">
                    <option value="">-- كافة الأدوار --</option>
                    @foreach($roles as $r)
                        <option value="{{ $r->role_code }}" {{ request('role_code') == $r->role_code ? 'selected' : '' }}>{{ $r->role_name }}</option>
                    @endforeach
                </select>

                <select name="scope_level" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs w-36">
                    <option value="">-- كافة النطاقات --</option>
                    <option value="system" {{ request('scope_level') == 'system' ? 'selected' : '' }}>نظام شامل</option>
                    <option value="university" {{ request('scope_level') == 'university' ? 'selected' : '' }}>مستوى الجامعة</option>
                    <option value="faculty" {{ request('scope_level') == 'faculty' ? 'selected' : '' }}>مستوى الكلية</option>
                    <option value="department" {{ request('scope_level') == 'department' ? 'selected' : '' }}>مستوى القسم</option>
                    <option value="self" {{ request('scope_level') == 'self' ? 'selected' : '' }}>ذاتي فقط</option>
                </select>

                <select name="status" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md shadow-2xs w-32">
                    <option value="">-- كل الحالات --</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>الحسابات النشطة</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>الحسابات المعطلة</option>
                </select>

                @if(request('search') || request('role_code') || request('scope_level') || request('status'))
                    <a href="{{ route('users.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1.5 px-2.5 rounded-md text-xs transition border border-slate-300 text-center" title="إلغاء التصفية">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </div>
        </form>

        <div class="flex flex-wrap items-center gap-1.5 justify-between xl:justify-end shrink-0 text-xs">
            <div class="flex items-center gap-1.5 font-mono text-[11px]">
                <span class="bg-slate-100 border border-slate-200 text-slate-700 px-2 py-1 rounded-md" title="إجمالي المستخدمين">الكل: <strong class="text-slate-900">{{ $stats['total_users'] }}</strong></span>
                <span class="bg-slate-50 border border-slate-200 text-slate-600 px-2 py-1 rounded-md hidden sm:inline-block" title="الحسابات النشطة">نشط: <strong class="text-slate-800">{{ $stats['active_users'] }}</strong></span>
                <span class="bg-slate-50 border border-slate-200 text-slate-500 px-2 py-1 rounded-md hidden lg:inline-block" title="الأدوار المعتمدة">أدوار: <strong class="text-slate-700">{{ $stats['total_roles'] }}</strong></span>
            </div>

            <div class="flex items-center gap-1.5">
                <button type="button" onclick="openModal('modal-role-permissions')" class="bg-slate-700 hover:bg-slate-800 text-white font-bold px-2.5 sm:px-3 py-1.5 rounded-md text-xs transition flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <i class="fa-solid fa-table-cells text-xs"></i> <span class="hidden sm:inline">مصفوفة الصلاحيات</span>
                </button>

                <button type="button" onclick="openModal('modal-create-user')" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1.5 rounded-md text-xs transition flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <i class="fa-solid fa-plus text-xs"></i> مستخدم جديد
                </button>
            </div>
        </div>

    </div>

    <!-- 2. جدول المستخدمين -->
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">
        <!-- بطاقات الهاتف -->
        <div class="md:hidden divide-y divide-slate-100">
            @forelse($users as $u)
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-mono font-bold text-slate-900 flex items-center gap-1.5">
                                <span class="truncate">{{ $u->username }}</span>
                                @if($u->username === 'admin')
                                    <span class="text-[10px] font-sans font-semibold bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded border border-slate-200">رئيسي</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-500 truncate mt-0.5">
                                @if($u->employee)
                                    <a href="{{ route('employees.show', $u->employee->employee_id) }}" class="text-primary hover:underline font-semibold" target="_blank">{{ $u->employee->full_name_ar }}</a>
                                @else
                                    <span class="text-slate-400">غير مرتبط بكادر</span>
                                @endif
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold shrink-0 border {{ $u->is_active ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                            {{ $u->is_active ? 'نشط' : 'معطل' }}
                        </span>
                    </div>

                    <div class="flex flex-wrap gap-1">
                        @foreach($u->roles as $role)
                            <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">{{ $role->role_name }}</span>
                        @endforeach
                        @if($u->directPermissions->count() > 0)
                            <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold bg-slate-50 text-slate-600 border border-slate-200">+{{ $u->directPermissions->count() }} استثنائية</span>
                        @endif
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-500 pt-1 border-t border-slate-100">
                        <span>{{ match($u->scope_level) { 'system' => 'نظام شامل', 'university' => 'الجامعة', 'faculty' => 'الكلية', 'department' => 'القسم', default => 'ذاتي' } }} · {{ $u->scopeUnit?->unit_name_ar ?? '—' }}</span>
                        <div class="flex items-center gap-1">
                            <button type="button" data-update-url="{{ route('users.update', $u->user_id) }}" data-user='@json($u->load('roles', 'directPermissions'))' onclick="openEditUserModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                            <button type="button" data-perm-url="{{ route('users.direct_permissions.update', $u->user_id) }}" data-user='@json($u)' onclick="openDirectPermModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="الصلاحيات الاستثنائية">
                                <i class="fa-solid fa-key"></i>
                            </button>
                            @if($u->username !== 'admin')
                                <form method="POST" action="{{ route('users.toggle', $u->user_id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="{{ $u->is_active ? 'تعطيل' : 'تفعيل' }}">
                                        <i class="fa-solid {{ $u->is_active ? 'fa-ban' : 'fa-check' }}"></i>
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('users.destroy', $u->user_id) }}" class="inline" onsubmit="return confirm('تأكيد حذف حساب المستخدم [{{ $u->username }}] نهائياً؟')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-10 text-center text-slate-400 font-medium px-4">
                    <i class="fa-solid fa-users text-3xl text-slate-300 mb-2 block"></i>
                    لا توجد حسابات مطابقة لمعايير البحث.
                </div>
            @endforelse
        </div>

        <!-- جدول الديسكتوب الرسمي -->
        <div class="hidden md:block flex-1 overflow-x-auto overflow-y-auto min-h-0">
            <table class="w-full table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none">
                    <tr>
                        <th class="py-2.5 px-3 w-10 text-center text-slate-500">#</th>
                        <th class="py-2.5 px-3 w-36 text-slate-900">اسم المستخدم</th>
                        <th class="py-2.5 px-3 w-44 text-slate-700">الكادر المرتبط</th>
                        <th class="py-2.5 px-3 w-44 text-slate-700">الأدوار</th>
                        <th class="py-2.5 px-3 w-28 text-slate-700">نطاق الوصول</th>
                        <th class="py-2.5 px-3 text-slate-700">الوحدة التنظيمية</th>
                        <th class="py-2.5 px-3 w-20 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-3 w-32 text-center text-slate-700">آخر دخول</th>
                        <th class="py-2.5 px-3 w-28 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800">
                    @forelse($users as $index => $u)
                        <tr class="hover:bg-slate-50/80 transition {{ $loop->iteration % 2 == 0 ? 'bg-slate-50/30' : 'bg-white' }}">
                            <td class="py-2.5 px-3 text-center text-slate-400 font-mono">{{ $loop->iteration }}</td>
                            <td class="py-2.5 px-3 font-mono font-bold text-slate-900 truncate">
                                {{ $u->username }}
                                @if($u->username === 'admin')
                                    <span class="text-[10px] font-sans font-semibold bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded border border-slate-200 mr-1">رئيسي</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 max-w-0 truncate">
                                @if($u->employee)
                                    <a href="{{ route('employees.show', $u->employee->employee_id) }}" class="text-primary hover:underline font-bold truncate block" target="_blank" title="{{ $u->employee->full_name_ar }}">
                                        {{ $u->employee->full_name_ar }}
                                    </a>
                                @else
                                    <span class="text-slate-400 font-normal">غير مرتبط</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($u->roles as $role)
                                        <span class="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200"
                                              title="{{ $role->description ?: $role->role_code }}">
                                            {{ $role->role_name }}
                                        </span>
                                    @endforeach
                                    @if($u->directPermissions->count() > 0)
                                        <span class="px-1.5 py-0.5 rounded text-[10.5px] font-medium bg-slate-50 text-slate-600 border border-slate-200" title="صلاحيات استثنائية إضافية (منح مباشر)">
                                            +{{ $u->directPermissions->count() }} استثنائية
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 whitespace-nowrap">
                                {{ match($u->scope_level) {
                                    'system'     => 'نظام شامل',
                                    'university' => 'الجامعة',
                                    'faculty'    => 'الكلية',
                                    'department' => 'القسم',
                                    default      => 'ذاتي'
                                } }}
                                @if(($u->data_domain ?? 'all') !== 'all')
                                    <span class="block text-[10px] text-slate-500 font-normal">{{ $u->data_domain_label }}</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 max-w-0 truncate overflow-hidden" title="{{ $u->scopeUnit?->unit_name_ar ?? '' }}">
                                {{ $u->scopeUnit?->unit_name_ar ?? '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[11px] font-medium border {{ $u->is_active ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                    {{ $u->is_active ? 'نشط' : 'معطل' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                {{ $u->last_login_at ? $u->last_login_at->format('Y-m-d H:i') : '—' }}
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1">
                                    <button type="button" data-update-url="{{ route('users.update', $u->user_id) }}" data-user='@json($u->load('roles', 'directPermissions'))' onclick="openEditUserModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل المستخدم والأدوار">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <button type="button" data-perm-url="{{ route('users.direct_permissions.update', $u->user_id) }}" data-user='@json($u)' onclick="openDirectPermModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="الصلاحيات الاستثنائية الإضافية (منح مباشر)">
                                        <i class="fa-solid fa-key"></i>
                                    </button>

                                    @if($u->username !== 'admin')
                                        <form method="POST" action="{{ route('users.toggle', $u->user_id) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="{{ $u->is_active ? 'تعطيل الحساب' : 'تفعيل الحساب' }}">
                                                <i class="fa-solid {{ $u->is_active ? 'fa-ban' : 'fa-check' }}"></i>
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('users.destroy', $u->user_id) }}" class="inline" onsubmit="return confirm('تأكيد حذف حساب المستخدم [{{ $u->username }}] نهائياً؟')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-400 font-medium">
                                <i class="fa-solid fa-users text-3xl text-slate-300 mb-2 block"></i>
                                لا توجد حسابات مطابقة لمعايير البحث.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- ============================================================== -->
<!-- 4. النوافذ المنبثقة: إنشاء مستخدم / تعديل مستخدم / مصفوفة الأدوار -->
<!-- ============================================================== -->

<!-- نافذة إنشاء مستخدم جديد -->
<div id="modal-create-user" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-primary text-white px-4 py-2.5 flex justify-between items-center shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-user-plus"></i> حساب جديد
            </span>
            <button type="button" onclick="closeModal('modal-create-user')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('users.store') }}" class="p-3.5 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            <input type="hidden" name="role_driven" value="1">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">اسم الدخول <span class="text-rose-600">*</span></label>
                    <input type="text" name="username" required maxlength="100" dir="ltr" autocomplete="off" placeholder="ahmed.ali"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">كلمة المرور <span class="text-rose-600">*</span></label>
                    <input type="password" name="password" required minlength="8" dir="ltr" autocomplete="new-password" placeholder="8+ أحرف وأرقام"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:border-primary focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الدور الوظيفي (يحدد الصلاحيات والنطاق تلقائياً) <span class="text-rose-600">*</span></label>
                    <select name="role_id" id="create_role_id" required onchange="syncRoleFormFields('create')" class="w-full bg-white border border-slate-300 rounded px-2.5 py-2 font-bold text-slate-800 focus:border-primary focus:outline-none">
                        <option value="">-- اختر الدور الوظيفي --</option>
                        @foreach($roles as $r)
                            @php $rProf = \App\Support\StaffConstants::ROLE_PROFILES[$r->role_code] ?? null; @endphp
                            <option value="{{ $r->role_id }}"
                                    data-role-code="{{ $r->role_code }}"
                                    data-summary="{{ $rProf['summary'] ?? $r->description }}"
                                    data-requires-unit="{{ !empty($rProf['requires_unit']) ? '1' : '0' }}"
                                    data-requires-emp="{{ !empty($rProf['requires_employee']) ? '1' : '0' }}">
                                {{ $r->role_name }}
                            </option>
                        @endforeach
                    </select>
                    <div id="create_role_summary" class="hidden mt-1.5 px-2.5 py-1.5 rounded bg-primary-surface border border-primary/20 text-primary text-[11px] font-semibold"></div>
                </div>

                <div id="create_unit_wrapper" class="sm:col-span-2 hidden">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الكلية / الوحدة التنظيمية المسندة <span class="text-rose-600">*</span></label>
                    <select name="scope_unit_id" id="create_scope_unit_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- حدد الكلية --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->organizational_unit_id }}">{{ $u->unit_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="create_emp_wrapper" class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                        ربط بملف الكادر
                        <span id="create_emp_hint" class="text-[10px] font-normal text-slate-400">(اختياري — مطلوب لحساب الموظف العادي لعرض ملفه الشخصي)</span>
                    </label>
                    <select name="employee_id" id="create_employee_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- بدون ربط --</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->employee_id }}">{{ $emp->full_name_ar }} ({{ $emp->employee_number ?? '—' }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" value="1" checked id="create_is_active" class="rounded text-primary focus:ring-primary">
                    <label for="create_is_active" class="font-bold text-slate-700 cursor-pointer">حساب نشط</label>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2.5 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-create-user')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-1.5 rounded text-xs font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded text-xs cursor-pointer">حفظ</button>
            </div>
        </form>
    </div>
</div>

<!-- نافذة تعديل مستخدم -->
<div id="modal-edit-user" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex justify-between items-center shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-user-pen"></i> تعديل الحساب
            </span>
            <button type="button" onclick="closeModal('modal-edit-user')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-edit-user" method="POST" action="" class="p-3.5 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            @method('PUT')
            <input type="hidden" name="role_driven" value="1">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">اسم الدخول <span class="text-rose-600">*</span></label>
                    <input type="text" name="username" id="edit_username" required maxlength="100" dir="ltr"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">كلمة مرور جديدة (اختياري)</label>
                    <input type="password" name="password" minlength="8" dir="ltr" autocomplete="new-password" placeholder="اتركه فارغاً للإبقاء"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:border-primary focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الدور الوظيفي (يحدد الصلاحيات والنطاق تلقائياً) <span class="text-rose-600">*</span></label>
                    <select name="role_id" id="edit_role_id" required onchange="syncRoleFormFields('edit')" class="w-full bg-white border border-slate-300 rounded px-2.5 py-2 font-bold text-slate-800 focus:border-primary focus:outline-none">
                        <option value="">-- اختر الدور الوظيفي --</option>
                        @foreach($roles as $r)
                            @php $rProf = \App\Support\StaffConstants::ROLE_PROFILES[$r->role_code] ?? null; @endphp
                            <option value="{{ $r->role_id }}"
                                    data-role-code="{{ $r->role_code }}"
                                    data-summary="{{ $rProf['summary'] ?? $r->description }}"
                                    data-requires-unit="{{ !empty($rProf['requires_unit']) ? '1' : '0' }}"
                                    data-requires-emp="{{ !empty($rProf['requires_employee']) ? '1' : '0' }}">
                                {{ $r->role_name }}
                            </option>
                        @endforeach
                    </select>
                    <div id="edit_role_summary" class="hidden mt-1.5 px-2.5 py-1.5 rounded bg-primary-surface border border-primary/20 text-primary text-[11px] font-semibold"></div>
                </div>

                <div id="edit_unit_wrapper" class="sm:col-span-2 hidden">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الكلية / الوحدة التنظيمية المسندة <span class="text-rose-600">*</span></label>
                    <select name="scope_unit_id" id="edit_scope_unit_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- حدد الكلية --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->organizational_unit_id }}">{{ $u->unit_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="edit_emp_wrapper" class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                        ربط بملف الكادر
                        <span id="edit_emp_hint" class="text-[10px] font-normal text-slate-400">(اختياري — مطلوب لحساب الموظف العادي لعرض ملفه الشخصي)</span>
                    </label>
                    <select name="employee_id" id="edit_employee_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- بدون ربط --</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->employee_id }}">{{ $emp->full_name_ar }} ({{ $emp->employee_number ?? '—' }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" value="1" id="edit_is_active" class="rounded text-primary focus:ring-primary">
                    <label for="edit_is_active" class="font-bold text-slate-700 cursor-pointer">حساب نشط</label>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2.5 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-edit-user')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-1.5 rounded text-xs font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded text-xs cursor-pointer">حفظ</button>
            </div>
        </form>
    </div>
</div>

<!-- نافذة مصفوفة الصلاحيات والأدوار -->
<div id="modal-role-permissions" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-4xl max-h-[88vh] flex flex-col overflow-hidden">
        <div class="bg-slate-800 text-white p-3 px-4 flex justify-between items-center border-b border-slate-700 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-table-cells text-slate-300"></i> مصفوفة الصلاحيات الدقيقة للأدوار
            </span>
            <button onclick="closeModal('modal-role-permissions')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>

        <div class="px-4 pt-3 pb-2 border-b border-slate-200 bg-slate-50 shrink-0">
            <div class="relative">
                <input type="text" placeholder="بحث في الشاشات أو الصلاحيات أو الرموز البرمجية..." oninput="filterPermissionCards('#modal-role-permissions', this.value)" class="w-full bg-white border border-slate-300 rounded-md pr-8 pl-3 py-1.5 text-xs focus:border-primary focus:outline-none">
                <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
            </div>
        </div>
        
        <div class="flex-1 overflow-y-auto p-3.5 sm:p-4 space-y-4 text-xs">
            @php $groupedPermissions = $permissions->groupBy(fn($p) => $p->screen_name ?: 'صلاحيات عامة'); @endphp
            @foreach($roles as $role)
                <div class="border border-slate-200 rounded-lg p-3 bg-slate-50/50">
                    <form method="POST" action="{{ route('users.role_permissions.update') }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="role_id" value="{{ $role->role_id }}">
                        
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                            <div>
                                <span class="font-bold text-slate-900 text-sm">{{ $role->role_name }}</span>
                                <span class="text-xs font-mono text-slate-500 mr-2">[{{ $role->role_code }}]</span>
                                @if($role->description)
                                    <span class="text-[11px] text-slate-500 block mt-0.5">{{ $role->description }}</span>
                                @endif
                            </div>
                            <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1 rounded text-xs transition cursor-pointer">
                                حفظ صلاحيات الدور
                            </button>
                        </div>

                        <div class="space-y-2.5 pt-1">
                            @php $rolePermIds = $role->permissions->pluck('permission_id')->toArray(); @endphp
                            @foreach($groupedPermissions as $screenName => $screenPerms)
                                <div class="perm-screen-group space-y-1.5">
                                    <div class="text-[11px] font-extrabold text-slate-800 flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        <span>{{ $screenName }}</span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2">
                                        @foreach($screenPerms as $perm)
                                            <label class="perm-item-card flex items-start gap-2 cursor-pointer bg-white p-2 rounded border border-slate-200 hover:border-slate-400" data-perm-search="{{ strtolower(($perm->screen_name ?? '') . ' ' . ($perm->operation_name ?? '') . ' ' . ($perm->description ?? '') . ' ' . $perm->permission_code) }}">
                                                <input type="checkbox" name="permissions[]" value="{{ $perm->permission_id }}" 
                                                       {{ in_array($perm->permission_id, $rolePermIds) ? 'checked' : '' }}
                                                       class="rounded text-primary focus:ring-primary mt-0.5">
                                                <div class="leading-tight min-w-0">
                                                    <span class="font-bold text-slate-800 block text-[11px]">{{ $perm->operation_name ?: $perm->permission_code }}</span>
                                                    @if($perm->description)
                                                        <span class="text-[10px] text-slate-500 block">{{ $perm->description }}</span>
                                                    @endif
                                                    <span class="text-[9.5px] font-mono text-slate-400">{{ $perm->permission_code }}</span>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </form>
                </div>
            @endforeach
        </div>

        <div class="p-3 bg-slate-100 border-t border-slate-200 flex justify-end shrink-0">
            <button type="button" onclick="closeModal('modal-role-permissions')" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold px-4 py-1.5 rounded text-xs cursor-pointer">إغلاق</button>
        </div>
    </div>
</div>

<!-- نافذة الصلاحيات الاستثنائية للمستخدم (علاقة صلاحية_استثنائية — منح إضافي فقط) -->
<div id="modal-direct-permissions" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-2xl max-h-[85vh] flex flex-col overflow-hidden">
        <div class="bg-slate-800 text-white p-3 px-4 flex justify-between items-center border-b border-slate-700 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-key text-slate-300"></i> الصلاحيات الاستثنائية الإضافية — <span id="dp_username_label" class="font-mono"></span>
            </span>
            <button type="button" onclick="closeModal('modal-direct-permissions')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-direct-permissions" method="POST" action="" class="flex-1 flex flex-col min-h-0">
            @csrf
            <div class="p-3.5 sm:p-4 space-y-3 overflow-y-auto text-xs flex-1">
                <div class="p-2.5 bg-slate-50 border border-slate-200 rounded text-slate-700 text-[11px]">
                    <i class="fa-solid fa-circle-info ml-1 text-slate-500"></i>
                    تُمنح هذه الصلاحيات كإضافة مباشرة فوق صلاحيات الدور (منح إضافي فقط).
                </div>
                <div class="relative">
                    <input type="text" placeholder="تصفية الصلاحيات..." oninput="filterPermissionCards('#modal-direct-permissions', this.value)" class="w-full bg-white border border-slate-300 rounded-md pr-8 pl-3 py-1.5 text-xs focus:border-primary focus:outline-none">
                    <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                </div>
                <div class="space-y-3" id="dp-checkboxes-container">
                    @foreach($groupedPermissions as $screenName => $screenPerms)
                        <div class="perm-screen-group space-y-1.5">
                            <div class="text-[11px] font-extrabold text-slate-800 flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                <span>{{ $screenName }}</span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                @foreach($screenPerms as $perm)
                                    <label class="perm-item-card flex items-start gap-2 cursor-pointer bg-slate-50 p-2 rounded border border-slate-200 hover:border-slate-400" data-perm-search="{{ strtolower(($perm->screen_name ?? '') . ' ' . ($perm->operation_name ?? '') . ' ' . ($perm->description ?? '') . ' ' . $perm->permission_code) }}">
                                        <input type="checkbox" name="permissions[]" value="{{ $perm->permission_id }}" class="dp-chk rounded text-primary focus:ring-primary mt-0.5">
                                        <div class="leading-tight min-w-0">
                                            <span class="font-bold text-slate-800 block text-[11px]">{{ $perm->operation_name ?: $perm->permission_code }}</span>
                                            @if($perm->description)
                                                <span class="text-[10px] text-slate-500 block">{{ $perm->description }}</span>
                                            @endif
                                            <span class="text-[9.5px] font-mono text-slate-400">{{ $perm->permission_code }}</span>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="p-3 bg-slate-100 border-t border-slate-200 flex justify-end gap-2 shrink-0">
                <button type="button" onclick="closeModal('modal-direct-permissions')" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold px-4 py-1.5 rounded text-xs cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs cursor-pointer">حفظ الصلاحيات الاستثنائية</button>
            </div>
        </form>
    </div>
</div>

<script>
    function filterPermissionCards(modalSelector, query) {
        const modal = document.querySelector(modalSelector);
        if (!modal) return;
        const q = (query || '').trim().toLowerCase();
        modal.querySelectorAll('.perm-screen-group').forEach(group => {
            let visibleInGroup = 0;
            group.querySelectorAll('.perm-item-card').forEach(card => {
                const hay = card.getAttribute('data-perm-search') || '';
                const show = q === '' || hay.includes(q);
                card.classList.toggle('hidden', !show);
                if (show) visibleInGroup++;
            });
            group.classList.toggle('hidden', visibleInGroup === 0);
        });
    }
    function openModal(id) {
        const m = document.getElementById(id);
        if (m) m.classList.remove('hidden');
    }

    function closeModal(id) {
        const m = document.getElementById(id);
        if (m) m.classList.add('hidden');
    }

    function syncRoleFormFields(prefix) {
        const selectEl = document.getElementById(prefix + '_role_id');
        const unitWrap = document.getElementById(prefix + '_unit_wrapper');
        const unitSel = document.getElementById(prefix + '_scope_unit_id');
        const summaryEl = document.getElementById(prefix + '_role_summary');
        const empHint = document.getElementById(prefix + '_emp_hint');
        const empSel = document.getElementById(prefix + '_employee_id');
        if (!selectEl) return;

        const opt = selectEl.options[selectEl.selectedIndex];
        const summary = opt ? (opt.getAttribute('data-summary') || '') : '';
        const requiresUnit = opt && opt.getAttribute('data-requires-unit') === '1';
        const requiresEmp = opt && opt.getAttribute('data-requires-emp') === '1';

        if (summaryEl) {
            summaryEl.textContent = summary;
            summaryEl.classList.toggle('hidden', summary === '');
        }
        if (unitWrap && unitSel) {
            unitWrap.classList.toggle('hidden', !requiresUnit);
            unitSel.required = !!requiresUnit;
            if (!requiresUnit) {
                unitSel.value = '';
            }
        }
        if (empHint && empSel) {
            empHint.textContent = requiresEmp
                ? '(مطلوب لهذا الدور ليعرض الموظف ملفه الشخصي)'
                : '(اختياري — لربط الحساب بملف كادر في النظام)';
            empHint.classList.toggle('text-amber-700', !!requiresEmp);
            empHint.classList.toggle('font-bold', !!requiresEmp);
        }
    }

    function openEditUserModal(btnOrUser) {
        const isEl = btnOrUser instanceof HTMLElement;
        const user = isEl ? JSON.parse(btnOrUser.getAttribute('data-user') || '{}') : btnOrUser;
        const updateUrl = isEl ? btnOrUser.getAttribute('data-update-url') : '';
        if (updateUrl) {
            document.getElementById('form-edit-user').action = updateUrl;
        }
        document.getElementById('edit_username').value = user.username || '';
        document.getElementById('edit_scope_unit_id').value = user.scope_unit_id || '';
        document.getElementById('edit_employee_id').value = user.employee_id || '';
        document.getElementById('edit_is_active').checked = !!user.is_active;

        const primaryRoleId = (user.roles && user.roles.length > 0) ? user.roles[0].role_id : '';
        const editRoleSel = document.getElementById('edit_role_id');
        if (editRoleSel) {
            editRoleSel.value = primaryRoleId;
        }
        syncRoleFormFields('edit');

        openModal('modal-edit-user');
    }

    function openDirectPermModal(btn) {
        const user = JSON.parse(btn.getAttribute('data-user') || '{}');
        const permUrl = btn.getAttribute('data-perm-url') || '';
        document.getElementById('form-direct-permissions').action = permUrl;
        document.getElementById('dp_username_label').textContent = user.username || '';
        const directIds = (user.direct_permissions || []).map(p => p.permission_id);
        document.querySelectorAll('#dp-checkboxes-container .dp-chk').forEach(chk => {
            chk.checked = directIds.includes(chk.value);
        });
        openModal('modal-direct-permissions');
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('[id^="modal-"]').forEach(el => el.classList.add('hidden'));
        }
    });

    document.querySelectorAll('[id^="modal-"]').forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === this) closeModal(this.id);
        });
    });
</script>
@endsection
