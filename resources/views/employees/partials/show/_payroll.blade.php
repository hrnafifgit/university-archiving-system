        {{-- 7. كشوف الراتب --}}
        @if($employee->payrollRecords->count() > 0 || $canManage)
            <section id="content-tab-payrolls" class="p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">كشوف الراتب ({{ $employee->payrollRecords->count() }})</h2>
                    @if($canManage)
                        <x-button type="button" variant="link-primary" size="inline" onclick="openPayrollModal()">+ كشف راتب</x-button>
                    @endif
                </div>
                @if($employee->payrollRecords->count() > 0)
                    <div class="overflow-x-auto border border-slate-300 rounded">
                        <table class="w-full text-right text-xs border-collapse">
                            <thead class="text-slate-700 font-bold border-b border-slate-300 text-compact">
                                <tr>
                                    <th class="p-2.5 border-l border-slate-200">الشهر</th>
                                    <th class="p-2.5 border-l border-slate-200">حالة الصرف</th>
                                    <th class="p-2.5 border-l border-slate-200">الوظيفة</th>
                                    <th class="p-2.5 border-l border-slate-200">الدرجة</th>
                                    @if($canManage)<th class="p-2.5 text-center w-20">إجراء</th>@endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                @foreach($employee->payrollRecords as $pr)
                                    <tr>
                                        <td class="p-2.5 border-l border-slate-200 font-bold text-primary">{{ $pr->payroll_month }}</td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-800">{{ $pr->payrollStatus?->status_name_ar ?? '—' }}</td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $pr->jobTitle?->title_name_ar ?? '—' }}</td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $pr->jobGrade?->grade_name_ar ?? '—' }}</td>
                                        @if($canManage)
                                            <td class="p-2.5 text-center whitespace-nowrap">
                                                <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('employees.payrolls.update', [$employee->employee_id, $pr->payroll_id]) }}" :data-payroll="$pr->toJson()" onclick="openPayrollModal(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                                <form method="POST" action="{{ route('employees.payrolls.destroy', [$employee->employee_id, $pr->payroll_id]) }}" data-confirm="تأكيد الحذف؟" class="inline">
                                                    @csrf @method('DELETE')
                                                    <x-button type="submit" variant="icon-danger" size="inline" class="mr-1"><i class="fa-solid fa-trash-can"></i></x-button>
                                                </form>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-slate-400 text-xs">لا توجد كشوف راتب مسجلة.</p>
                @endif
            </section>
        @endif

