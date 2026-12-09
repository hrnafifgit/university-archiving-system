        {{-- 1. ترويسة السيرة الذاتية (متجانسة مع هوية النظام بدون ألوان داكنة متنافرة) --}}
        <div class="px-5 py-4 flex flex-col md:flex-row md:items-center justify-between gap-4 border-b-2 border-b-gold">
            <div class="flex items-center gap-4 min-w-0">
                <div @if($canManage) onclick="openModal('modal-edit-basic')" title="تحديث الصورة والبيانات" @endif
                     class="w-14 h-14 rounded-md overflow-hidden bg-white border border-slate-300 flex items-center justify-center text-primary shrink-0 {{ $canManage ? 'cursor-pointer hover:border-primary transition' : '' }}">
                    @if($employee->photoDocument?->currentVersion)
                        <img src="{{ route('archive.preview', $employee->photoDocument->currentVersion->document_version_id) }}" class="w-full h-full object-cover" alt="" onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');">
                        <i class="fa-solid {{ $employee->gender == 'female' ? 'fa-user' : 'fa-user-tie' }} text-xl hidden"></i>
                    @elseif($employee->gender == 'female')
                        <i class="fa-solid fa-user text-xl"></i>
                    @else
                        <i class="fa-solid fa-user-tie text-xl"></i>
                    @endif
                </div>

                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-base sm:text-lg font-extrabold text-slate-900">{{ $employee->full_name_ar }}</h1>
                        @if($employee->employee_number)
                            <span class="text-xs font-bold text-primary border border-primary/30 px-2 py-0.5 rounded">
                                {{ $employee->employee_number }}
                            </span>
                        @endif
                        @if($apStatus !== 'approved')
                            <span class="text-xs font-bold text-slate-700 border border-slate-300 px-2 py-0.5 rounded">
                                {{ $employee->approval_status_label }}
                            </span>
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
                    <x-button onclick="openModal('modal-edit-basic')" variant="secondary" size="sm" class="px-3 rounded text-slate-800" icon="fa-solid fa-pen text-2xs text-primary">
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
                <x-button :href="($isSelf && ! ($authUser?->hasElevatedPermissions() ?? false)) ? route('dashboard') : route('employees.index')" variant="secondary" size="sm" class="px-3 rounded text-slate-600 font-semibold" icon="fa-solid fa-arrow-right text-2xs">
                    رجوع
                </x-button>
            </div>
        </div>

        @if($hasConflict)
            <div class="px-5 py-2 text-rose-800 text-xs font-bold flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>تنبيه تضارب مسار: {{ $employee->dual_role_conflict_note }}</span>
            </div>
        @endif

