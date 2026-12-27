        {{-- 1. الهيدر الثابت الموحّد لملف الكادر والملف الشخصي (المعلومات الأساسية + أزرار العمليات) --}}
        @php
            $hdrAuthUser = $authUser ?? \App\Models\AppUser::current();
            $hdrIsOwnProfile = (bool) ($isOwnProfile ?? ($hdrAuthUser?->ownsEmployeeRecord((string) $employee->employee_id) ?? false));
            $hdrIsSuperAdmin = (bool) ($hdrAuthUser?->isSuperAdmin() ?? false);
            $hdrCanAccessEmployeesDir = (bool) ($hdrAuthUser?->canAccessEmployeesDirectory() ?? false);
            $hdrCanManage = (bool) ($canManage ?? $hdrAuthUser?->hasPermission('employees.update') ?? false);
            $hdrCanArchiveCreate = (bool) ($canArchiveCreate ?? $hdrAuthUser?->hasPermission('archive.create') ?? false);
            $hdrCanViewReports = (bool) ($canViewReports ?? $hdrAuthUser?->hasPermission('reports.view') ?? false);
            $hdrCanDeleteEmp = (bool) ($canDeleteEmp ?? (($hdrAuthUser?->isSystemOwner() ?? false) && ($hdrAuthUser?->hasPermission('employees.delete') ?? false)));
            $hdrCanRequestOwnEdit = $hdrIsOwnProfile && ($hdrAuthUser?->canRequestOwnProfileUpdate() ?? false);
            $hdrCanSubmitChangeReq = (bool) ($canManageChangeRequests ?? $hdrAuthUser?->canSubmitChangeRequestFor($employee) ?? false);
        @endphp
        <div id="employee-unified-header" class="shrink-0 bg-white px-4 sm:px-5 py-3 flex flex-col lg:flex-row lg:items-center justify-between gap-3 border-b-2 border-b-gold z-20 shadow-xs">
            {{-- الجهة اليمنى: الصورة + الاسم + الجرس + الرتبة والوحدة والحالة --}}
            <div class="flex items-center gap-3.5 min-w-0">
                @php
                    $hdrPhotoDoc = $employee->photoDocument;
                    $hdrPhotoUrl = $hdrPhotoDoc?->currentVersion
                        ? route('archive.preview', $hdrPhotoDoc->currentVersion->document_version_id)
                        : null;
                    $hdrPhotoDate = $hdrPhotoDoc?->currentVersion?->uploaded_at?->format('Y-m-d')
                        ?? ($hdrPhotoDoc?->document_date?->format('Y-m-d') ?? '');
                    $hdrPhotoMeta = $acadRank?->rank_name_ar ?? $curr?->jobTitle?->title_name_ar ?? $employee->staff_type_label;
                    $hdrEditUrl = ($hdrCanManage && ! $hdrIsOwnProfile) ? route('employees.edit', $employee->employee_id) : null;
                @endphp
                @if($hdrPhotoUrl)
                    <button type="button"
                            data-photo-lightbox-trigger
                            data-photo-url="{{ $hdrPhotoUrl }}"
                            data-photo-name="{{ $employee->full_name_ar }}"
                            data-photo-meta="{{ $hdrPhotoMeta }}"
                            data-photo-number="{{ $employee->employee_number ?? '' }}"
                            data-photo-date="{{ $hdrPhotoDate }}"
                            data-photo-edit-url="{{ $hdrEditUrl ?? '' }}"
                            onclick="window.uasOpenPhotoCard && window.uasOpenPhotoCard(this)"
                            title="عرض الصورة الشخصية"
                            aria-label="عرض الصورة الشخصية"
                            class="relative w-12 h-12 sm:w-14 sm:h-14 rounded-full overflow-hidden bg-white border border-slate-300 flex items-center justify-center text-primary shrink-0 cursor-pointer hover:border-primary hover:ring-2 hover:ring-primary/20 transition">
                        <img src="{{ $hdrPhotoUrl }}" class="w-full h-full object-cover object-top" alt="{{ $employee->full_name_ar }}" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <span class="w-full h-full items-center justify-center" style="display: none;">
                            <i class="fa-solid {{ $employee->gender == 'female' ? 'fa-user' : 'fa-user-tie' }} text-xl"></i>
                        </span>
                    </button>
                @elseif($hdrCanManage && ! $hdrIsOwnProfile)
                    <a href="{{ route('employees.edit', $employee->employee_id) }}" title="إضافة صورة شخصية"
                       class="relative w-12 h-12 sm:w-14 sm:h-14 rounded-full overflow-hidden bg-white border border-slate-300 flex items-center justify-center text-primary shrink-0 cursor-pointer hover:border-primary transition">
                        <i class="fa-solid {{ $employee->gender == 'female' ? 'fa-user' : 'fa-user-tie' }} text-xl"></i>
                    </a>
                @else
                    <div class="relative w-12 h-12 sm:w-14 sm:h-14 rounded-full overflow-hidden bg-white border border-slate-300 flex items-center justify-center text-primary shrink-0">
                        <i class="fa-solid {{ $employee->gender == 'female' ? 'fa-user' : 'fa-user-tie' }} text-xl"></i>
                    </div>
                @endif

                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-base sm:text-lg font-extrabold text-slate-900 truncate">{{ $employee->full_name_ar }}</h1>
                        @if($employee->employee_number)
                            <span class="text-xs font-bold text-primary border border-primary/30 px-2 py-0.5 rounded shrink-0">
                                {{ $employee->employee_number }}
                            </span>
                        @endif
                        @php
                            $empAlertsView = $empAlertsSummary ?? null;
                            $empOpenAlertsCount = (int) ($empAlertsView['open_count'] ?? 0);
                            $showEmpAlertsBell = (bool) ($empAlertsView['can_view'] ?? false);
                        @endphp
                        @if($showEmpAlertsBell)
                            <button type="button"
                                    id="emp-alerts-bell-btn"
                                    data-open-employee-alerts
                                    title="التنبيهات الخاصة بهذا الكادر"
                                    aria-label="التنبيهات الخاصة بهذا الكادر"
                                    class="relative z-10 inline-flex items-center justify-center w-8 h-8 shrink-0 touch-manipulation select-none rounded-full border transition cursor-pointer {{ $empOpenAlertsCount > 0 ? 'bg-amber-50 border-amber-300 text-amber-700 hover:bg-amber-100' : 'bg-slate-50 border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-primary' }}">
                                <i class="fa-regular fa-bell text-sm pointer-events-none"></i>
                                <span id="emp-alerts-bell-badge"
                                      class="{{ $empOpenAlertsCount > 0 ? '' : 'hidden' }} pointer-events-none absolute -top-1 -left-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-extrabold leading-none flex items-center justify-center ring-2 ring-white">{{ $empOpenAlertsCount > 99 ? '99+' : $empOpenAlertsCount }}</span>
                            </button>
                        @endif
                        @if(! $employee->is_active)
                            <span class="text-2xs font-extrabold text-rose-700 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded shrink-0">معطّل (نشط = 0)</span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-600 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                        <span class="font-bold text-primary">{{ $acadRank?->rank_name_ar ?? $curr?->jobTitle?->title_name_ar ?? $employee->staff_type_label }}</span>
                        <span class="text-slate-300">|</span>
                        <span>{{ $currUnit?->hierarchyPath() ?: 'غير محدد' }}</span>
                        @if($curr?->employmentStatus?->status_name_ar)
                            <span class="text-slate-300">|</span>
                            <span class="font-semibold text-slate-800">{{ $curr->employmentStatus->status_name_ar }}</span>
                        @endif
                        @php $hdrLatestEval = ($employee->evaluations ?? collect())->first(); @endphp
                        @if($hdrLatestEval)
                            <span class="text-slate-300">|</span>
                            <span class="inline-flex items-center gap-1 text-2xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200 px-1.5 py-0.5 rounded" title="آخر تقييم فصلي ({{ $hdrLatestEval->semester_label }} {{ $hdrLatestEval->academic_year }})">
                                الأداء: <span class="font-mono" dir="ltr">{{ number_format($hdrLatestEval->performance_score, 0) }}%</span>
                                • الانضباط: <span class="font-mono" dir="ltr">{{ number_format($hdrLatestEval->discipline_score, 0) }}%</span>
                            </span>
                        @endif
                    </p>
                </div>
            </div>

            {{-- الجهة اليسرى: أزرار العمليات الموحدة (تعديل / طلب تعديل / أرشفة / بيان حالة / تعطيل / رجوع) --}}
            <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0 print:hidden">
                @if($hdrIsOwnProfile)
                    @if($hdrCanRequestOwnEdit && ! $hdrIsSuperAdmin)
                        <x-subnav-action onclick="openModal('modal-new-change-request')"
                                         variant="primary"
                                         icon="fa-solid fa-code-pull-request"
                                         label="طلب تعديل"
                                         title="تقديم طلب تعديل البيانات الشخصية عبر مسار الاعتماد" />
                    @endif
                @elseif($hdrCanManage)
                    <x-subnav-action :href="route('employees.edit', $employee->employee_id)"
                                     variant="secondary"
                                     icon="fa-solid fa-pen"
                                     label="تعديل"
                                     title="تعديل بيانات الكادر" />
                @endif
                @if(! $hdrIsOwnProfile && $hdrCanSubmitChangeReq && ! $hdrIsSuperAdmin)
                    <x-subnav-action onclick="openModal('modal-new-change-request')"
                                     variant="secondary"
                                     icon="fa-solid fa-code-pull-request"
                                     label="طلب تعديل"
                                     title="رفع طلب تعديل" />
                @endif
                @if($hdrCanArchiveCreate)
                    <x-subnav-action onclick="openModal('modal-new-doc')"
                                     variant="primary"
                                     icon="fa-solid fa-cloud-arrow-up"
                                     label="أرشفة"
                                     title="أرشفة وثيقة جديدة" />
                @endif
                @if($hdrCanViewReports)
                    <x-subnav-action :href="route('reports.index', ['type' => 'individual', 'employee_id' => $employee->employee_id, 'view' => 'id_card'])"
                                     variant="secondary"
                                     icon="fa-solid fa-id-card text-primary"
                                     label="البطاقة"
                                     title="تكوين وطباعة البطاقة الوظيفية داخل تبويب بيان الحالة" />
                    <x-subnav-action :href="route('reports.index', ['employee_id' => $employee->employee_id])"
                                     variant="secondary"
                                     icon="fa-solid fa-print"
                                     label="بيان حالة"
                                     title="طباعة بيان حالة" />
                @else
                    <x-subnav-action :href="route('employees.id_card', $employee->employee_id)"
                                     variant="secondary"
                                     icon="fa-solid fa-id-card text-primary"
                                     label="البطاقة"
                                     title="تكوين وطباعة البطاقة الوظيفية" />
                @endif
                @if($hdrCanDeleteEmp)
                    <form method="POST" action="{{ route('employees.toggle_active', $employee->employee_id) }}" class="m-0 inline-flex shrink-0"
                          data-confirm="{{ $employee->is_active ? 'هل تريد تعطيل ملف هذا الكادر (نشط = 0)؟' : 'هل تريد إعادة تفعيل ملف هذا الكادر (نشط = 1)؟' }}">
                        @csrf
                        <x-subnav-action type="submit"
                                         :variant="$employee->is_active ? 'danger' : 'secondary'"
                                         :icon="$employee->is_active ? 'fa-solid fa-ban' : 'fa-solid fa-circle-check text-emerald-600'"
                                         :label="$employee->is_active ? 'تعطيل' : 'تفعيل'"
                                         :title="$employee->is_active ? 'تعطيل ملف الكادر' : 'إعادة تفعيل ملف الكادر'" />
                    </form>
                @endif
                @if($hdrCanAccessEmployeesDir && ! $hdrIsOwnProfile)
                    <x-subnav-action :href="route('employees.index')"
                                     variant="secondary"
                                     icon="fa-solid fa-arrow-right"
                                     title="العودة لسجل الكادر">
                        <span class="text-[11px] md:text-xs leading-none">رجوع</span>
                    </x-subnav-action>
                @endif
            </div>
        </div>

        @if($hasConflict)
            <div class="shrink-0 bg-rose-50/70 border-b border-rose-200 px-5 py-2 text-rose-800 text-xs font-bold flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>تنبيه تضارب مسار: {{ $employee->dual_role_conflict_note }}</span>
            </div>
        @endif
