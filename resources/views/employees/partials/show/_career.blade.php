        {{-- 4. السجل والتدرج الوظيفي --}}
        <section id="content-tab-history" class="p-5 space-y-4 text-xs">
            <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">السجل والتدرج الوظيفي</h2>

            {{-- جدول 1: الوحدات التنظيمية --}}
            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-compact font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-sitemap text-slate-400 text-2xs"></i>
                        <span>الوحدات التنظيمية</span>
                    </h3>
                    @if($canCreateEmp ?? $canManage)
                        <x-button type="button" variant="secondary" size="xs" onclick="openUnitModal()" class="px-2.5 py-1 rounded-md text-primary border-slate-200 hover:border-primary/40">
                            <i class="fa-solid fa-plus text-2xs"></i>
                            <span>وحدة</span>
                        </x-button>
                    @endif
                </div>

                @if($employee->unitAssignments->count() > 0)
                    {{-- بطاقات الهاتف للوحدات التنظيمية --}}
                    <div class="md:hidden space-y-2.5">
                        @foreach($employee->unitAssignments as $ua)
                            @php
                                $uaUnit = $ua->organizationalUnit;
                                $uaBranch = $uaUnit?->rootBranchUnit();
                                $uaDept = $uaUnit?->subUnitOrDepartment();
                                $uaCompositeKey = $ua->organizational_unit_id . '|' . ($ua->start_date?->format('Y-m-d') ?? '');
                            @endphp
                            <div class="border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0 flex-1">
                                        <div class="font-extrabold text-slate-900 text-xs">{{ $uaBranch?->unit_name_ar ?? $uaUnit?->unit_name_ar ?? '—' }}</div>
                                        @if($uaDept)
                                            <div class="text-compact text-slate-600 mt-0.5">{{ $uaDept->unit_name_ar }}</div>
                                        @endif
                                    </div>
                                    <span class="shrink-0 px-2 py-0.5 rounded bg-primary/10 text-primary text-2xs font-bold">{{ $ua->is_primary_unit ? 'أساسية' : 'فرعية' }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                    <span class="text-slate-600">تاريخ البدء: {{ $ua->start_date ? $ua->start_date->format('Y-m-d') : '—' }}</span>
                                    @if($canUpdateEmp || $canDeleteEmp)
                                        <div class="flex items-center gap-2">
                                            @if($canUpdateEmp)
                                                <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('employees.units.update', [$employee->employee_id, $uaCompositeKey]) }}" :data-unit="$ua->toJson()" onclick="openUnitModal(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                            @endif
                                            @if($canDeleteEmp && $employee->unitAssignments->count() > 1)
                                                <form method="POST" action="{{ route('employees.units.destroy', [$employee->employee_id, $uaCompositeKey]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline">
                                                    @csrf @method('DELETE')
                                                    <x-button type="submit" variant="icon-danger" size="inline"><i class="fa-solid fa-trash-can"></i></x-button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                        <table class="w-full text-right text-xs border-collapse">
                            <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 text-compact">
                                <tr>
                                    <th class="p-2.5 border-l border-slate-300">الكلية / الوحدة</th>
                                    <th class="p-2.5 border-l border-slate-300">القسم</th>
                                    <th class="p-2.5 border-l border-slate-300">تاريخ البدء</th>
                                    <th class="p-2.5 border-l border-slate-300">الصفة</th>
                                    @if($canUpdateEmp || $canDeleteEmp)<th class="p-2.5 text-left w-24">إجراء</th>@endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                @foreach($employee->unitAssignments as $ua)
                                    @php
                                        $uaUnit = $ua->organizationalUnit;
                                        $uaBranch = $uaUnit?->rootBranchUnit();
                                        $uaDept = $uaUnit?->subUnitOrDepartment();
                                        $uaCompositeKey = $ua->organizational_unit_id . '|' . ($ua->start_date?->format('Y-m-d') ?? '');
                                    @endphp
                                    <tr>
                                        <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">{{ $uaBranch?->unit_name_ar ?? $uaUnit?->unit_name_ar ?? '—' }}</td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $uaDept?->unit_name_ar ?? '—' }}</td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-600 font-mono">{{ $ua->start_date ? $ua->start_date->format('Y-m-d') : '—' }}</td>
                                        <td class="p-2.5 border-l border-slate-200 font-bold text-primary">{{ $ua->is_primary_unit ? 'أساسية' : 'فرعية' }}</td>
                                        @if($canUpdateEmp || $canDeleteEmp)
                                            <td class="p-2.5 text-left whitespace-nowrap">
                                                <div class="flex items-center justify-end gap-2">
                                                    @if($canUpdateEmp)
                                                        <x-button type="button" variant="icon-ghost" size="inline" class="w-5 text-center" data-update-url="{{ route('employees.units.update', [$employee->employee_id, $uaCompositeKey]) }}" :data-unit="$ua->toJson()" onclick="openUnitModal(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                                    @endif
                                                    @if($canDeleteEmp && $employee->unitAssignments->count() > 1)
                                                        <form method="POST" action="{{ route('employees.units.destroy', [$employee->employee_id, $uaCompositeKey]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline-flex">
                                                            @csrf @method('DELETE')
                                                            <x-button type="submit" variant="icon-danger" size="inline" class="w-5 text-center"><i class="fa-solid fa-trash-can"></i></x-button>
                                                        </form>
                                                    @elseif($canDeleteEmp)
                                                        <span class="w-5 inline-block" aria-hidden="true"></span>
                                                    @endif
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="border border-dashed border-slate-200 rounded-md py-4 text-center text-slate-400">لا توجد وحدات تنظيمية مسجلة حالياً.</div>
                @endif
            </div>

            {{-- جدول 2: الرتب العلمية --}}
            @if($employee->isAcademic())
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-compact font-extrabold text-slate-800 flex items-center gap-1.5">
                            <i class="fa-solid fa-award text-slate-400 text-2xs"></i>
                            <span>الرتب العلمية</span>
                        </h3>
                        @if($canCreateEmp ?? $canManage)
                            <x-button type="button" variant="secondary" size="xs" onclick="openRankModal()" class="px-2.5 py-1 rounded-md text-primary border-slate-200 hover:border-primary/40">
                                <i class="fa-solid fa-plus text-2xs"></i>
                                <span>رتبة علمية</span>
                            </x-button>
                        @endif
                    </div>

                    @if(($employee->academicStaff?->rankHistories?->count() ?? 0) > 0)
                        @php
                            $initRank = $employee->academicStaff->initialRankAssignment;
                            $currRankAssign = $employee->academicStaff->currentRankAssignment;
                            $currRankCompositeKey = $currRankAssign
                                ? ($currRankAssign->academic_rank_id . '|' . ($currRankAssign->start_date?->format('Y-m-d') ?? ''))
                                : '';
                        @endphp
                        {{-- بطاقات الهاتف للرتب العلمية --}}
                        <div class="md:hidden space-y-2.5">
                            @if($initRank?->academicRank)
                                <div class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-2xs-plus font-bold text-slate-600 flex flex-wrap items-center justify-between gap-2">
                                    <span>رتبة التعيين الأولى: <strong class="text-primary">{{ $initRank->academicRank->rank_name_ar }}</strong></span>
                                    <span class="font-mono">{{ $initRank->start_date?->format('Y-m-d') ?? '—' }}</span>
                                </div>
                            @endif
                            @foreach($employee->academicStaff->rankHistories as $rh)
                                @php
                                    $rhCompositeKey = $rh->academic_rank_id . '|' . ($rh->start_date?->format('Y-m-d') ?? '');
                                    $rhIsCurrent = $currRankCompositeKey !== '' && $rhCompositeKey === $currRankCompositeKey;
                                @endphp
                                <div class="border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <div class="font-extrabold text-primary text-xs">{{ $rh->academicRank?->rank_name_ar ?? '—' }}</div>
                                            <div class="text-compact text-slate-500 font-mono mt-0.5">القرار: {{ $rh->decision?->decision_number ?: '—' }}</div>
                                        </div>
                                        <span class="shrink-0 px-2 py-0.5 rounded bg-white border border-slate-200 text-2xs font-bold text-slate-700">{{ $rhIsCurrent ? 'حالية' : 'سابقة' }}</span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                        <span class="text-slate-600 font-mono">{{ $rh->start_date ? $rh->start_date->format('Y-m-d') : '—' }}</span>
                                        @if($canManage)
                                            <div class="flex items-center gap-2">
                                                <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('employees.ranks.update', [$employee->employee_id, $rhCompositeKey]) }}" :data-rank="$rh->toJson()" onclick="openRankModal(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                                <form method="POST" action="{{ route('employees.ranks.destroy', [$employee->employee_id, $rhCompositeKey]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline">
                                                    @csrf @method('DELETE')
                                                    <x-button type="submit" variant="icon-danger" size="inline"><i class="fa-solid fa-trash-can"></i></x-button>
                                                </form>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                            @if($initRank?->academicRank)
                                <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 text-2xs-plus font-bold text-slate-600 flex flex-wrap items-center justify-between gap-2">
                                    <span>رتبة التعيين الأولى (مشتقة من أقدم سجل): <strong class="text-primary">{{ $initRank->academicRank->rank_name_ar }}</strong></span>
                                    <span class="font-mono">{{ $initRank->start_date?->format('Y-m-d') ?? '—' }}</span>
                                </div>
                            @endif
                            <table class="w-full text-right text-xs border-collapse">
                                <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 text-compact">
                                    <tr>
                                        <th class="p-2.5 border-l border-slate-300">الرتبة العلمية</th>
                                        <th class="p-2.5 border-l border-slate-300">القرار المرجعي</th>
                                        <th class="p-2.5 border-l border-slate-300">تاريخ البدء</th>
                                        <th class="p-2.5 border-l border-slate-300">الحالة</th>
                                        @if($canManage)<th class="p-2.5 text-left w-24">إجراء</th>@endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    @foreach($employee->academicStaff->rankHistories as $rh)
                                        @php
                                            $rhCompositeKey = $rh->academic_rank_id . '|' . ($rh->start_date?->format('Y-m-d') ?? '');
                                            $rhIsCurrent = $currRankCompositeKey !== '' && $rhCompositeKey === $currRankCompositeKey;
                                        @endphp
                                        <tr>
                                            <td class="p-2.5 border-l border-slate-200 font-bold text-primary">{{ $rh->academicRank?->rank_name_ar ?? '—' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 font-mono text-slate-600">{{ $rh->decision?->decision_number ?: '—' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 text-slate-600 font-mono">{{ $rh->start_date ? $rh->start_date->format('Y-m-d') : '—' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 font-semibold text-slate-700">{{ $rhIsCurrent ? 'حالية' : 'سابقة' }}</td>
                                            @if($canManage)
                                                <td class="p-2.5 text-left whitespace-nowrap">
                                                    <div class="flex items-center justify-end gap-2">
                                                        <x-button type="button" variant="icon-ghost" size="inline" class="w-5 text-center" data-update-url="{{ route('employees.ranks.update', [$employee->employee_id, $rhCompositeKey]) }}" :data-rank="$rh->toJson()" onclick="openRankModal(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                                        <form method="POST" action="{{ route('employees.ranks.destroy', [$employee->employee_id, $rhCompositeKey]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline-flex">
                                                            @csrf @method('DELETE')
                                                            <x-button type="submit" variant="icon-danger" size="inline" class="w-5 text-center"><i class="fa-solid fa-trash-can"></i></x-button>
                                                        </form>
                                                    </div>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="border border-dashed border-slate-200 rounded-md py-4 text-center text-slate-400">لا توجد رتب علمية مسجلة حالياً.</div>
                    @endif
                </div>
            @endif

            {{-- جدول 3: الحركات الوظيفية --}}
            @if(!$employee->isHourly() || $employee->employmentRecords->count() > 0)
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-compact font-extrabold text-slate-800 flex items-center gap-1.5">
                            <i class="fa-solid fa-briefcase text-slate-400 text-2xs"></i>
                            <span>الحركات الوظيفية</span>
                        </h3>
                        @if(($canCreateEmp ?? $canManage) && !$employee->isHourly())
                            <x-button type="button" variant="secondary" size="xs" onclick="openModal('modal-new-assignment')" class="px-2.5 py-1 rounded-md text-primary border-slate-200 hover:border-primary/40">
                                <i class="fa-solid fa-plus text-2xs"></i>
                                <span>حركة وظيفية</span>
                            </x-button>
                        @endif
                    </div>

                    @if($employee->employmentRecords->count() > 0)
                        {{-- بطاقات الهاتف للحركات الوظيفية --}}
                        <div class="md:hidden space-y-2.5">
                            @foreach($employee->employmentRecords->sortByDesc('start_date') as $hist)
                                <div class="border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2">
                                    <div class="font-extrabold text-slate-900 text-xs">{{ $hist->jobTitle?->title_name_ar ?: '—' }}</div>
                                    <div class="grid grid-cols-2 gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                        <div>
                                            <span class="text-slate-400 block">الموقف</span>
                                            <span class="font-bold text-slate-800">{{ $hist->jobPosition?->position_name_ar ?? '—' }}</span>
                                        </div>
                                        <div>
                                            <span class="text-slate-400 block">الحالة الوظيفية</span>
                                            <span class="font-bold text-slate-800">{{ $hist->employmentStatus?->status_name_ar ?? '—' }}</span>
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                        <span class="text-slate-600">{{ $hist->start_date ? $hist->start_date->format('Y-m-d') : '—' }} ← {{ $hist->end_date ? $hist->end_date->format('Y-m-d') : 'مستمر' }}</span>
                                        @if($canManage)
                                            <div class="flex items-center gap-2">
                                                <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('employees.assignments.update', [$employee->employee_id, $hist->employment_record_id]) }}" :data-hist="$hist->toJson()" onclick="editAssignment(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                                @if($employee->employmentRecords->count() > 1)
                                                    <form method="POST" action="{{ route('employees.assignments.destroy', [$employee->employee_id, $hist->employment_record_id]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline">
                                                        @csrf @method('DELETE')
                                                        <x-button type="submit" variant="icon-danger" size="inline"><i class="fa-solid fa-trash-can"></i></x-button>
                                                    </form>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                            <table class="w-full text-right text-xs border-collapse">
                                <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 text-compact">
                                    <tr>
                                        <th class="p-2.5 border-l border-slate-300">المسمى الوظيفي</th>
                                        <th class="p-2.5 border-l border-slate-300">الموقف</th>
                                        <th class="p-2.5 border-l border-slate-300">الحالة الوظيفية</th>
                                        <th class="p-2.5 border-l border-slate-300">الفترة</th>
                                        @if($canManage)<th class="p-2.5 text-left w-24">إجراء</th>@endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    @foreach($employee->employmentRecords->sortByDesc('start_date') as $hist)
                                        <tr>
                                            <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">{{ $hist->jobTitle?->title_name_ar ?: '—' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $hist->jobPosition?->position_name_ar ?? '—' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $hist->employmentStatus?->status_name_ar ?? '—' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $hist->start_date ? $hist->start_date->format('Y-m-d') : '—' }} ← {{ $hist->end_date ? $hist->end_date->format('Y-m-d') : 'مستمر' }}</td>
                                            @if($canManage)
                                                <td class="p-2.5 text-left whitespace-nowrap">
                                                    <div class="flex items-center justify-end gap-2">
                                                        <x-button type="button" variant="icon-ghost" size="inline" class="w-5 text-center" data-update-url="{{ route('employees.assignments.update', [$employee->employee_id, $hist->employment_record_id]) }}" :data-hist="$hist->toJson()" onclick="editAssignment(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                                        @if($employee->employmentRecords->count() > 1)
                                                            <form method="POST" action="{{ route('employees.assignments.destroy', [$employee->employee_id, $hist->employment_record_id]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline-flex">
                                                                @csrf @method('DELETE')
                                                                <x-button type="submit" variant="icon-danger" size="inline" class="w-5 text-center"><i class="fa-solid fa-trash-can"></i></x-button>
                                                            </form>
                                                        @else
                                                            <span class="w-5 inline-block" aria-hidden="true"></span>
                                                        @endif
                                                    </div>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="border border-dashed border-slate-200 rounded-md py-4 text-center text-slate-400">لا توجد حركات وظيفية مسجلة حالياً.</div>
                    @endif
                </div>
            @endif

            {{-- جدول 4: العقود (للمتعاقدين بالساعات) --}}
            @if($employee->isHourly())
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-compact font-extrabold text-slate-800 flex items-center gap-1.5">
                            <i class="fa-solid fa-file-contract text-slate-400 text-2xs"></i>
                            <span>العقود</span>
                        </h3>
                        @if($canCreateEmp ?? $canManage)
                            <x-button type="button" variant="secondary" size="xs" onclick="openContractModal()" class="px-2.5 py-1 rounded-md text-primary border-slate-200 hover:border-primary/40">
                                <i class="fa-solid fa-plus text-2xs"></i>
                                <span>عقد</span>
                            </x-button>
                        @endif
                    </div>

                    @if(($employee->hourlyContractor?->contracts?->count() ?? 0) > 0)
                        {{-- بطاقات الهاتف للعقود --}}
                        <div class="md:hidden space-y-2.5">
                            @foreach($employee->hourlyContractor->contracts as $cnt)
                                <div class="border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-extrabold text-slate-900 text-xs">{{ $cnt->contract_number ?: '—' }}</span>
                                        <span class="px-2 py-0.5 rounded text-2xs font-bold border {{ $cnt->isActive() ? 'bg-primary/10 text-primary border-primary/20' : 'bg-rose-50 text-rose-700 border-rose-200' }}">{{ $cnt->isActive() ? 'سارٍ' : 'منتهٍ' }}</span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                        <div>
                                            <span class="text-slate-400 block">الساعات</span>
                                            <span class="font-bold text-slate-800">{{ $cnt->weekly_hours ?? '—' }}</span>
                                        </div>
                                        <div>
                                            <span class="text-slate-400 block">المدة</span>
                                            <span class="font-bold text-slate-700">{{ $cnt->contract_start_date?->format('Y-m-d') }} — {{ $cnt->contract_end_date?->format('Y-m-d') ?? 'مفتوح' }}</span>
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-end gap-2 pt-1.5 border-t border-slate-200/70">
                                        <a href="{{ route('employees.contracts.print', [$employee->employee_id, $cnt->contract_id]) }}" target="_blank" class="text-primary hover:underline" title="طباعة"><i class="fa-solid fa-print"></i></a>
                                        @if($canUpdateEmp)
                                            <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('employees.contracts.update', [$employee->employee_id, $cnt->contract_id]) }}" :data-contract="$cnt->toJson()" onclick="openContractModal(this)" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                        @endif
                                        @if($canDeleteEmp)
                                            <form method="POST" action="{{ route('employees.contracts.destroy', [$employee->employee_id, $cnt->contract_id]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="icon-danger" size="inline" title="حذف"><i class="fa-solid fa-trash-can"></i></x-button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                            <table class="w-full text-right text-xs border-collapse">
                                <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 text-compact">
                                    <tr>
                                        <th class="p-2.5 border-l border-slate-300">رقم العقد</th>
                                        <th class="p-2.5 border-l border-slate-300">الساعات</th>
                                        <th class="p-2.5 border-l border-slate-300">المدة</th>
                                        <th class="p-2.5 border-l border-slate-300">الحالة</th>
                                        <th class="p-2.5 text-left w-28">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    @foreach($employee->hourlyContractor->contracts as $cnt)
                                        <tr>
                                            <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">{{ $cnt->contract_number ?: '—' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $cnt->weekly_hours ?? '—' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $cnt->contract_start_date?->format('Y-m-d') }} — {{ $cnt->contract_end_date?->format('Y-m-d') ?? 'مفتوح' }}</td>
                                            <td class="p-2.5 border-l border-slate-200 font-bold {{ $cnt->isActive() ? 'text-primary' : 'text-rose-700' }}">{{ $cnt->isActive() ? 'سارٍ' : 'منتهٍ' }}</td>
                                            <td class="p-2.5 text-left whitespace-nowrap">
                                                <div class="flex items-center justify-end gap-2">
                                                    <a href="{{ route('employees.contracts.print', [$employee->employee_id, $cnt->contract_id]) }}" target="_blank" class="text-primary hover:underline w-5 text-center" title="طباعة"><i class="fa-solid fa-print"></i></a>
                                                    @if($canUpdateEmp)
                                                        <x-button type="button" variant="icon-ghost" size="inline" class="w-5 text-center" data-update-url="{{ route('employees.contracts.update', [$employee->employee_id, $cnt->contract_id]) }}" :data-contract="$cnt->toJson()" onclick="openContractModal(this)" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                                    @endif
                                                    @if($canDeleteEmp)
                                                        <form method="POST" action="{{ route('employees.contracts.destroy', [$employee->employee_id, $cnt->contract_id]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline-flex">
                                                            @csrf @method('DELETE')
                                                            <x-button type="submit" variant="icon-danger" size="inline" class="w-5 text-center" title="حذف"><i class="fa-solid fa-trash-can"></i></x-button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="border border-dashed border-slate-200 rounded-md py-4 text-center text-slate-400">لا توجد عقود مسجلة حالياً.</div>
                    @endif
                </div>
            @endif
        </section>
