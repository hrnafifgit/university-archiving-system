        {{-- التقييم الفصلي (متاح لجميع الكوادر: أكاديمي / إداري / متعاقد) --}}
        @php
            $empEvaluations = $employee->evaluations ?? collect();
            $latestEval = $empEvaluations->first();
            $canAddEval = ($canManage ?? false) && ! ($isOwnProfile ?? false);
            $canRemoveEval = ($canDeleteEmp ?? false) || (bool) (($authUser ?? \App\Models\AppUser::current())?->isSuperAdmin() ?? false);
        @endphp
        <section id="content-tab-evaluations" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">
                    التقييم الفصلي ({{ $empEvaluations->count() }})
                </h2>
                @if($canAddEval)
                    <x-button type="button" onclick="openModal('modal-new-evaluation')" variant="link-primary" size="inline">
                        + إضافة تقييم فصلي
                    </x-button>
                @endif
            </div>

            @if($latestEval)
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div class="bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-1.5">
                        <div class="flex items-center justify-between text-compact text-slate-500 font-bold">
                            <span>مستوى الأداء الوظيفي</span>
                            <span class="font-mono text-primary font-extrabold" dir="ltr">{{ number_format($latestEval->performance_score, 0) }}%</span>
                        </div>
                        <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                            <div class="h-full bg-primary rounded-full" style="width: {{ min(100, max(0, $latestEval->performance_score)) }}%"></div>
                        </div>
                    </div>

                    <div class="bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-1.5">
                        <div class="flex items-center justify-between text-compact text-slate-500 font-bold">
                            <span>مستوى الانضباط</span>
                            <span class="font-mono text-emerald-700 font-extrabold" dir="ltr">{{ number_format($latestEval->discipline_score, 0) }}%</span>
                        </div>
                        <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                            <div class="h-full bg-emerald-600 rounded-full" style="width: {{ min(100, max(0, $latestEval->discipline_score)) }}%"></div>
                        </div>
                    </div>

                    <div class="bg-slate-50 border border-slate-200 rounded-lg p-3 flex items-center justify-between gap-2">
                        <div>
                            <div class="text-compact text-slate-500 font-bold">المعدل العام ({{ $latestEval->semester_label }})</div>
                            <div class="text-xs font-extrabold text-slate-800 mt-0.5">{{ $latestEval->academic_year }}</div>
                        </div>
                        <div class="text-left">
                            <div class="font-mono text-base font-extrabold text-slate-900" dir="ltr">{{ number_format($latestEval->overall_score, 1) }}%</div>
                            <x-status-badge :label="$latestEval->grade_label" :tone="$latestEval->grade_tone" />
                        </div>
                    </div>
                </div>
            @endif

            @if($empEvaluations->count() > 0)
                {{-- عرض البطاقات للهاتف --}}
                <div class="md:hidden space-y-2.5">
                    @foreach($empEvaluations as $ev)
                        <div class="border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-extrabold text-primary text-xs">{{ $ev->semester_label }} — <span class="font-mono" dir="ltr">{{ $ev->academic_year }}</span></div>
                                <x-status-badge :label="$ev->grade_label" :tone="$ev->grade_tone" />
                            </div>
                            <div class="grid grid-cols-3 gap-2 text-center text-compact bg-white border border-slate-200 rounded p-2">
                                <div>
                                    <div class="text-slate-400 font-bold">الأداء</div>
                                    <div class="font-mono font-extrabold text-primary mt-0.5" dir="ltr">{{ number_format($ev->performance_score, 0) }}%</div>
                                </div>
                                <div>
                                    <div class="text-slate-400 font-bold">الانضباط</div>
                                    <div class="font-mono font-extrabold text-emerald-700 mt-0.5" dir="ltr">{{ number_format($ev->discipline_score, 0) }}%</div>
                                </div>
                                <div>
                                    <div class="text-slate-400 font-bold">المعدل</div>
                                    <div class="font-mono font-extrabold text-slate-900 mt-0.5" dir="ltr">{{ number_format($ev->overall_score, 1) }}%</div>
                                </div>
                            </div>
                            @if($ev->notes)
                                <p class="text-compact text-slate-600">{{ $ev->notes }}</p>
                            @endif
                            @if($canRemoveEval)
                                <div class="flex justify-end pt-1 border-t border-slate-200/70">
                                    <form method="POST" action="{{ route('employees.evaluations.destroy', [$employee->employee_id, $ev->evaluation_id]) }}" data-confirm="تأكيد حذف هذا التقييم الفصلي؟" data-live-form="employees" class="inline-flex">
                                        @csrf @method('DELETE')
                                        <x-button type="submit" variant="icon-danger" size="inline"><i class="fa-solid fa-trash-can"></i></x-button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- جدول سجل التقييمات الفصلية للشاشات المتوسطة والكبيرة --}}
                <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 text-compact">
                            <tr>
                                <th class="p-2.5 border-l border-slate-300">العام الجامعي</th>
                                <th class="p-2.5 border-l border-slate-300">الفصل</th>
                                <th class="p-2.5 border-l border-slate-300">مستوى الأداء الوظيفي</th>
                                <th class="p-2.5 border-l border-slate-300">مستوى الانضباط</th>
                                <th class="p-2.5 border-l border-slate-300">المعدل العام</th>
                                <th class="p-2.5 border-l border-slate-300">التقدير</th>
                                <th class="p-2.5 border-l border-slate-300">ملاحظات</th>
                                @if($canRemoveEval)
                                    <th class="p-2.5 text-left w-16">إجراء</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($empEvaluations as $ev)
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-mono font-bold text-slate-800 whitespace-nowrap" dir="ltr">{{ $ev->academic_year }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary whitespace-nowrap">{{ $ev->semester_label }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-mono font-extrabold text-primary whitespace-nowrap" dir="ltr">{{ number_format($ev->performance_score, 0) }}%</td>
                                    <td class="p-2.5 border-l border-slate-200 font-mono font-extrabold text-emerald-700 whitespace-nowrap" dir="ltr">{{ number_format($ev->discipline_score, 0) }}%</td>
                                    <td class="p-2.5 border-l border-slate-200 font-mono font-extrabold text-slate-900 whitespace-nowrap" dir="ltr">{{ number_format($ev->overall_score, 1) }}%</td>
                                    <td class="p-2.5 border-l border-slate-200 whitespace-nowrap">
                                        <x-status-badge :label="$ev->grade_label" :tone="$ev->grade_tone" />
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600 max-w-xs truncate" title="{{ $ev->notes }}">{{ $ev->notes ?: '—' }}</td>
                                    @if($canRemoveEval)
                                        <td class="p-2.5 text-left whitespace-nowrap">
                                            <form method="POST" action="{{ route('employees.evaluations.destroy', [$employee->employee_id, $ev->evaluation_id]) }}" data-confirm="تأكيد حذف هذا التقييم الفصلي؟" data-live-form="employees" class="inline-flex">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="icon-danger" size="inline" title="حذف التقييم"><i class="fa-solid fa-trash-can"></i></x-button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="bg-slate-50 border border-dashed border-slate-300 rounded-lg px-4 py-5 text-center text-slate-500 text-compact">
                    لا توجد تقييمات فصلية مسجلة لهذا الكادر حتى الآن.
                </div>
            @endif
        </section>
