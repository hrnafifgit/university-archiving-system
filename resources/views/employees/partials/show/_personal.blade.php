        {{-- 2. البيانات الشخصية والتعيين (تخطيط موحد بعرض الصفحة مع فواصل رفيعة) --}}
        <section class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">البيانات الشخصية والتعيين</h2>
                @if($canManage)
                    <div class="flex items-center gap-3 text-compact font-bold">
                        <x-button type="button" variant="link-primary" size="inline" class="text-compact" onclick="openModal('modal-edit-basic')">تعديل البيانات</x-button>
                        @if($employee->isAcademic())
                            <x-button type="button" variant="link-muted" size="inline" class="text-compact" onclick="openModal('modal-edit-academic')">المسار الأكاديمي</x-button>
                        @endif
                        @if($employee->isAdministrative())
                            <x-button type="button" variant="link-muted" size="inline" class="text-compact" onclick="openModal('modal-edit-administrative')">المسار الإداري</x-button>
                        @endif
                        @if($employee->isHourly())
                            <x-button type="button" variant="link-muted" size="inline" class="text-compact" onclick="openModal('modal-edit-hourly')">بيانات التعاقد</x-button>
                        @endif
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-x-6 gap-y-3 pt-1">
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">الرقم الوطني</span>
                    <span class="font-bold text-slate-900">{{ $employee->national_id ?? '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">الجنس</span>
                    <span class="font-bold text-slate-900">{{ $employee->gender == 'female' ? 'أنثى' : 'ذكر' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">تاريخ الميلاد</span>
                    <span class="font-bold text-slate-900">{{ $employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">مكان الميلاد</span>
                    <span class="font-bold text-slate-900">{{ $employee->place_of_birth ?? '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">رقم الهاتف</span>
                    <span class="font-bold text-slate-900">{{ $employee->phone_number ?? '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">البريد الإلكتروني</span>
                    <span class="font-semibold text-slate-900 break-all">{{ $employee->email ?? '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">التصنيف الوظيفي</span>
                    <span class="font-bold text-primary">{{ $employee->staff_type_label }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">التخصص الدقيق</span>
                    <span class="font-bold text-slate-900">{{ $employee->exactSpecialization?->specialization_name_ar ?? '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">مؤهل التعيين</span>
                    <span class="font-bold text-slate-900">{{ $employee->appointmentQualLevel?->level_name_ar ?? '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">تاريخ التعيين الأول</span>
                    <span class="font-bold text-slate-900">{{ $employee->first_appointment_date ? $employee->first_appointment_date->format('Y-m-d') : '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">جهة التعيين</span>
                    <span class="font-semibold text-slate-900">{{ $employee->appointingAuthority?->name_ar ?? '—' }}</span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-compact text-slate-500">الدرجة / الرتبة الحالية</span>
                    <span class="font-bold text-slate-900">{{ $acadRank?->rank_name_ar ?? $employee->current_job_grade?->grade_name_ar ?? '—' }}</span>
                </div>
                @if($employee->address)
                    <div class="border-b border-slate-200 pb-2 col-span-2">
                        <span class="block text-compact text-slate-500">العنوان</span>
                        <span class="font-semibold text-slate-900">{{ $employee->address }}</span>
                    </div>
                @endif
                @if($employee->notes)
                    <div class="border-b border-slate-200 pb-2 col-span-2">
                        <span class="block text-compact text-slate-500">ملاحظات</span>
                        <span class="text-slate-700">{{ $employee->notes }}</span>
                    </div>
                @endif
            </div>
        </section>

