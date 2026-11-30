<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmployeeRequest;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\HourlyContractor;
use App\Models\OrganizationalUnit;
use App\Models\PayrollRecord;
use App\Models\University;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\ReferenceCacheService;
use App\Services\WorkflowService;
use App\Services\XlsxSpreadsheetService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EmployeeController extends Controller
{
    /**
     * التحقق من صلاحية الوصول إلى ملف موظف محدد.
     */
    private function findVisibleEmployeeOrFail(string $id): Employee
    {
        $user = $this->currentUser();
        $exists = Employee::where('employee_id', $id)->exists();

        if (! $exists) {
            abort(404, 'ملف الكادر غير موجود.');
        }

        $employee = Employee::visibleTo($user)->where('employee_id', $id)->first();
        if (! $employee) {
            abort(403, 'عذراً، لا تملك صلاحية الاطلاع على ملف هذا الكادر خارج نطاق وحدتك التنظيمية.');
        }

        return $employee;
    }

    /**
     * دليل وسجلات الكادر مع دعم الفلاتر الشاملة والبحث السريع وصلاحيات النطاق
     */
    public function index(Request $request)
    {
        $user = $this->currentUser();
        if ($user && $user->isSelfOnly() && ! $request->expectsJson() && ! $request->ajax()) {
            return $user->employee_id
                ? redirect()->route('profile.self')
                : redirect()->route('account.show');
        }

        $isArchivedView = $request->boolean('archived');

        $query = Employee::visibleTo($user)
            ->approvedOnly()
            ->withCount('documents')
            ->with([
                'currentUnitAssignment.organizationalUnit.parent',
                'latestUnitAssignment.organizationalUnit.parent',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
                'administrativeStaff.currentGradeAssignment.jobGrade',
                'administrativeStaff.latestGradeAssignment.jobGrade',
                'hourlyContractor.latestContract',
                'currentEmployment.employmentStatus',
                'currentEmployment.jobPosition',
                'currentEmployment.jobTitle',
                'latestEmployment.employmentStatus',
                'latestEmployment.jobPosition',
                'latestEmployment.jobTitle',
                'latestPayroll.payrollStatus',
                'qualifications.level',
                'photoDocument.currentVersion',
            ]);

        $this->applyDirectoryFilters($query, $request);

        $employees = $query->orderByDesc('is_active_record')
            ->orderBy('full_name_ar')
            ->paginate(15)
            ->withQueryString();

        $totalMatched = $employees->total();

        if ($request->ajax() || $request->boolean('ajax')) {
            $page = $employees->currentPage();
            $perPage = $employees->perPage();
            $startIndex = ($page - 1) * $perPage;

            return response()->json([
                'html' => view('employees._rows', compact('employees', 'startIndex'))->render(),
                'mobile_html' => view('employees._mobile_cards', compact('employees', 'startIndex'))->render(),
                'nextPage' => $page + 1,
                'hasMore' => $employees->hasMorePages(),
                'loadedCount' => min($page * $perPage, $totalMatched),
                'total' => $totalMatched,
            ]);
        }

        $unitsQuery = OrganizationalUnit::where('is_active', true);
        if ($user) {
            $unitIds = $user->accessibleUnitIds();
            if ($unitIds !== null) {
                if (empty($unitIds)) {
                    $unitsQuery->whereRaw('1 = 0');
                } else {
                    $unitsQuery->whereIn('organizational_unit_id', $unitIds);
                }
            }
        }

        $units = $unitsQuery->orderBy('unit_name_ar')->get();
        $colleges = OrganizationalUnit::where('is_active', true)
            ->whereIn('unit_type', ['faculty', 'college', 'center', 'administration'])
            ->when($user, function ($q) use ($user) {
                $ids = $user->accessibleUnitIds();
                if ($ids !== null) {
                    if (empty($ids)) {
                        $q->whereRaw('1 = 0');
                    } else {
                        $q->where(function ($sub) use ($ids) {
                            $sub->whereIn('organizational_unit_id', $ids)
                                ->orWhereHas('children', fn ($c) => $c->whereIn('organizational_unit_id', $ids));
                        });
                    }
                }
            })
            ->orderBy('unit_name_ar')
            ->get();

        $ranks = ReferenceCacheService::academicRanks();
        $statuses = ReferenceCacheService::employmentStatuses();
        $positions = ReferenceCacheService::jobPositions();
        $payrollStatuses = ReferenceCacheService::payrollStatuses();

        return view('employees.index', compact(
            'employees',
            'colleges',
            'units',
            'ranks',
            'statuses',
            'positions',
            'payrollStatuses',
            'isArchivedView',
            'totalMatched'
        ));
    }

    /**
     * البحث الفوري (AJAX) عن الكادر ضمن النطاق التنظيمي المصرح به
     */
    public function search(Request $request)
    {
        $user = $this->currentUser();
        $q = trim((string) ($request->input('q') ?? $request->input('search', '')));

        if ($q === '') {
            return response()->json([]);
        }

        $items = Employee::visibleTo($user)
            ->approvedOnly()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'academicStaff',
                'administrativeStaff',
                'hourlyContractor.latestContract',
            ])
            ->search($q, true)
            ->limit(15)
            ->get()
            ->map(function (Employee $emp) {
                $unitName = $emp->current_unit?->unit_name_ar ?? 'غير محدد';

                return [
                    'id' => $emp->employee_id,
                    'employee_id' => $emp->employee_id,
                    'full_name_ar' => $emp->full_name_ar,
                    'employee_number' => $emp->employee_number,
                    'national_id' => $emp->national_id,
                    'unit_name' => $unitName,
                    'staff_type' => $emp->staff_type_label,
                    'text' => $emp->full_name_ar.($emp->employee_number ? ' ('.$emp->employee_number.')' : ''),
                ];
            });

        return response()->json($items);
    }

    /**
     * شاشة فتح ملف كادر جديد بالبيانات الرئيسية المشتركة وصفات الكيانات الخاصة بكل تصنيف والبيانات المرتبطة
     */
    public function create()
    {
        $user = $this->currentUser();
        $allowedIds = ($user && ! $user->hasGlobalUnrestrictedAccess())
            ? $user->accessibleUnitIds()
            : null;

        $colleges = OrganizationalUnit::with(['children' => function ($q) use ($allowedIds) {
            $q->where('is_active', true)->orderBy('unit_name_ar');
            if ($allowedIds !== null) {
                if (empty($allowedIds)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->whereIn('organizational_unit_id', $allowedIds);
                }
            }
        }])
            ->where('is_active', true)
            ->whereNull('parent_unit_id')
            ->when($allowedIds !== null, function ($q) use ($allowedIds) {
                if (empty($allowedIds)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->where(function ($sub) use ($allowedIds) {
                        $sub->whereIn('organizational_unit_id', $allowedIds)
                            ->orWhereHas('children', fn ($c) => $c->whereIn('organizational_unit_id', $allowedIds));
                    });
                }
            })
            ->orderBy('unit_name_ar')
            ->get();

        $specializations = ReferenceCacheService::specializations();
        $qualLevels = ReferenceCacheService::qualificationLevels();
        $ranks = ReferenceCacheService::academicRanks();
        $grades = ReferenceCacheService::jobGrades();
        $employmentStatuses = ReferenceCacheService::employmentStatuses();
        $jobPositions = ReferenceCacheService::jobPositions();
        $jobTitles = ReferenceCacheService::jobTitles();
        $payrollStatuses = ReferenceCacheService::payrollStatuses();
        $universities = ReferenceCacheService::universities();
        $countries = ReferenceCacheService::countries();
        $documentTypes = ReferenceCacheService::documentTypes();

        return view('employees.create', compact(
            'colleges',
            'specializations',
            'qualLevels',
            'ranks',
            'grades',
            'employmentStatuses',
            'jobPositions',
            'jobTitles',
            'payrollStatuses',
            'universities',
            'countries',
            'documentTypes'
        ));
    }

    /**
     * حفظ ملف كادر جديد مع تطبيق قواعد الـ ISA الكلية وسجلاته التكميلية عند توفرها
     */
    public function store(StoreEmployeeRequest $request)
    {
        $user = $this->currentUser();
        $validated = $request->validated();

        if ($user && ! empty($validated['organizational_unit_id']) && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return back()->withInput()->withErrors([
                'organizational_unit_id' => 'لا تملك صلاحية إضافة كوادر لهذه الوحدة التنظيمية.',
            ]);
        }

        if ($user && ! $user->canAccessStaffType($validated['staff_type'], $validated['job_classification'] ?? null)) {
            return back()->withInput()->withErrors([
                'staff_type' => 'لا تملك صلاحية إضافة كادر من هذا التصنيف ضمن نطاقك النوعي المحدد.',
            ]);
        }

        $rankHistoryInputs = collect($validated['rank_histories'] ?? [])
            ->filter(fn ($r) => is_array($r) && ! empty($r['academic_rank_id']))
            ->values();

        if (in_array($validated['staff_type'], ['academic', 'dual'], true)) {
            $singleRankId = $validated['academic_rank_id'] ?? ($rankHistoryInputs->count() === 1 ? $rankHistoryInputs->first()['academic_rank_id'] : null);
            if ($singleRankId && $rankHistoryInputs->count() <= 1) {
                $initialRank = \App\Models\AcademicRank::find($singleRankId);
                if ($initialRank && (int) $initialRank->rank_order < 3 && \App\Models\AcademicRank::where('rank_order', '>=', 3)->exists()) {
                    return back()->withInput()->withErrors([
                        'academic_rank_id' => "لا يمكن تعيين الكادر الجديد مباشرة على رتبة ({$initialRank->rank_name_ar}) دون التدرج في الرتب العلمية السابقة.",
                    ]);
                }
            }
        }

        $requiresAccreditation = $user && ! $user->isSuperAdmin();

        $employee = DB::transaction(function () use ($validated, $request, $user, $requiresAccreditation, $rankHistoryInputs) {
            $staffType = $validated['staff_type'];
            $rawEmpNumber = trim((string) ($validated['employee_number'] ?? ''));

            // المتعاقد لا يملك رقماً وظيفياً افتراضياً ما لم يُمرَّر صراحة للتوافق
            $empNumber = match (true) {
                $rawEmpNumber !== '' => $rawEmpNumber,
                $staffType === 'hourly' => null,
                default => 'EMP-'.now()->format('y').'-'.strtoupper(Str::random(5)),
            };

            $isActiveRecord = true;
            if (! empty($validated['employment_status_id'])) {
                $status = EmploymentStatus::find($validated['employment_status_id']);
                $isActiveRecord = $status ? (bool) $status->is_active_status : true;
            }

            $generalNotes = trim((string) ($validated['notes'] ?? ''));

            $employee = Employee::create([
                'employee_number' => $empNumber,
                'national_id' => $validated['national_id'] ?? null,
                'full_name_ar' => $validated['full_name_ar'],
                'gender' => StaffConstants::normalizeGender($validated['gender']) ?? StaffConstants::GENDER_MALE,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'place_of_birth' => $validated['place_of_birth'] ?? null,
                'phone_number' => $validated['phone_number'] ?? null,
                'address' => $validated['address'] ?? null,
                'email' => $validated['email'] ?? null,
                'first_appointment_date' => $validated['first_appointment_date'] ?? ($validated['start_date'] ?? null),
                'initial_appointing_entity' => $validated['initial_appointing_entity'] ?? null,
                'exact_specialization_id' => $validated['exact_specialization_id'] ?? null,
                'appointment_qual_level_id' => $validated['appointment_qual_level_id'] ?? null,
                'notes' => $generalNotes !== '' ? $generalNotes : null,
                'approval_status' => $requiresAccreditation ? 'pending' : ($validated['approval_status'] ?? 'approved'),
                'is_active_record' => $isActiveRecord,
            ]);

            $effectiveStartDate = $validated['start_date']
                ?? $validated['academic_appointment_date']
                ?? $validated['admin_appointment_date']
                ?? $validated['contract_start_date']
                ?? now()->toDateString();

            if (in_array($staffType, ['academic', 'dual'], true)) {
                AcademicStaff::create([
                    'employee_id' => $employee->employee_id,
                    'academic_appointment_date' => $validated['academic_appointment_date'] ?? ($validated['start_date'] ?? null),
                    'is_department_head' => ! empty($validated['is_department_head']),
                ]);

                if ($rankHistoryInputs->isNotEmpty()) {
                    $hasExplicitCurrentRank = $rankHistoryInputs->contains(fn ($r) => ! empty($r['is_current']));
                    foreach ($rankHistoryInputs as $idx => $rItem) {
                        AcademicRankHistory::create([
                            'employee_id' => $employee->employee_id,
                            'academic_rank_id' => $rItem['academic_rank_id'],
                            'start_date' => $rItem['start_date'] ?? ($validated['academic_appointment_date'] ?? $effectiveStartDate),
                            'end_date' => $rItem['end_date'] ?? null,
                            'is_current' => $hasExplicitCurrentRank
                                ? ! empty($rItem['is_current'])
                                : ($idx === $rankHistoryInputs->count() - 1),
                        ]);
                    }
                } elseif (! empty($validated['academic_rank_id'])) {
                    AcademicRankHistory::create([
                        'employee_id' => $employee->employee_id,
                        'academic_rank_id' => $validated['academic_rank_id'],
                        'start_date' => $validated['academic_appointment_date'] ?? $effectiveStartDate,
                        'is_current' => true,
                    ]);
                }
            }

            if (in_array($staffType, ['administrative', 'dual'], true)) {
                AdministrativeStaff::create([
                    'employee_id' => $employee->employee_id,
                    'admin_appointment_date' => $validated['admin_appointment_date'] ?? ($validated['start_date'] ?? null),
                    'contract_type' => $validated['contract_type'] ?? null,
                ]);

                $gradeHistoryInputs = collect($validated['grade_histories'] ?? [])
                    ->filter(fn ($g) => is_array($g) && ! empty($g['job_grade_id']))
                    ->values();

                if ($gradeHistoryInputs->isNotEmpty()) {
                    $hasExplicitCurrentGrade = $gradeHistoryInputs->contains(fn ($g) => ! empty($g['is_current']));
                    foreach ($gradeHistoryInputs as $idx => $gItem) {
                        AdministrativeGradeHistory::create([
                            'employee_id' => $employee->employee_id,
                            'job_grade_id' => $gItem['job_grade_id'],
                            'start_date' => $gItem['start_date'] ?? ($validated['admin_appointment_date'] ?? $effectiveStartDate),
                            'end_date' => $gItem['end_date'] ?? null,
                            'is_current' => $hasExplicitCurrentGrade
                                ? ! empty($gItem['is_current'])
                                : ($idx === $gradeHistoryInputs->count() - 1),
                        ]);
                    }
                } elseif (! empty($validated['job_grade_id'])) {
                    AdministrativeGradeHistory::create([
                        'employee_id' => $employee->employee_id,
                        'job_grade_id' => $validated['job_grade_id'],
                        'start_date' => $validated['admin_appointment_date'] ?? $effectiveStartDate,
                        'is_current' => true,
                    ]);
                }
            }

            if ($staffType === 'hourly') {
                $hasContractInput = ! empty($validated['contract_start_date'])
                    || ! empty($validated['contract_end_date'])
                    || ! empty($validated['weekly_hours'])
                    || ! empty($validated['contract_number'])
                    || isset($validated['approved_wage']);

                $contractStart = $hasContractInput
                    ? ($validated['contract_start_date'] ?? $effectiveStartDate)
                    : null;

                $hourly = HourlyContractor::create([
                    'employee_id' => $employee->employee_id,
                    'first_contract_date' => $validated['first_contract_date'] ?? $contractStart,
                    'job_classification' => $validated['job_classification'] ?? null,
                    'contract_start_date' => $contractStart,
                    'contract_end_date' => $validated['contract_end_date'] ?? null,
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                ]);

                if ($hasContractInput && $contractStart) {
                    $hourly->syncPrimaryContract([
                        'contract_number' => ! empty($validated['contract_number'])
                            ? $validated['contract_number']
                            : ContractorContract::nextContractNumberForDate($contractStart),
                        'wage_system' => $validated['wage_system'] ?? 'hourly',
                        'approved_wage' => $validated['approved_wage'] ?? null,
                        'contract_start_date' => $contractStart,
                        'contract_end_date' => $validated['contract_end_date'] ?? null,
                        'weekly_hours' => $validated['weekly_hours'] ?? null,
                        'notes' => $validated['contract_notes'] ?? null,
                    ]);
                }
            }

            $targetUnitId = $validated['organizational_unit_id'] ?? null;
            if (! $targetUnitId && $user && ! $user->isSuperAdmin() && ! $user->isUniversityAdmin() && $user->scope_unit_id) {
                $targetUnitId = $user->scope_unit_id;
            }
            if ($targetUnitId) {
                EmployeeUnitAssignment::create([
                    'employee_id' => $employee->employee_id,
                    'organizational_unit_id' => $targetUnitId,
                    'start_date' => $validated['unit_start_date'] ?? $effectiveStartDate,
                    'is_primary_unit' => true,
                ]);
            }

            if (
                ! empty($validated['employment_status_id'])
                || ! empty($validated['job_position_id'])
                || ! empty($validated['job_title_id'])
            ) {
                EmploymentRecord::create([
                    'employee_id' => $employee->employee_id,
                    'employment_status_id' => $validated['employment_status_id'] ?? null,
                    'job_position_id' => $validated['job_position_id'] ?? null,
                    'job_title_id' => $validated['job_title_id'] ?? null,
                    'start_date' => $validated['start_date'] ?? $effectiveStartDate,
                    'is_primary' => true,
                    'notes' => 'التعيين الأساسي الأولي عند فتح الملف',
                ]);

                $employee->syncDerivedActiveFlag();
            }

            if (
                ! empty($validated['payroll_status_id'])
                || ! empty($validated['payroll_month'])
                || ! empty($validated['payroll_job_title_id'])
                || ! empty($validated['payroll_job_grade_id'])
            ) {
                PayrollRecord::create([
                    'employee_id' => $employee->employee_id,
                    'payroll_month' => ! empty($validated['payroll_month']) ? trim($validated['payroll_month']) : now()->format('Y-m'),
                    'payroll_status_id' => $validated['payroll_status_id'] ?? null,
                    'job_title_id' => $validated['payroll_job_title_id'] ?? ($validated['job_title_id'] ?? null),
                    'job_grade_id' => $validated['payroll_job_grade_id'] ?? ($validated['job_grade_id'] ?? null),
                    'notes' => $validated['payroll_notes'] ?? 'كشف الراتب الأولي عند فتح الملف',
                ]);
            }

            $decision = null;
            if (! empty($validated['decision_number'])) {
                $decision = EmployeeDecision::createForAssignment($employee, $validated['decision_number'], [
                    'issue_date' => $effectiveStartDate,
                    'effective_start_date' => $effectiveStartDate,
                    'is_valid' => true,
                ]);
            }

            $qualification = null;
            $qualInputs = collect($validated['qualifications'] ?? [])
                ->filter(fn ($q) => is_array($q) && ! empty($q['qualification_level_id']))
                ->values();

            if ($qualInputs->isNotEmpty()) {
                $hasExplicitHighest = $qualInputs->contains(fn ($q) => ! empty($q['is_highest_qualification']));
                foreach ($qualInputs as $idx => $qItem) {
                    $univId = $qItem['university_id'] ?? null;
                    $countryId = $qItem['country_id'] ?? null;
                    if ($univId && ! $countryId) {
                        $countryId = University::where('university_id', $univId)->value('country_id');
                    }

                    $isHighest = $hasExplicitHighest
                        ? ! empty($qItem['is_highest_qualification'])
                        : ($idx === $qualInputs->count() - 1);

                    $createdQual = EmployeeQualification::create([
                        'employee_id' => $employee->employee_id,
                        'qualification_level_id' => $qItem['qualification_level_id'],
                        'specialization_id' => $qItem['specialization_id'] ?? ($validated['exact_specialization_id'] ?? null),
                        'university_id' => $univId,
                        'country_id' => $countryId,
                        'degree_title' => $qItem['degree_title'] ?? 'مؤهل علمي',
                        'grade_or_gpa' => $qItem['grade_or_gpa'] ?? null,
                        'study_mode' => $qItem['study_mode'] ?? null,
                        'graduation_date' => $qItem['graduation_date'] ?? null,
                        'award_date' => $qItem['award_date'] ?? null,
                        'is_highest_qualification' => $isHighest,
                        'verification_status' => $qItem['verification_status'] ?? 'verified',
                    ]);
                    $qualification ??= $createdQual;
                }
            } elseif (! empty($validated['qualification_level_id'])) {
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

                $countryId = $validated['country_id'] ?? null;
                if ($univId && ! $countryId) {
                    $countryId = University::where('university_id', $univId)->value('country_id');
                }

                $gradDate = $validated['graduation_date'] ?? null;
                if (! $gradDate && ! empty($validated['graduation_year'])) {
                    $gradDate = $validated['graduation_year'].'-06-01';
                }

                $qualification = EmployeeQualification::create([
                    'employee_id' => $employee->employee_id,
                    'qualification_level_id' => $validated['qualification_level_id'],
                    'specialization_id' => $validated['qual_specialization_id'] ?? ($validated['exact_specialization_id'] ?? null),
                    'university_id' => $univId,
                    'country_id' => $countryId,
                    'degree_title' => $validated['degree_title'] ?? ($validated['qual_title'] ?? 'مؤهل علمي'),
                    'grade_or_gpa' => $validated['grade_or_gpa'] ?? null,
                    'study_mode' => $validated['study_mode'] ?? null,
                    'graduation_date' => $gradDate,
                    'award_date' => $validated['award_date'] ?? null,
                    'is_highest_qualification' => true,
                    'verification_status' => $validated['verification_status'] ?? 'verified',
                ]);
            }

            if ($request->hasFile('photo_file')) {
                DocumentStorageService::storeEmployeePhoto($employee, $request->file('photo_file'));
            }

            if ($request->hasFile('document_file')) {
                DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), [
                    'document_type_id' => $validated['document_type_id'] ?? null,
                    'qualification_id' => $qualification?->qualification_id,
                    'decision_id' => $decision?->decision_id,
                    'document_title' => $validated['document_title'] ?? 'مسوغ التعيين الأولي',
                    'auto_link_number' => $validated['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                    'document_date' => $effectiveStartDate,
                    'is_confidential' => false,
                ]);
            }

            foreach ($validated['documents'] ?? [] as $idx => $docItem) {
                $docFile = $request->file("documents.{$idx}.document_file");
                if (! $docFile) {
                    continue;
                }
                DocumentStorageService::storeEmployeeDocument($employee, $docFile, [
                    'document_type_id' => $docItem['document_type_id'] ?? null,
                    'qualification_id' => $qualification?->qualification_id,
                    'decision_id' => $decision?->decision_id,
                    'document_title' => $docItem['document_title'] ?? ('وثيقة مرفقة #' . ($idx + 1)),
                    'auto_link_number' => $docItem['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                    'document_date' => $effectiveStartDate,
                    'is_confidential' => false,
                ]);
            }

            AuditLogService::log('EMPLOYEE_CREATE', 'employees', $employee->employee_id, null, [
                'full_name_ar' => $employee->full_name_ar,
                'employee_number' => $employee->employee_number,
                'staff_type' => $staffType,
                'approval_status' => $employee->approval_status,
            ]);

            if ($requiresAccreditation && $user) {
                $authority = $staffType === 'hourly'
                    ? 'hr'
                    : (in_array($staffType, ['academic', 'dual'], true) ? 'academic_affairs' : 'hr');
                WorkflowService::submitChangeRequest(
                    $user,
                    $employee,
                    'personal_data',
                    ['approval_status' => 'approved'],
                    'employees',
                    $employee->employee_id,
                    ['approval_status' => 'pending'],
                    'طلب اعتماد إدراج كادر جديد وارد من المستخدم المخول',
                    'accreditation',
                    $authority,
                    $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
                );
            }

            return $employee;
        });

        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', $requiresAccreditation
                ? 'تم تسجيل الملف بانتظار المراجعة وإرسال طلب الاعتماد إلى الجهة المختصة.'
                : 'تم فتح ملف الكادر وإنشاء جميع السجلات والروابط بنجاح.');
    }

    /**
     * عرض الملف الشخصي للمستخدم نفسه دون اشتراط صلاحية الاطلاع على دليل الكادر.
     */
    public function myProfile()
    {
        $user = $this->currentUser();
        if (! $user || ! $user->employee_id) {
            return redirect()->route('account.show')
                ->with('error', 'حسابك غير مرتبط بسجل كادر لعرض الملف الشخصي.');
        }
        return $this->show($user->employee_id);
    }

    /**
     * عرض الملف الموحد للكادر 360° بجميع التبويبات التاريخية والمرفقات
     */
    public function show($id)
    {
        $user = $this->currentUser();
        $sessionEmpId = session('logged_employee_id');
        $isOwnProfile = ($user && $user->employee_id && (string) $user->employee_id === (string) $id)
            || ($sessionEmpId && (string) $sessionEmpId === (string) $id);
        if (! $isOwnProfile && (! $user || ! $user->hasPermission('employees.view'))) {
            abort(403, 'ليس لديك صلاحية لعرض ملف هذا الموظف.');
        }

        $employee = $isOwnProfile
            ? Employee::findOrFail($id)
            : $this->findVisibleEmployeeOrFail($id);

        $employee->load([
            'photoDocument.currentVersion',
            'exactSpecialization',
            'appointmentQualLevel',
            'unitAssignments.organizationalUnit.parent',
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'academicStaff.rankHistories.academicRank',
            'academicStaff.currentRankAssignment.academicRank',
            'academicStaff.latestRankAssignment.academicRank',
            'administrativeStaff.gradeHistories.jobGrade',
            'administrativeStaff.currentGradeAssignment.jobGrade',
            'administrativeStaff.latestGradeAssignment.jobGrade',
            'hourlyContractor.contracts.documents.currentVersion',
            'hourlyContractor.latestContract',
            'employmentRecords.employmentStatus',
            'employmentRecords.jobPosition',
            'employmentRecords.jobTitle',
            'currentEmployment.employmentStatus',
            'currentEmployment.jobPosition',
            'currentEmployment.jobTitle',
            'latestEmployment.employmentStatus',
            'latestEmployment.jobPosition',
            'latestEmployment.jobTitle',
            'payrollRecords.payrollStatus',
            'payrollRecords.jobTitle',
            'payrollRecords.jobGrade',
            'latestPayroll.payrollStatus',
            'latestPayroll.jobTitle',
            'latestPayroll.jobGrade',
            'qualifications.level',
            'qualifications.university',
            'qualifications.specialization',
            'qualifications.country',
            'qualifications.dispatchDecision.type',
            'documents.currentVersion',
            'documents.versions',
            'documents.documentType',
            'documents.qualification.level',
            'documents.decision.type',
            'documents.contract',
            'decisions.type',
            'decisions.documents.currentVersion',
            'changeRequests.requestedBy.employee',
            'changeRequests.approvals.approver.employee',
        ]);

        $user = $this->currentUser();
        $canViewConfidential = $user && (
            $user->canViewConfidentialDocuments()
            || ($user->employee_id && (string) $user->employee_id === (string) $employee->employee_id)
        );
        if (! $canViewConfidential) {
            $employee->setRelation(
                'documents',
                $employee->documents->filter(fn ($doc) => ! $doc->is_confidential)->values()
            );
        }

        $allowedIds = ($user && ! $user->hasGlobalUnrestrictedAccess())
            ? $user->accessibleUnitIds()
            : null;

        $colleges = OrganizationalUnit::with(['children' => function ($q) use ($allowedIds) {
            $q->where('is_active', true)->orderBy('unit_name_ar');
            if ($allowedIds !== null) {
                if (empty($allowedIds)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->whereIn('organizational_unit_id', $allowedIds);
                }
            }
        }])
            ->where('is_active', true)
            ->whereNull('parent_unit_id')
            ->when($allowedIds !== null, function ($q) use ($allowedIds) {
                if (empty($allowedIds)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->where(function ($sub) use ($allowedIds) {
                        $sub->whereIn('organizational_unit_id', $allowedIds)
                            ->orWhereHas('children', fn ($c) => $c->whereIn('organizational_unit_id', $allowedIds));
                    });
                }
            })
            ->orderBy('unit_name_ar')
            ->get();

        $allUnits = OrganizationalUnit::with('parent')
            ->where('is_active', true)
            ->when($allowedIds !== null, function ($q) use ($allowedIds) {
                if (empty($allowedIds)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->whereIn('organizational_unit_id', $allowedIds);
                }
            })
            ->orderBy('unit_name_ar')
            ->get();

        $ranks = ReferenceCacheService::academicRanks();
        $titles = ReferenceCacheService::jobTitles();
        $grades = ReferenceCacheService::jobGrades();
        $specializations = ReferenceCacheService::specializations();
        $statuses = ReferenceCacheService::employmentStatuses();
        $positions = ReferenceCacheService::jobPositions();
        $payrollStatuses = ReferenceCacheService::payrollStatuses();
        $decisionTypes = ReferenceCacheService::decisionTypes()->where('is_active', true)->values();
        $qualLevels = ReferenceCacheService::qualificationLevels();
        $docTypes = ReferenceCacheService::documentTypes();
        $universities = ReferenceCacheService::universities()->where('is_active', true)->values();
        $countries = ReferenceCacheService::countries();

        return view('employees.show', compact(
            'employee',
            'colleges',
            'allUnits',
            'ranks',
            'titles',
            'grades',
            'specializations',
            'statuses',
            'positions',
            'payrollStatuses',
            'decisionTypes',
            'qualLevels',
            'docTypes',
            'universities',
            'countries'
        ));
    }

    /**
     * أرشفة وتعطيل ملف الكادر بشكل منطقي دون فقد التاريخ الوظيفي
     */
    public function destroy($id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $old = ['is_active_record' => $employee->is_active_record];

        $employee->update(['is_active_record' => false]);

        AuditLogService::log('EMPLOYEE_ARCHIVE', 'employees', $employee->employee_id, $old, [
            'is_active_record' => false,
        ]);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.index')
            ->with('success', 'تم أرشفة ملف الكادر وتعطيله دون المساس بسجلاته التاريخية.');
    }

    /**
     * إعادة تنشيط ملف كادر مؤرشف
     */
    public function restore($id)
    {
        $employee = $this->findVisibleEmployeeOrFail($id);
        $old = ['is_active_record' => $employee->is_active_record];

        $employee->update(['is_active_record' => true]);

        AuditLogService::log('EMPLOYEE_RESTORE', 'employees', $employee->employee_id, $old, [
            'is_active_record' => true,
        ]);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إعادة تنشيط ملف الكادر بنجاح.');
    }

    /**
     * تصدير دليل الكوادر (Excel .xlsx أو CSV UTF-8) وفق الفلاتر الحالية
     */
    public function export(Request $request, XlsxSpreadsheetService $spreadsheet)
    {
        $user = $this->currentUser();
        $query = Employee::visibleTo($user);
        $this->applyDirectoryFilters($query, $request);

        return $this->spreadsheetExportResponse($request, $spreadsheet, $query, 'employees_directory');
    }

    /**
     * تصدير السجلات المحددة يدوياً بصيغة Excel أو CSV (Stage 6).
     */
    public function bulkExport(Request $request, XlsxSpreadsheetService $spreadsheet)
    {
        $validated = $request->validate([
            'employee_ids' => 'required|array|min:1|max:500',
            'employee_ids.*' => 'uuid',
            'format' => 'nullable|in:csv,xlsx',
        ]);

        $user = $this->currentUser();
        $query = Employee::visibleTo($user)->whereIn('employee_id', $validated['employee_ids']);

        return $this->spreadsheetExportResponse($request, $spreadsheet, $query, 'employees_selected');
    }

    /**
     * نقل وتكليف دفعة من الكوادر إلى وحدة تنظيمية جديدة ضمن معاملة ذرية (Stage 6).
     */
    public function bulkTransfer(Request $request)
    {
        $validated = $request->validate([
            'employee_ids' => 'required|array|min:1|max:200',
            'employee_ids.*' => 'uuid',
            'organizational_unit_id' => 'required|exists:organizational_units,organizational_unit_id',
            'start_date' => 'required|date',
            'decision_number' => 'nullable|string|max:100',
        ]);

        $user = $this->currentUser();
        if ($user && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            abort(403, 'لا تملك صلاحية نقل كوادر إلى هذه الوحدة التنظيمية.');
        }

        $employees = Employee::whereIn('employee_id', $validated['employee_ids'])->get();
        if ($employees->isEmpty()) {
            return back()->with('error', 'لم يتم العثور على أي كوادر مطابقة للتحديد.');
        }

        foreach ($employees as $emp) {
            if ($user && ! $user->canAccessEmployee($emp)) {
                abort(403, 'تضمن التحديد كادراً خارج نطاق وحدتك التنظيمية.');
            }
        }

        DB::transaction(function () use ($employees, $validated) {
            $decisionNum = trim((string) ($validated['decision_number'] ?? ''));

            foreach ($employees as $emp) {
                EmployeeUnitAssignment::where('employee_id', $emp->employee_id)
                    ->where('is_primary_unit', true)
                    ->whereNull('end_date')
                    ->update([
                        'is_primary_unit' => false,
                        'end_date' => $validated['start_date'],
                    ]);

                EmployeeUnitAssignment::create([
                    'employee_id' => $emp->employee_id,
                    'organizational_unit_id' => $validated['organizational_unit_id'],
                    'start_date' => $validated['start_date'],
                    'is_primary_unit' => true,
                ]);

                if ($decisionNum !== '') {
                    EmployeeDecision::createForAssignment($emp, $decisionNum, [
                        'effective_start_date' => $validated['start_date'],
                        'notes' => 'قرار نقل تنظيمي جماعي',
                    ]);
                }
            }
        });

        AuditLogService::log('EMPLOYEE_BULK_TRANSFER', 'employees', null, null, [
            'count' => $employees->count(),
            'target_unit_id' => $validated['organizational_unit_id'],
            'start_date' => $validated['start_date'],
            'decision_number' => $validated['decision_number'] ?? null,
        ]);
        StaffConstants::clearStatsCache();

        return redirect()->route('employees.index')
            ->with('success', "تم نقل وتكليف ({$employees->count()}) كادراً إلى الوحدة التنظيمية بنجاح.");
    }

    /**
     * أرشفة أو إعادة تنشيط دفعة من الكوادر المحددين (Stage 6).
     */
    public function bulkStatus(Request $request)
    {
        $validated = $request->validate([
            'employee_ids' => 'required|array|min:1|max:200',
            'employee_ids.*' => 'uuid',
            'action' => 'required|in:archive,restore',
        ]);

        $user = $this->currentUser();
        $employees = Employee::whereIn('employee_id', $validated['employee_ids'])->get();
        if ($employees->isEmpty()) {
            return back()->with('error', 'لم يتم العثور على أي كوادر مطابقة للتحديد.');
        }

        foreach ($employees as $emp) {
            if ($user && ! $user->canAccessEmployee($emp)) {
                abort(403, 'تضمن التحديد كادراً خارج نطاق وحدتك التنظيمية.');
            }
        }

        $activeFlag = $validated['action'] === 'restore';

        DB::transaction(function () use ($employees, $activeFlag) {
            Employee::whereIn('employee_id', $employees->pluck('employee_id')->all())
                ->update(['is_active_record' => $activeFlag]);
        });

        AuditLogService::log('EMPLOYEE_BULK_STATUS', 'employees', null, null, [
            'action' => $validated['action'],
            'count' => $employees->count(),
            'employee_ids' => $employees->pluck('employee_id')->all(),
        ]);
        StaffConstants::clearStatsCache();

        $label = $activeFlag ? 'إعادة تنشيط' : 'أرشفة وتعطيل';

        return back()->with('success', "تم {$label} ({$employees->count()}) ملف كادر بنجاح.");
    }

    private function spreadsheetExportResponse(Request $request, XlsxSpreadsheetService $spreadsheet, Builder $baseQuery, string $prefix)
    {
        $employees = $baseQuery->with([
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'academicStaff.currentRankAssignment.academicRank',
            'academicStaff.latestRankAssignment.academicRank',
            'administrativeStaff.currentGradeAssignment.jobGrade',
            'administrativeStaff.latestGradeAssignment.jobGrade',
            'hourlyContractor.latestContract',
            'currentEmployment.employmentStatus',
            'currentEmployment.jobPosition',
            'currentEmployment.jobTitle',
            'latestEmployment.employmentStatus',
            'latestEmployment.jobPosition',
            'latestEmployment.jobTitle',
            'latestPayroll.payrollStatus',
            'exactSpecialization',
            'qualifications.level',
        ])->orderByDesc('is_active_record')->orderBy('full_name_ar')->get();

        $headers = [
            'الرقم الوظيفي',
            'الرقم الوطني',
            'الاسم الكامل',
            'الجنس',
            'فئة الكادر (ISA)',
            'الكلية / الوحدة الأم',
            'الوحدة / القسم الحالي',
            'الرتبة العلمية',
            'المسمى الوظيفي',
            'الموقف الوظيفي',
            'الحالة الوظيفية',
            'حالة الراتب الأخيرة',
            'التخصص الدقيق',
            'حالة الاعتماد',
            'تعارض الأدوار',
            'نشط',
        ];

        $rows = [];
        foreach ($employees as $emp) {
            $unit = $emp->current_unit;
            $collegeName = $unit?->parent?->unit_name_ar ?? $unit?->unit_name_ar ?? '';
            $deptName = $unit?->parent ? $unit->unit_name_ar : '';
            $empRec = $emp->active_employment;

            $rows[] = [
                $emp->employee_number,
                $emp->national_id,
                $emp->full_name_ar,
                $emp->gender_label,
                $emp->staff_type_label,
                $collegeName,
                $deptName,
                $emp->current_academic_rank?->rank_name_ar ?? '',
                $empRec?->jobTitle?->title_name_ar ?? '',
                $empRec?->jobPosition?->position_name_ar ?? '',
                $empRec?->employmentStatus?->status_name_ar ?? '',
                $emp->latestPayroll?->payrollStatus?->status_name_ar ?? '',
                $emp->exactSpecialization?->specialization_name_ar ?? '',
                StaffConstants::approvalStatusLabel($emp->approval_status ?? 'approved'),
                $emp->hasDualRoleConflict() ? 'نعم — تعارض أدوار' : 'لا',
                $emp->is_active_record ? 'نعم' : 'لا',
            ];
        }

        $stamp = now()->format('Ymd_His');
        if (strtolower((string) $request->input('format', 'csv')) === 'xlsx') {
            return $spreadsheet->downloadXlsx("{$prefix}_{$stamp}.xlsx", $headers, $rows, 'دليل الكادر');
        }

        return $spreadsheet->streamCsv("{$prefix}_{$stamp}.csv", $headers, $rows);
    }

    /**
     * تطبيق فلاتر البحث والتصفية الموحدة على دليل الكادر
     */
    private function applyDirectoryFilters(Builder $query, Request $request): void
    {
        $term = trim((string) ($request->input('search') ?? $request->input('q', '')));
        if ($term !== '') {
            $query->search($term, true);
        }

        if ($request->filled('staff_type')) {
            $type = $request->input('staff_type');
            if ($type === 'academic') {
                $query->whereHas('academicStaff');
            } elseif ($type === 'administrative') {
                $query->whereHas('administrativeStaff');
            } elseif ($type === 'dual') {
                $query->whereHas('academicStaff')->whereHas('administrativeStaff');
            } elseif ($type === 'hourly') {
                $query->whereHas('hourlyContractor');
            }
        }

        if ($request->filled('college_id')) {
            $unitIds = OrganizationalUnit::selfAndDescendantIds((string) $request->input('college_id'));
            $query->whereHas('unitAssignments', function (Builder $u) use ($unitIds) {
                $u->where('is_primary_unit', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentUnitAssignment'))
                    ->whereIn('organizational_unit_id', $unitIds);
            });
        }

        if ($request->filled('unit_id')) {
            $unitId = $request->input('unit_id');
            $query->whereHas('unitAssignments', function (Builder $u) use ($unitId) {
                $u->where('is_primary_unit', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentUnitAssignment'))
                    ->where('organizational_unit_id', $unitId);
            });
        }

        if ($request->filled('rank_id')) {
            $rankId = $request->input('rank_id');
            $query->whereHas('academicStaff.rankHistories', function (Builder $r) use ($rankId) {
                $r->where('is_current', true)->where('academic_rank_id', $rankId);
            });
        }

        if ($request->filled('status_id')) {
            $statusId = $request->input('status_id');
            $query->whereHas('employmentRecords', function (Builder $e) use ($statusId) {
                $e->where('is_primary', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentEmployment'))
                    ->where('employment_status_id', $statusId);
            });
        }

        if ($request->filled('position_id')) {
            $positionId = $request->input('position_id');
            $query->whereHas('employmentRecords', function (Builder $e) use ($positionId) {
                $e->where('is_primary', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentEmployment'))
                    ->where('job_position_id', $positionId);
            });
        }

        if ($request->filled('payroll_status_id')) {
            $payrollStatusId = $request->input('payroll_status_id');
            $query->whereHas('latestPayroll', fn (Builder $p) => $p->where('payroll_status_id', $payrollStatusId));
        }

        if ($request->filled('approval_status')) {
            $query->where('approval_status', $request->input('approval_status'));
        }

        if ($request->boolean('conflict')) {
            $query->whereHas('administrativeStaff')->where(function (Builder $c) {
                $c->whereHas('academicStaff')
                    ->orWhereHas('qualifications.level', fn (Builder $l) => $l
                        ->whereIn('level_code', ['DOCTORATE', 'PROF_DOCTORATE', 'PHD'])
                        ->orWhere('level_name_ar', 'like', '%دكتوراه%'));
            });
        }

        if ($request->has('archived')) {
            $query->where('is_active_record', ! $request->boolean('archived'));
        } elseif ($request->filled('active')) {
            if ($request->input('active') === '1') {
                $query->where('is_active_record', true);
            } elseif ($request->input('active') === '0') {
                $query->where('is_active_record', false);
            }
        }
    }
}
