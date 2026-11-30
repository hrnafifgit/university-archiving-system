<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveQualificationRequest;
use App\Http\Requests\StoreContractorContractRequest;
use App\Http\Requests\StoreEmploymentRecordRequest;
use App\Http\Requests\UpdateAcademicStaffRequest;
use App\Http\Requests\UpdateAdministrativeStaffRequest;
use App\Http\Requests\UpdateEmployeeBasicRequest;
use App\Http\Requests\UpdateEmploymentRecordRequest;
use App\Http\Requests\UpdateHourlyContractorRequest;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use App\Models\PayrollRecord;
use App\Models\University;
use App\Rules\ValidFileSignature;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeOperationsController extends Controller
{
    private function findVisibleEmployeeOrFail(string $id): Employee
    {
        $user = $this->currentUser();
        if (! Employee::where('employee_id', $id)->exists()) {
            abort(404, 'ملف الكادر غير موجود.');
        }

        $employee = Employee::visibleTo($user)->where('employee_id', $id)->first();
        if (! $employee) {
            abort(403, 'لا تملك صلاحية تعديل ملف كادر خارج نطاق وحدتك التنظيمية.');
        }

        return $employee;
    }

    private function authorizeStaffTypeAccess(string $staffType): void
    {
        $user = $this->currentUser();
        if ($user && ! $user->canAccessStaffType($staffType)) {
            abort(403, 'لا تملك صلاحية إدارة هذا التصنيف الوظيفي ضمن نطاقك النوعي.');
        }
    }

    /**
     * التحقق مما إذا كان المستخدم الحالي غير مدير النظام، وبالتالي يجب توجيه تعديلاته لمسار الاعتماد.
     */
    private function shouldQueueWorkflow(): bool
    {
        $user = $this->currentUser();

        return $user !== null && ! $user->isSuperAdmin();
    }

    /**
     * تحديث البيانات الشخصية والأساسية للكيان الأب (employees)
     */
    public function updateBasic(UpdateEmployeeBasicRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();
        $oldValues = $employee->toArray();

        $newValues = [
            'full_name_ar' => $validated['full_name_ar'],
            'national_id' => $validated['national_id'] ?? null,
            'gender' => StaffConstants::normalizeGender($validated['gender']) ?? $employee->gender,
            'phone_number' => $validated['phone_number'] ?? null,
            'address' => $validated['address'] ?? null,
            'email' => $validated['email'] ?? null,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'place_of_birth' => $validated['place_of_birth'] ?? null,
            'first_appointment_date' => $validated['first_appointment_date'] ?? null,
            'initial_appointing_entity' => $validated['initial_appointing_entity'] ?? null,
            'exact_specialization_id' => $validated['exact_specialization_id'] ?? null,
            'appointment_qual_level_id' => $validated['appointment_qual_level_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($this->shouldQueueWorkflow()) {
            $user = $this->currentUser();
            $diffNew = [];
            $diffOld = [];
            foreach ($newValues as $field => $val) {
                $oldVal = $employee->{$field} instanceof \Carbon\CarbonInterface
                    ? $employee->{$field}->toDateString()
                    : $employee->{$field};
                if ((string) ($oldVal ?? '') !== (string) ($val ?? '')) {
                    $diffNew[$field] = $val;
                    $diffOld[$field] = $oldVal;
                }
            }

            if (empty($diffNew)) {
                return redirect()->route('employees.show', $employee->employee_id)
                    ->with('info', 'لم يتم رصد أي تغييرات جديدة لإرسالها للاعتماد.');
            }

            WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'personal_data',
                $diffNew,
                'employees',
                $employee->employee_id,
                $diffOld,
                'طلب تعديل البيانات الأساسية للكادر',
                'modification',
                null,
                $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل البيانات الأساسية إلى مسار الاعتماد، ولن يُطبق في قاعدة البيانات إلا بعد موافقة مدير النظام.');
        }

        $employee->update(array_merge($newValues, [
            'employee_number' => $validated['employee_number'] ?? $employee->employee_number,
        ]));

        if ($request->hasFile('photo_file')) {
            DocumentStorageService::storeEmployeePhoto($employee, $request->file('photo_file'));
        }

        AuditLogService::log('EMPLOYEE_UPDATE', 'employees', $employee->employee_id, $oldValues, $employee->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث البيانات الأساسية للكادر بنجاح.');
    }

    /**
     * إضافة أو تحديث تخصص الكادر الأكاديمي + الرتبة العلمية الحالية
     */
    public function updateAcademic(UpdateAcademicStaffRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        if ($request->boolean('remove_subtype')) {
            if (! $employee->isAdministrative() && ! $employee->isHourly()) {
                return back()->withErrors([
                    'staff_type' => 'لا يمكن إزالة التصنيف الأكاديمي لأنه التصنيف الوحيد للكادر وفق قاعدة التغطية الكلية (Total ISA).',
                ]);
            }

            $old = $employee->academicStaff?->toArray();
            $employee->academicStaff()?->delete();
            AuditLogService::log('ACADEMIC_REMOVE', 'academic_staff', $employee->employee_id, $old, null);
            StaffConstants::clearStatsCache();

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إزالة المسار الأكاديمي مع بقاء الكادر ضمن تصنيفاته الأخرى.');
        }

        if (! empty($validated['academic_rank_id'])) {
            $rankStart = $validated['rank_start_date']
                ?? $validated['academic_appointment_date']
                ?? now()->toDateString();

            $currentRank = $employee->academicStaff?->currentRankAssignment()->first();
            if (! $currentRank || (string) $currentRank->academic_rank_id !== (string) $validated['academic_rank_id']) {
                $rankError = app(\App\Services\CareerProgressionService::class)->validateAcademicRankAssignment(
                    $employee,
                    (string) $validated['academic_rank_id'],
                    (string) $rankStart,
                    true
                );
                if ($rankError !== null) {
                    return back()->withErrors(['academic_rank_id' => $rankError]);
                }
            }
        }

        DB::transaction(function () use ($employee, $validated) {
            $academic = AcademicStaff::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'academic_appointment_date' => $validated['academic_appointment_date'] ?? now()->toDateString(),
                    'is_department_head' => ! empty($validated['is_department_head']),
                ]
            );

            if (! empty($validated['academic_rank_id'])) {
                $rankStart = $validated['rank_start_date']
                    ?? $validated['academic_appointment_date']
                    ?? now()->toDateString();

                $currentRank = $academic->currentRankAssignment()->first();
                if (! $currentRank || (string) $currentRank->academic_rank_id !== (string) $validated['academic_rank_id']) {
                    $this->closeCurrentAcademicRanks($employee->employee_id, (string) $rankStart);

                    AcademicRankHistory::create([
                        'employee_id' => $employee->employee_id,
                        'academic_rank_id' => $validated['academic_rank_id'],
                        'start_date' => $rankStart,
                        'is_current' => true,
                    ]);
                }
            }

            AuditLogService::log('ACADEMIC_UPDATE', 'academic_staff', $employee->employee_id, null, $academic->toArray());
        });

        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حفظ بيانات الكادر الأكاديمي وتحديث الرتبة العلمية بنجاح.');
    }

    /**
     * إضافة أو تحديث تخصص الكادر الإداري (AdministrativeStaff)
     */
    public function updateAdministrative(UpdateAdministrativeStaffRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('administrative');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        if ($request->boolean('remove_subtype')) {
            if (! $employee->isAcademic() && ! $employee->isHourly()) {
                return back()->withErrors([
                    'staff_type' => 'لا يمكن إزالة التصنيف الإداري لأنه التصنيف الوحيد للكادر وفق قاعدة التغطية الكلية (Total ISA).',
                ]);
            }

            $old = $employee->administrativeStaff?->toArray();
            $employee->administrativeStaff()?->delete();
            AuditLogService::log('ADMIN_REMOVE', 'administrative_staff', $employee->employee_id, $old, null);
            StaffConstants::clearStatsCache();

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إزالة التصنيف الإداري بنجاح.');
        }

        if (! empty($validated['job_grade_id'])) {
            $gradeStart = $validated['grade_start_date']
                ?? $validated['admin_appointment_date']
                ?? now()->toDateString();

            $currentGrade = $employee->administrativeStaff?->currentGradeAssignment()->first();
            if (! $currentGrade || (string) $currentGrade->job_grade_id !== (string) $validated['job_grade_id']) {
                $gradeError = app(\App\Services\CareerProgressionService::class)->validateAdminGradeAssignment(
                    $employee,
                    (string) $validated['job_grade_id'],
                    (string) $gradeStart,
                    true
                );
                if ($gradeError !== null) {
                    return back()->withErrors(['job_grade_id' => $gradeError]);
                }
            }
        }

        $admin = DB::transaction(function () use ($employee, $validated) {
            $admin = AdministrativeStaff::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'admin_appointment_date' => $validated['admin_appointment_date'] ?? now()->toDateString(),
                    'contract_type' => $validated['contract_type'] ?? 'تعيين ثابت',
                ]
            );

            if (! empty($validated['job_grade_id'])) {
                $gradeStart = $validated['grade_start_date']
                    ?? $validated['admin_appointment_date']
                    ?? now()->toDateString();

                $currentGrade = $admin->currentGradeAssignment()->first();
                if (! $currentGrade || (string) $currentGrade->job_grade_id !== (string) $validated['job_grade_id']) {
                    AdministrativeGradeHistory::where('employee_id', $employee->employee_id)
                        ->where('is_current', true)
                        ->whereNull('end_date')
                        ->update([
                            'is_current' => false,
                            'end_date' => $gradeStart,
                        ]);

                    AdministrativeGradeHistory::create([
                        'employee_id' => $employee->employee_id,
                        'job_grade_id' => $validated['job_grade_id'],
                        'start_date' => $gradeStart,
                        'is_current' => true,
                    ]);
                }
            }

            return $admin;
        });

        AuditLogService::log('ADMIN_UPDATE', 'administrative_staff', $employee->employee_id, null, $admin->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حفظ بيانات الكادر الإداري بنجاح.');
    }

    /**
     * إضافة أو تحديث تخصص المتعاقد بالساعات (HourlyContractor)
     */
    public function updateHourly(UpdateHourlyContractorRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('hourly');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        if ($request->boolean('remove_subtype')) {
            if (! $employee->isAcademic() && ! $employee->isAdministrative()) {
                return back()->withErrors([
                    'staff_type' => 'لا يمكن إزالة التعاقد بالساعات لأنه التصنيف الوحيد للكادر وفق قاعدة التغطية الكلية (Total ISA).',
                ]);
            }

            $old = $employee->hourlyContractor?->toArray();
            $employee->hourlyContractor()?->delete();
            AuditLogService::log('HOURLY_REMOVE', 'hourly_contractors', $employee->employee_id, $old, null);
            StaffConstants::clearStatsCache();

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إزالة تصنيف التعاقد بالساعات بنجاح.');
        }

        $startDate = $validated['contract_start_date']
            ?? $employee->hourlyContractor?->contract_start_date?->toDateString()
            ?? now()->toDateString();

        $hourly = HourlyContractor::updateOrCreate(
            ['employee_id' => $employee->employee_id],
            [
                'first_contract_date' => $validated['first_contract_date'] ?? ($employee->hourlyContractor?->first_contract_date ?? $startDate),
                'job_classification' => $validated['job_classification'] ?? $employee->hourlyContractor?->job_classification,
                'contract_start_date' => $startDate,
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ]
        );

        $contractNumber = ! empty($validated['contract_number'])
            ? $validated['contract_number']
            : ($employee->hourlyContractor?->latestContract?->contract_number ?: ContractorContract::nextContractNumberForDate($startDate));

        $hourly->syncPrimaryContract([
            'contract_number' => $contractNumber,
            'wage_system' => $validated['wage_system'] ?? 'hourly',
            'approved_wage' => $validated['approved_wage'] ?? null,
            'contract_start_date' => $startDate,
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLogService::log('HOURLY_UPDATE', 'hourly_contractors', $employee->employee_id, null, $hourly->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حفظ بيانات المتعاقد والعقد بنجاح.');
    }

    /**
     * إضافة عقد جديد لمتعاقد (contractor_contracts 1:N)
     */
    public function storeContract(StoreContractorContractRequest $request, string $id)
    {
        $this->authorizeStaffTypeAccess('hourly');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        $hourly = HourlyContractor::firstOrCreate(
            ['employee_id' => $employee->employee_id],
            [
                'first_contract_date' => $validated['contract_start_date'],
                'contract_start_date' => $validated['contract_start_date'],
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ]
        );

        $contractNumber = ! empty($validated['contract_number'])
            ? trim((string) $validated['contract_number'])
            : ContractorContract::nextContractNumberForDate($validated['contract_start_date']);

        if (ContractorContract::where('employee_id', $employee->employee_id)->where('contract_number', $contractNumber)->exists()) {
            return back()->withErrors([
                'contract_number' => 'رقم العقد مسجل مسبقاً لهذا المتعاقد ولا يمكن تكراره.',
            ]);
        }

        $contract = ContractorContract::create([
            'employee_id' => $employee->employee_id,
            'contract_number' => $contractNumber,
            'wage_system' => $validated['wage_system'],
            'approved_wage' => $validated['approved_wage'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'contract_start_date' => $validated['contract_start_date'],
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        if (! $hourly->first_contract_date) {
            $hourly->update(['first_contract_date' => $validated['contract_start_date']]);
        }

        AuditLogService::log('CONTRACT_CREATE', 'contractor_contracts', $contract->contract_id, null, $contract->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إضافة عقد المتعاقد بنجاح.');
    }

    /**
     * تحديث عقد متعاقد قائم (contractor_contracts)
     */
    public function updateContract(StoreContractorContractRequest $request, string $id, string $contractId)
    {
        $this->authorizeStaffTypeAccess('hourly');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $contract = ContractorContract::where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

        $old = $contract->toArray();
        $validated = $request->validated();

        $contract->update([
            'contract_number' => $validated['contract_number'] ?? null,
            'wage_system' => $validated['wage_system'],
            'approved_wage' => $validated['approved_wage'] ?? null,
            'weekly_hours' => $validated['weekly_hours'] ?? null,
            'contract_start_date' => $validated['contract_start_date'],
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLogService::log('CONTRACT_UPDATE', 'contractor_contracts', $contract->contract_id, $old, $contract->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث بيانات العقد بنجاح.');
    }

    /**
     * حذف عقد متعاقد من سجل العقود
     */
    public function deleteContract(string $id, string $contractId)
    {
        $this->authorizeStaffTypeAccess('hourly');
        $employee = $this->findVisibleEmployeeOrFail($id);
        $contract = ContractorContract::where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

        $old = $contract->toArray();
        $contract->delete();

        AuditLogService::log('CONTRACT_DELETE', 'contractor_contracts', $contractId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف سجل العقد بنجاح.');
    }

    /**
     * عرض وطباعة نموذج عقد متعاقد الرسمي (PDF / Print)
     */
    public function printContract(string $id, string $contractId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $employee->load([
            'hourlyContractor',
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'exactSpecialization',
        ]);

        $contract = ContractorContract::with('documents')
            ->where('employee_id', $employee->employee_id)
            ->where('contract_id', $contractId)
            ->firstOrFail();

        return view('employees.contract_print', [
            'employee' => $employee,
            'contract' => $contract,
        ]);
    }

    /**
     * إضافة تكليف أو انتقال إلى وحدة تنظيمية جديدة (علاقة يعمل_في N:M)
     */
    public function storeUnitAssignment(Request $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $user = $this->currentUser();

        $validated = $request->validate([
            'organizational_unit_id' => 'required|exists:organizational_units,organizational_unit_id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_primary_unit' => 'nullable|boolean',
        ]);

        if ($user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return back()->withErrors([
                'organizational_unit_id' => 'لا تملك صلاحية نقل أو تكليف كوادر إلى هذه الوحدة التنظيمية.',
            ]);
        }

        $isPrimary = $request->has('is_primary_unit') ? $request->boolean('is_primary_unit') : true;

        if ($isPrimary) {
            $currentPrimary = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                ->where('is_primary_unit', true)
                ->whereNull('end_date')
                ->first();
            if ($currentPrimary && $currentPrimary->start_date && (string) $validated['start_date'] < $currentPrimary->start_date->toDateString()) {
                return back()->withErrors([
                    'start_date' => 'تاريخ مباشرة الوحدة الجديدة لا يمكن أن يسبق تاريخ بداية التكليف الأساسي الحالي (' . $currentPrimary->start_date->toDateString() . ').',
                ]);
            }
        }

        $assignment = DB::transaction(function () use ($employee, $validated, $isPrimary) {
            if ($isPrimary) {
                EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->where('is_primary_unit', true)
                    ->whereNull('end_date')
                    ->update([
                        'is_primary_unit' => false,
                        'end_date' => $validated['start_date'],
                    ]);
            }

            return EmployeeUnitAssignment::create([
                'employee_id' => $employee->employee_id,
                'organizational_unit_id' => $validated['organizational_unit_id'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? null,
                'is_primary_unit' => $isPrimary,
            ]);
        });

        AuditLogService::log('UNIT_ASSIGNMENT_CREATE', 'employee_organizational_units', $assignment->unit_assignment_id, null, $assignment->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تسجيل الحركة التنظيمية وتحديث الوحدة بنجاح.');
    }

    /**
     * تعديل حركة وحدة تنظيمية قائمة في علاقة يعمل_في
     */
    public function updateUnitAssignment(Request $request, string $id, string $assignmentId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $user = $this->currentUser();

        $assignment = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
            ->where('unit_assignment_id', $assignmentId)
            ->firstOrFail();

        $validated = $request->validate([
            'organizational_unit_id' => 'required|exists:organizational_units,organizational_unit_id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_primary_unit' => 'nullable|boolean',
        ]);

        if ($user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            abort(403, 'لا تملك صلاحية تعيين وحدة تنظيمية خارج نطاقك.');
        }

        $old = $assignment->toArray();
        $isPrimary = $request->boolean('is_primary_unit');

        DB::transaction(function () use ($employee, $assignment, $validated, $isPrimary) {
            if ($isPrimary && empty($validated['end_date'])) {
                EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->where('unit_assignment_id', '!=', $assignment->unit_assignment_id)
                    ->where('is_primary_unit', true)
                    ->update(['is_primary_unit' => false]);
            }

            $assignment->update([
                'organizational_unit_id' => $validated['organizational_unit_id'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? null,
                'is_primary_unit' => $isPrimary,
            ]);
        });

        AuditLogService::log('UNIT_ASSIGNMENT_UPDATE', 'employee_organizational_units', $assignment->unit_assignment_id, $old, $assignment->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث سجل الوحدة التنظيمية بنجاح.');
    }

    /**
     * إضافة رتبة علمية جديدة في سجل التدرج الأكاديمي (يتدرج_برتبة N:M)
     */
    public function storeRankHistory(Request $request, string $id)
    {
        // Resolve CareerProgressionService
        $careerService = app(\App\Services\CareerProgressionService::class);

        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);

        if (! $employee->isAcademic()) {
            return back()->withErrors([
                'academic_rank_id' => 'سجل التدرج العلمي يقتصر على الكادر الأكاديمي فقط. يرجى تفعيل التصنيف الأكاديمي أولاً.',
            ]);
        }

        $validated = $request->validate([
            'academic_rank_id' => 'required|exists:academic_ranks,academic_rank_id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_current' => 'nullable|boolean',
        ]);

        // Use service to validate rank assignment
        $error = $careerService->validateAcademicRankAssignment($employee, $validated['academic_rank_id'], $validated['start_date'], $request->has('is_current') ? $request->boolean('is_current') : true);
        if ($error) {
            return back()->withErrors(['academic_rank_id' => $error]);
        }

        $isCurrent = $request->has('is_current') ? $request->boolean('is_current') : true;

        $history = DB::transaction(function () use ($employee, $validated, $isCurrent) {
            if ($isCurrent) {
                $this->closeCurrentAcademicRanks($employee->employee_id, (string) $validated['start_date']);
            }

            return AcademicRankHistory::create([
                'employee_id' => $employee->employee_id,
                'academic_rank_id' => $validated['academic_rank_id'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? null,
                'is_current' => $isCurrent,
            ]);
        });

        AuditLogService::log('RANK_HISTORY_CREATE', 'academic_rank_histories', $history->rank_history_id, null, $history->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تسجيل الترقية / الرتبة العلمية في السجل الأكاديمي بنجاح.');
    }

    /**
     * تعديل سجل رتبة علمية في يتدرج_برتبة
     */
    public function updateRankHistory(Request $request, string $id, string $rankHistoryId)
    {
        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);

        $history = AcademicRankHistory::where('employee_id', $employee->employee_id)
            ->where('rank_history_id', $rankHistoryId)
            ->firstOrFail();

        $validated = $request->validate([
            'academic_rank_id' => 'required|exists:academic_ranks,academic_rank_id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_current' => 'nullable|boolean',
        ]);

        $old = $history->toArray();
        $isCurrent = $request->boolean('is_current');

        $careerService = app(\App\Services\CareerProgressionService::class);
        $error = $careerService->validateAcademicRankAssignment(
            $employee,
            (string) $validated['academic_rank_id'],
            (string) $validated['start_date'],
            $isCurrent,
            (string) $history->rank_history_id
        );
        if ($error !== null) {
            return back()->withErrors(['academic_rank_id' => $error]);
        }

        DB::transaction(function () use ($employee, $history, $validated, $isCurrent) {
            if ($isCurrent) {
                AcademicRankHistory::where('employee_id', $employee->employee_id)
                    ->where('rank_history_id', '!=', $history->rank_history_id)
                    ->where('is_current', true)
                    ->update(['is_current' => false]);
            }

            $history->update([
                'academic_rank_id' => $validated['academic_rank_id'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? null,
                'is_current' => $isCurrent,
            ]);
        });

        AuditLogService::log('RANK_HISTORY_UPDATE', 'academic_rank_histories', $history->rank_history_id, $old, $history->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث سجل الرتبة العلمية بنجاح.');
    }

    /**
     * تسجيل حركة وسجل وظيفي جديد (الحالة والموقف والمسمى والدرجة)
     */
    public function storeAssignment(StoreEmploymentRecordRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $user = $this->currentUser();
        $validated = $request->validated();

        if (! empty($validated['organizational_unit_id']) && $user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return back()->withErrors([
                'organizational_unit_id' => 'لا تملك صلاحية تعيين الكادر لوحدة خارج نطاق صلاحياتك.',
            ]);
        }

        $currentPrimaryRecord = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('is_primary', true)
            ->whereNull('end_date')
            ->first();
        if ($currentPrimaryRecord && $currentPrimaryRecord->start_date && (string) $validated['start_date'] < $currentPrimaryRecord->start_date->toDateString()) {
            return back()->withErrors([
                'start_date' => 'تاريخ بداية السجل الوظيفي الجديد لا يمكن أن يسبق تاريخ بداية السجل الحالي (' . $currentPrimaryRecord->start_date->toDateString() . ').',
            ]);
        }

        $record = DB::transaction(function () use ($employee, $validated) {
            EmploymentRecord::where('employee_id', $employee->employee_id)
                ->where('is_primary', true)
                ->whereNull('end_date')
                ->update([
                    'is_primary' => false,
                    'end_date' => $validated['start_date'],
                ]);

            $record = EmploymentRecord::create([
                'employee_id' => $employee->employee_id,
                'employment_status_id' => $validated['employment_status_id'],
                'job_position_id' => $validated['job_position_id'] ?? null,
                'job_title_id' => $validated['job_title_id'] ?? null,
                'start_date' => $validated['start_date'],
                'is_primary' => true,
                'notes' => $validated['notes'] ?? null,
            ]);

            if (! empty($validated['organizational_unit_id'])) {
                EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->where('is_primary_unit', true)
                    ->whereNull('end_date')
                    ->update([
                        'is_primary_unit' => false,
                        'end_date' => $validated['start_date'],
                    ]);

                EmployeeUnitAssignment::create([
                    'employee_id' => $employee->employee_id,
                    'organizational_unit_id' => $validated['organizational_unit_id'],
                    'start_date' => $validated['start_date'],
                    'is_primary_unit' => true,
                ]);
            }

            if (! empty($validated['decision_number'])) {
                EmployeeDecision::createForAssignment($employee, $validated['decision_number'], [
                    'decision_type_id' => $validated['decision_type_id'] ?? null,
                    'issue_date' => $validated['issue_date'] ?? $validated['start_date'],
                    'effective_start_date' => $validated['start_date'],
                    'notes' => $validated['notes'] ?? null,
                ]);
            }

            $employee->syncDerivedActiveFlag();

            return $record;
        });

        AuditLogService::log('EMPLOYMENT_ASSIGNMENT_CREATE', 'employment_records', $record->employment_record_id, null, $record->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إضافة السجل الوظيفي الجديد وتحديث حالة الكادر بنجاح.');
    }

    /**
     * تحديث سجل وظيفي قائم
     */
    public function updateAssignment(UpdateEmploymentRecordRequest $request, string $id, string $assignmentId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        $record = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('employment_record_id', $assignmentId)
            ->firstOrFail();

        $old = $record->toArray();
        $closingPrimary = $record->is_primary && ! empty($validated['end_date']);

        DB::transaction(function () use ($employee, $record, $validated, $closingPrimary) {
            $record->update([
                'employment_status_id' => $validated['employment_status_id'],
                'job_position_id' => $validated['job_position_id'] ?? null,
                'job_title_id' => $validated['job_title_id'] ?? null,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? null,
                'is_primary' => $closingPrimary ? false : $record->is_primary,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($closingPrimary) {
                $fallback = EmploymentRecord::where('employee_id', $employee->employee_id)
                    ->where('employment_record_id', '!=', $record->employment_record_id)
                    ->whereNull('end_date')
                    ->orderByDesc('start_date')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_primary' => true]);
                }
            }

            $employee->syncDerivedActiveFlag();
        });

        AuditLogService::log('EMPLOYMENT_ASSIGNMENT_UPDATE', 'employment_records', $record->employment_record_id, $old, $record->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث السجل الوظيفي بنجاح.');
    }

    /**
     * إضافة كشف راتب جديد (كيان كشف راتب الضعيف التابع للكادر)
     */
    public function storePayrollRecord(Request $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);

        $validated = $request->validate([
            'payroll_month' => [
                'required',
                'string',
                'max:20',
                Rule::unique('payroll_records', 'payroll_month')
                    ->where(fn ($q) => $q->where('employee_id', $employee->employee_id)),
            ],
            'payroll_status_id' => 'nullable|exists:payroll_statuses,payroll_status_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'notes' => 'nullable|string|max:1000',
        ], [
            'payroll_month.unique' => 'يوجد كشف راتب مسجل بالفعل لهذا الشهر لهذا الكادر.',
        ]);

        $payroll = PayrollRecord::create([
            'employee_id' => $employee->employee_id,
            'payroll_month' => trim($validated['payroll_month']),
            'payroll_status_id' => $validated['payroll_status_id'] ?? null,
            'job_title_id' => $validated['job_title_id'] ?? null,
            'job_grade_id' => $validated['job_grade_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLogService::log('PAYROLL_CREATE', 'payroll_records', $payroll->payroll_id, null, $payroll->toArray());

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تسجيل كشف الراتب بنجاح.');
    }

    /**
     * تحديث كشف راتب قائم
     */
    public function updatePayrollRecord(Request $request, string $id, string $payrollId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);

        $payroll = PayrollRecord::where('employee_id', $employee->employee_id)
            ->where('payroll_id', $payrollId)
            ->firstOrFail();

        $validated = $request->validate([
            'payroll_month' => [
                'required',
                'string',
                'max:20',
                Rule::unique('payroll_records', 'payroll_month')
                    ->where(fn ($q) => $q->where('employee_id', $employee->employee_id))
                    ->ignore($payroll->payroll_id, 'payroll_id'),
            ],
            'payroll_status_id' => 'nullable|exists:payroll_statuses,payroll_status_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'notes' => 'nullable|string|max:1000',
        ]);

        $old = $payroll->toArray();

        $payroll->update([
            'payroll_month' => trim($validated['payroll_month']),
            'payroll_status_id' => $validated['payroll_status_id'] ?? null,
            'job_title_id' => $validated['job_title_id'] ?? null,
            'job_grade_id' => $validated['job_grade_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLogService::log('PAYROLL_UPDATE', 'payroll_records', $payroll->payroll_id, $old, $payroll->fresh()->toArray());

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث كشف الراتب بنجاح.');
    }

    /**
     * حذف كشف راتب
     */
    public function deletePayrollRecord(string $id, string $payrollId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);

        $payroll = PayrollRecord::where('employee_id', $employee->employee_id)
            ->where('payroll_id', $payrollId)
            ->firstOrFail();

        $old = $payroll->toArray();
        $payroll->delete();

        AuditLogService::log('PAYROLL_DELETE', 'payroll_records', $payrollId, $old, null);

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف كشف الراتب بنجاح.');
    }

    /**
     * إضافة مؤهل علمي للكادر (تثبت_مؤهلاً)
     */
    public function storeQualification(SaveQualificationRequest $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $validated = $request->validated();

        $univId = $validated['university_id'] ?? null;
        if (! $univId && ! empty($validated['university_name'])) {
            $univ = University::where('university_name_ar', trim($validated['university_name']))
                ->when(! empty($validated['country_id']), fn ($q) => $q->where('country_id', $validated['country_id']))
                ->first()
                ?? University::create([
                    'university_name_ar' => trim($validated['university_name']),
                    'country_id' => $validated['country_id'] ?? null,
                    'is_active' => true,
                ]);
            $univId = $univ->university_id;
        }

        $isHighest = ! empty($validated['is_highest']) || ! empty($validated['is_highest_qualification']);

        $qualError = app(\App\Services\CareerProgressionService::class)->validateQualificationRules(
            $employee,
            (int) $validated['qualification_level_id'],
            (string) $validated['degree_title'],
            $isHighest
        );
        if ($qualError !== null) {
            return back()->withErrors(['qualification_level_id' => $qualError]);
        }

        $qualPayload = [
            'qualification_level_id' => (int) $validated['qualification_level_id'],
            'specialization_id' => $validated['specialization_id'] ?? null,
            'university_id' => $univId,
            'country_id' => $validated['country_id'] ?? null,
            'degree_title' => $validated['degree_title'],
            'grade_or_gpa' => $validated['grade_or_gpa'] ?? null,
            'study_mode' => $validated['study_mode'] ?? null,
            'dispatch_decision_id' => $validated['dispatch_decision_id'] ?? null,
            'graduation_date' => $validated['graduation_date'] ?? null,
            'award_date' => $validated['award_date'] ?? null,
            'is_highest_qualification' => $isHighest,
            'verification_status' => $validated['verification_status'] ?? 'pending',
        ];

        if ($this->shouldQueueWorkflow()) {
            $user = $this->currentUser();
            WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'qualification',
                $qualPayload,
                'employee_qualifications',
                null,
                null,
                'طلب إضافة مؤهل علمي جديد: ' . $validated['degree_title'],
                'modification',
                null,
                $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب إضافة المؤهل العلمي للاعتماد التسلسلي، ولن يُدرج في السجل إلا بعد موافقة مدير النظام.');
        }

        $qualification = DB::transaction(function () use ($employee, $qualPayload, $validated, $isHighest) {
            if ($isHighest) {
                EmployeeQualification::where('employee_id', $employee->employee_id)
                    ->update(['is_highest_qualification' => false]);
            }

            return EmployeeQualification::create(array_merge($qualPayload, [
                'employee_id' => $employee->employee_id,
                'verification_status' => $validated['verification_status'] ?? 'verified',
            ]));
        });

        AuditLogService::log('QUALIFICATION_CREATE', 'employee_qualifications', $qualification->qualification_id, null, $qualification->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إضافة المؤهل العلمي بنجاح.');
    }

    /**
     * تحديث مؤهل علمي قائم
     */
    public function updateQualification(SaveQualificationRequest $request, string $employeeId, string $qualId)
    {
        $employee = $this->findVisibleEmployeeOrFail($employeeId);
        $validated = $request->validated();

        $qualification = EmployeeQualification::where('employee_id', $employee->employee_id)
            ->where('qualification_id', $qualId)
            ->firstOrFail();

        $univId = $validated['university_id'] ?? null;
        if (! $univId && ! empty($validated['university_name'])) {
            $univ = University::where('university_name_ar', trim($validated['university_name']))
                ->when(! empty($validated['country_id']), fn ($q) => $q->where('country_id', $validated['country_id']))
                ->first()
                ?? University::create([
                    'university_name_ar' => trim($validated['university_name']),
                    'country_id' => $validated['country_id'] ?? null,
                    'is_active' => true,
                ]);
            $univId = $univ->university_id;
        }

        $old = $qualification->toArray();
        $isHighest = ! empty($validated['is_highest']) || ! empty($validated['is_highest_qualification']);

        $qualError = app(\App\Services\CareerProgressionService::class)->validateQualificationRules(
            $employee,
            (int) $validated['qualification_level_id'],
            (string) $validated['degree_title'],
            $isHighest,
            (string) $qualification->qualification_id
        );
        if ($qualError !== null) {
            return back()->withErrors(['qualification_level_id' => $qualError]);
        }

        $qualPayload = [
            'qualification_level_id' => (int) $validated['qualification_level_id'],
            'specialization_id' => $validated['specialization_id'] ?? null,
            'university_id' => $univId,
            'country_id' => $validated['country_id'] ?? null,
            'degree_title' => $validated['degree_title'],
            'grade_or_gpa' => $validated['grade_or_gpa'] ?? null,
            'study_mode' => $validated['study_mode'] ?? null,
            'dispatch_decision_id' => $validated['dispatch_decision_id'] ?? null,
            'graduation_date' => $validated['graduation_date'] ?? null,
            'award_date' => $validated['award_date'] ?? null,
            'is_highest_qualification' => $isHighest,
            'verification_status' => $validated['verification_status'] ?? $qualification->verification_status,
        ];

        if ($this->shouldQueueWorkflow()) {
            $user = $this->currentUser();
            $oldPayload = array_intersect_key($old, $qualPayload);
            WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'qualification',
                $qualPayload,
                'employee_qualifications',
                $qualification->qualification_id,
                $oldPayload,
                'طلب تعديل بيانات المؤهل العلمي: ' . $validated['degree_title'],
                'modification',
                null,
                $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
            );

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', 'تم إرسال طلب تعديل المؤهل العلمي للاعتماد التسلسلي، ولن يُطبق إلا بعد موافقة مدير النظام.');
        }

        DB::transaction(function () use ($employee, $qualification, $qualPayload, $isHighest) {
            if ($isHighest) {
                EmployeeQualification::where('employee_id', $employee->employee_id)
                    ->where('qualification_id', '!=', $qualification->qualification_id)
                    ->update(['is_highest_qualification' => false]);
            }

            $qualification->update($qualPayload);
        });

        AuditLogService::log('QUALIFICATION_UPDATE', 'employee_qualifications', $qualification->qualification_id, $old, $qualification->fresh()->toArray());
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تحديث بيانات المؤهل العلمي بنجاح.');
    }

    /**
     * حذف مؤهل علمي
     */
    public function deleteQualification(string $employeeId, string $qualId)
    {
        $employee = $this->findVisibleEmployeeOrFail($employeeId);

        $qualification = EmployeeQualification::where('employee_id', $employee->employee_id)
            ->where('qualification_id', $qualId)
            ->firstOrFail();

        $old = $qualification->toArray();
        $wasHighest = (bool) $qualification->is_highest_qualification;
        $qualification->delete();

        if ($wasHighest) {
            app(\App\Services\CareerProgressionService::class)->syncHighestQualificationOnDelete($employee);
        }

        AuditLogService::log('QUALIFICATION_DELETE', 'employee_qualifications', $qualId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف المؤهل العلمي بنجاح.');
    }

    /**
     * رفع وأرشفة وثيقة جديدة وربطها المباشر بمؤهل أو قرار حسب المخطط
     */
    public function storeDocument(Request $request, string $id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);

        $validated = $request->validate([
            'document_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
            'document_type_id' => 'nullable|exists:document_types,document_type_id',
            'document_title' => 'required|string|max:250',
            'auto_link_number' => 'nullable|string|max:100',
            'document_number' => 'nullable|string|max:100',
            'document_date' => 'nullable|date',
            'is_confidential' => 'nullable|boolean',
            'qualification_id' => [
                'nullable',
                Rule::exists('employee_qualifications', 'qualification_id')
                    ->where(fn ($q) => $q->where('employee_id', $employee->employee_id)),
            ],
            'decision_id' => [
                'nullable',
                'uuid',
                'exists:employee_decisions,decision_id',
                function ($attribute, $value, $fail) use ($employee) {
                    if ($value && ! DocumentStorageService::decisionBelongsToEmployee((string) $value, $employee->employee_id)) {
                        $fail('القرار الإداري المحدد لا يخص هذا الكادر.');
                    }
                },
            ],
            'contract_id' => [
                'nullable',
                Rule::exists('contractor_contracts', 'contract_id')
                    ->where(fn ($q) => $q->where('employee_id', $employee->employee_id)),
            ],
        ]);

        DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), [
            'document_type_id' => $validated['document_type_id'] ?? null,
            'document_title' => $validated['document_title'],
            'auto_link_number' => $validated['auto_link_number'] ?? ($validated['document_number'] ?? null),
            'document_date' => $validated['document_date'] ?? now()->toDateString(),
            'is_confidential' => $request->boolean('is_confidential'),
            'qualification_id' => $validated['qualification_id'] ?? null,
            'decision_id' => $validated['decision_id'] ?? null,
            'contract_id' => $validated['contract_id'] ?? null,
        ]);

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم أرشفة الوثيقة وربطها بالملف الرقمي بنجاح.');
    }

    /**
     * حذف وثيقة أرشيفية ونسخها الفيزيائية
     */
    public function deleteDocument(string $employeeId, string $docId)
    {
        $employee = $this->findVisibleEmployeeOrFail($employeeId);
        $user = $this->currentUser();

        $document = Document::with('versions')
            ->where('employee_id', $employee->employee_id)
            ->where('document_id', $docId)
            ->firstOrFail();

        if ($user && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'غير مصرح لك بحذف وثيقة سرية.');
        }

        DocumentStorageService::deleteDocument($document);

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف الوثيقة وإصداراتها من المستودع الرقمي بنجاح.');
    }

    /**
     * حذف حركة وحدة تنظيمية مع حماية بقاء وحدة واحدة على الأقل للكادر
     */
    public function deleteUnitAssignment(string $id, string $assignmentId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);

        $assignment = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
            ->where('unit_assignment_id', $assignmentId)
            ->firstOrFail();

        if ($employee->unitAssignments()->count() <= 1) {
            return back()->withErrors([
                'unit_assignment' => 'لا يمكن حذف آخر حركة وحدة تنظيمية؛ يجب أن يبقى الكادر مرتبطاً بوحدة تنظيمية واحدة على الأقل.',
            ]);
        }

        $old = $assignment->toArray();
        $wasPrimary = (bool) $assignment->is_primary_unit;

        DB::transaction(function () use ($employee, $assignment, $wasPrimary) {
            $assignment->delete();

            if ($wasPrimary) {
                $fallback = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
                    ->orderByDesc('start_date')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_primary_unit' => true]);
                }
            }
        });

        AuditLogService::log('UNIT_ASSIGNMENT_DELETE', 'employee_organizational_units', $assignmentId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف سجل الوحدة التنظيمية وتحديث الوحدة الأساسية بنجاح.');
    }

    /**
     * حذف سجل رتبة علمية من يتدرج_برتبة مع إعادة اعتماد أحدث رتبة متبقية
     */
    public function deleteRankHistory(string $id, string $rankHistoryId)
    {
        $this->authorizeStaffTypeAccess('academic');
        $employee = $this->findVisibleEmployeeOrFail($id);

        $history = AcademicRankHistory::where('employee_id', $employee->employee_id)
            ->where('rank_history_id', $rankHistoryId)
            ->firstOrFail();

        $old = $history->toArray();
        $wasCurrent = (bool) $history->is_current;

        DB::transaction(function () use ($employee, $history, $wasCurrent) {
            $history->delete();

            if ($wasCurrent) {
                $fallback = AcademicRankHistory::where('employee_id', $employee->employee_id)
                    ->orderByDesc('start_date')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_current' => true, 'end_date' => null]);
                }
            }
        });

        AuditLogService::log('RANK_HISTORY_DELETE', 'academic_rank_histories', $rankHistoryId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف سجل الرتبة العلمية بنجاح.');
    }

    /**
     * حذف حركة سجل وظيفي مع الحفاظ على بقاء سجل واحد على الأقل ومزامنة حالة النشاط
     */
    public function deleteAssignment(string $id, string $assignmentId)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);

        $record = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('employment_record_id', $assignmentId)
            ->firstOrFail();

        if ($employee->employmentRecords()->count() <= 1) {
            return back()->withErrors([
                'employment_record' => 'لا يمكن حذف آخر سجل وظيفي للكادر؛ يمكنك تعديل بياناته بدلاً من الحذف.',
            ]);
        }

        $old = $record->toArray();
        $wasPrimary = (bool) $record->is_primary;

        DB::transaction(function () use ($employee, $record, $wasPrimary) {
            $record->delete();

            if ($wasPrimary) {
                $fallback = EmploymentRecord::where('employee_id', $employee->employee_id)
                    ->orderByDesc('start_date')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_primary' => true]);
                }
            }

            $employee->syncDerivedActiveFlag();
        });

        AuditLogService::log('EMPLOYMENT_ASSIGNMENT_DELETE', 'employment_records', $assignmentId, $old, null);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف السجل الوظيفي ومزامنة حالة الكادر بنجاح.');
    }

    /**
     * تنزيل حزمة أرشيف الوثائق الفعلية للكادر بصيغة ZIP
     */
    public function downloadDocumentsZip(Request $request, string $id)
    {
        $user = $this->currentUser();
        $isOwnProfile = $user && $user->employee_id && (string) $user->employee_id === (string) $id;

        if (! $isOwnProfile && (! $user || ! $user->hasPermission('archive.view|employees.export|reports.view'))) {
            abort(403, 'غير مصرح لك بتنزيل حزمة وثائق الأرشيف.');
        }

        $employee = $isOwnProfile
            ? Employee::findOrFail($id)
            : $this->findVisibleEmployeeOrFail($id);

        $bundle = DocumentStorageService::buildEmployeeArchiveZip($employee, $user);

        if (! $bundle['path'] || $bundle['count'] === 0) {
            return back()->with('error', 'لا توجد ملفات إلكترونية فعلية مرفوعة على القرص لهذا الكادر لتضمينها في حزمة ZIP.');
        }

        AuditLogService::log('EMPLOYEE_ARCHIVE_ZIP_DOWNLOAD', 'employees', $employee->employee_id, null, [
            'files_count' => $bundle['count'],
            'archive_name' => $bundle['filename'],
        ]);

        return response()->download($bundle['path'], $bundle['filename'])->deleteFileAfterSend(true);
    }

    /**
     * إغلاق سجل الرتبة العلمية الحالية بأسلوب آمن خالٍ من دمج النصوص في الاستعلامات.
     */
    private function closeCurrentAcademicRanks(string $employeeId, string $endDate): void
    {
        AcademicRankHistory::where('employee_id', $employeeId)
            ->where('is_current', true)
            ->whereNull('end_date')
            ->update([
                'is_current' => false,
                'end_date' => $endDate,
            ]);

        AcademicRankHistory::where('employee_id', $employeeId)
            ->where('is_current', true)
            ->whereNotNull('end_date')
            ->update(['is_current' => false]);
    }
}
