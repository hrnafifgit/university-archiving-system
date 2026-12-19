        {{-- 1. ترويسة السيرة الذاتية (متجانسة مع هوية النظام بدون ألوان داكنة متنافرة) --}}
        <div class="px-5 py-4 flex flex-col md:flex-row md:items-center justify-between gap-4 border-b-2 border-b-gold">
            <div class="flex items-center gap-4 min-w-0">
                @if($canManage)
                    <a href="{{ route('employees.edit', $employee->employee_id) }}" title="تحديث الصورة والبيانات"
                       class="relative w-14 h-14 rounded-full overflow-hidden bg-white border border-slate-300 flex items-center justify-center text-primary shrink-0 cursor-pointer hover:border-primary transition">
                        @if($employee->photoDocument?->currentVersion)
                            <img src="{{ route('archive.preview', $employee->photoDocument->currentVersion->document_version_id) }}" class="w-full h-full object-contain" alt="" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            <span class="w-full h-full items-center justify-center" style="display: none;">
                                <i class="fa-solid {{ $employee->gender == 'female' ? 'fa-user' : 'fa-user-tie' }} text-xl"></i>
                            </span>
                        @elseif($employee->gender == 'female')
                            <i class="fa-solid fa-user text-xl"></i>
                        @else
                            <i class="fa-solid fa-user-tie text-xl"></i>
                        @endif
                    </a>
                @else
                    <div class="relative w-14 h-14 rounded-full overflow-hidden bg-white border border-slate-300 flex items-center justify-center text-primary shrink-0">
                        @if($employee->photoDocument?->currentVersion)
                            <img src="{{ route('archive.preview', $employee->photoDocument->currentVersion->document_version_id) }}" class="w-full h-full object-contain" alt="" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            <span class="w-full h-full items-center justify-center" style="display: none;">
                                <i class="fa-solid {{ $employee->gender == 'female' ? 'fa-user' : 'fa-user-tie' }} text-xl"></i>
                            </span>
                        @elseif($employee->gender == 'female')
                            <i class="fa-solid fa-user text-xl"></i>
                        @else
                            <i class="fa-solid fa-user-tie text-xl"></i>
                        @endif
                    </div>
                @endif

                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-base sm:text-lg font-extrabold text-slate-900">{{ $employee->full_name_ar }}</h1>
                        @if($employee->employee_number)
                            <span class="text-xs font-bold text-primary border border-primary/30 px-2 py-0.5 rounded">
                                {{ $employee->employee_number }}
                            </span>
                        @endif
                        @if(! $employee->is_active)
                            <span class="text-2xs font-extrabold text-rose-700 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded">معطّل (نشط = 0)</span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-600 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <span class="font-bold text-primary">{{ $acadRank?->rank_name_ar ?? $curr?->jobTitle?->title_name_ar ?? $employee->staff_type_label }}</span>
                        <span class="text-slate-300">|</span>
                        <span>{{ $currUnit?->hierarchyPath() ?: 'غير محدد' }}</span>
                        @if($curr?->employmentStatus?->status_name_ar)
                            <span class="text-slate-300">|</span>
                            <span class="font-semibold text-slate-800">{{ $curr->employmentStatus->status_name_ar }}</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                @if($canManage)
                    <x-button :href="route('employees.edit', $employee->employee_id)" variant="secondary" size="sm" class="px-3 rounded text-slate-800" icon="fa-solid fa-pen text-2xs text-primary">
                        تعديل
                    </x-button>
                @endif
                @if($canManageChangeRequests && !$canManage)
                    <x-button onclick="openModal('modal-new-change-request')" variant="secondary" size="sm" class="px-3 rounded text-slate-800" icon="fa-solid fa-code-pull-request text-2xs text-gold">
                        طلب تعديل
                    </x-button>
                @endif
                @if($canArchiveCreate)
                    <x-button onclick="openModal('modal-new-doc')" variant="primary" size="sm" class="px-3 rounded" icon="fa-solid fa-cloud-arrow-up text-2xs">
                        أرشفة
                    </x-button>
                @endif
                @if($canViewReports)
                    <x-button :href="route('reports.index', ['employee_id' => $employee->employee_id])" variant="secondary" size="sm" class="px-3 rounded font-semibold" icon="fa-solid fa-print text-slate-400 text-2xs">
                        بيان حالة
                    </x-button>
                @endif
                @if($canDeleteEmp)
                    <form method="POST" action="{{ route('employees.toggle_active', $employee->employee_id) }}" class="m-0 inline-flex"
                          onsubmit="return submitConfirm(event, '{{ $employee->is_active ? 'هل تريد تعطيل ملف هذا الكادر (نشط = 0)؟' : 'هل تريد إعادة تفعيل ملف هذا الكادر (نشط = 1)؟' }}');">
                        @csrf
                        <x-button type="submit" :variant="$employee->is_active ? 'outline-danger' : 'secondary'" size="sm" class="px-3 rounded font-semibold" :icon="$employee->is_active ? 'fa-solid fa-ban text-2xs' : 'fa-solid fa-circle-check text-emerald-600 text-2xs'">
                            {{ $employee->is_active ? 'تعطيل' : 'تفعيل' }}
                        </x-button>
                    </form>
                @endif
                @if(! ($isSelf && ! ($authUser?->hasElevatedPermissions() ?? false)))
                    <x-button :href="route('employees.index')" variant="secondary" size="sm" class="px-3 rounded text-slate-600 font-semibold" icon="fa-solid fa-arrow-right text-2xs">
                        رجوع
                    </x-button>
                @endif
            </div>
        </div>

        @if($hasConflict)
            <div class="px-5 py-2 text-rose-800 text-xs font-bold flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>تنبيه تضارب مسار: {{ $employee->dual_role_conflict_note }}</span>
            </div>
        @endif

