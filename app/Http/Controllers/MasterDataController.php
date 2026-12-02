<?php

namespace App\Http\Controllers;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AdministrativeGradeHistory;
use App\Models\AppUser;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollRecord;
use App\Models\PayrollStatus;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\UnitType;
use App\Models\University;
use App\Services\AuditLogService;
use App\Services\ReferenceCacheService;
use App\Services\ReferenceLookupService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MasterDataController extends Controller
{
    public function __construct(private readonly ReferenceLookupService $lookups) {}

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'org_units');

        $rootUniv = OrganizationalUnit::with('unitType')
            ->whereNull('parent_unit_id')
            ->first();

        $facultiesQuery = OrganizationalUnit::with([
            'unitType',
            'children' => function ($q) {
                $q->with('unitType')->withCount('unitAssignments')->orderBy('unit_name_ar');
            },
        ])
            ->withCount(['children', 'unitAssignments'])
            ->orderBy('unit_name_ar');

        if ($rootUniv) {
            $facultiesQuery->where('parent_unit_id', $rootUniv->organizational_unit_id);
        } else {
            $facultiesQuery->whereNull('parent_unit_id');
        }
        $faculties = $facultiesQuery->get();

        $docCountsByUnit = Document::query()
            ->join('employee_organizational_units as eua', function ($join) {
                $join->on('documents.employee_id', '=', 'eua.employee_id')
                    ->where('eua.is_primary_unit', true)
                    ->whereNull('eua.end_date');
            })
            ->selectRaw('eua.organizational_unit_id, COUNT(DISTINCT documents.document_id) as docs_count')
            ->groupBy('eua.organizational_unit_id')
            ->pluck('docs_count', 'organizational_unit_id');

        $staffStatsByUnit = DB::table('employee_organizational_units as eua')
            ->join('employees as e', 'e.employee_id', '=', 'eua.employee_id')
            ->leftJoin('academic_staff as ac', 'ac.employee_id', '=', 'e.employee_id')
            ->leftJoin('administrative_staff as ad', 'ad.employee_id', '=', 'e.employee_id')
            ->leftJoin('hourly_contractors as hc', 'hc.employee_id', '=', 'e.employee_id')
            ->where('eua.is_primary_unit', true)
            ->whereNull('eua.end_date')
            ->where('e.is_active_record', true)
            ->where('e.approval_status', 'approved')
            ->selectRaw('
                eua.organizational_unit_id,
                COUNT(DISTINCT e.employee_id) as active_total,
                COUNT(DISTINCT ac.employee_id) as academic_count,
                COUNT(DISTINCT ad.employee_id) as admin_count,
                COUNT(DISTINCT hc.employee_id) as contractor_count
            ')
            ->groupBy('eua.organizational_unit_id')
            ->get()
            ->keyBy('organizational_unit_id');

        $allParentUnits = OrganizationalUnit::with('unitType')
            ->withCount(['children', 'unitAssignments'])
            ->orderBy('unit_name_ar')
            ->get();
        $orgUnitsByParent = $allParentUnits->groupBy('parent_unit_id');
        $allUnitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions(null, onlyActive: false, includeRoot: true);
        $unitTypes = UnitType::withCount('organizationalUnits')
            ->orderBy('sort_order')
            ->orderBy('type_name_ar')
            ->get();
        $activeUnitTypes = ReferenceCacheService::activeUnitTypes();

        $ranks = ReferenceCacheService::academicRanks();
        $grades = ReferenceCacheService::jobGrades();
        $statuses = ReferenceCacheService::employmentStatuses();
        $jobPositions = JobPosition::orderBy('position_name_ar')->get();
        $payrollStatuses = PayrollStatus::orderBy('status_name_ar')->get();
        $documentTypes = DocumentType::orderBy('type_name_ar')->get();
        $jobTitles = JobTitle::orderBy('title_name_ar')->get();
        $decisionTypes = ReferenceCacheService::decisionTypes();
        $universities = ReferenceCacheService::universities();
        $countries = ReferenceCacheService::countries();
        $specializations = Specialization::with('parent')
            ->orderBy('specialization_type')
            ->orderBy('specialization_name_ar')
            ->get();
        $generalSpecializations = $specializations
            ->where('specialization_type', 'general')
            ->values();
        $qualificationLevels = ReferenceCacheService::qualificationLevels();

        return view('master_data.index', compact(
            'tab',
            'rootUniv',
            'faculties',
            'docCountsByUnit',
            'staffStatsByUnit',
            'allParentUnits',
            'orgUnitsByParent',
            'allUnitHierarchyOptions',
            'unitTypes',
            'activeUnitTypes',
            'ranks',
            'grades',
            'statuses',
            'jobPositions',
            'payrollStatuses',
            'documentTypes',
            'jobTitles',
            'decisionTypes',
            'universities',
            'countries',
            'specializations',
            'generalSpecializations',
            'qualificationLevels'
        ));
    }

    // ------------------------------------------------------------------
    // 1. الوحدات التنظيمية (Organizational Units)
    // ------------------------------------------------------------------
    public function storeUnit(Request $request)
    {
        $this->lookups->normalizeCode($request, 'unit_code');
        if ($request->filled('unit_type')) {
            $request->merge(['unit_type' => strtolower(trim((string) $request->input('unit_type')))]);
        }

        $validated = $request->validate([
            'unit_name_ar' => 'required|string|max:200',
            'unit_name_en' => 'nullable|string|max:200',
            'unit_code' => 'required|string|max:50|unique:organizational_units,unit_code',
            'unit_type_id' => 'nullable|integer|exists:unit_types,unit_type_id',
            'unit_type' => 'required_without:unit_type_id|nullable|string|max:30|exists:unit_types,type_code',
            'parent_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'is_active' => 'nullable|boolean',
        ]);

        $unitType = $this->resolveUnitTypeModel($validated);
        $validated['unit_type_id'] = $unitType->unit_type_id;
        $validated['unit_type'] = $unitType->type_code;

        if (empty($validated['parent_unit_id'])) {
            $existingRootId = OrganizationalUnit::rootUnitId();
            if ($existingRootId !== null) {
                if ($unitType->type_code === 'university') {
                    return back()->withErrors([
                        'parent_unit_id' => 'لا يمكن وجود أكثر من جذر واحد (الجامعة) في الهيكل التنظيمي.',
                    ])->withInput();
                }
                $validated['parent_unit_id'] = $existingRootId;
            }
        }

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createUnit($validated, isQuickAdd: false, isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'org_units'])->with('success', 'تمت إضافة الوحدة التنظيمية بنجاح.');
    }

    public function updateUnit(Request $request, $id)
    {
        $unit = OrganizationalUnit::findOrFail($id);
        $this->lookups->normalizeCode($request, 'unit_code');
        if ($request->filled('unit_type')) {
            $request->merge(['unit_type' => strtolower(trim((string) $request->input('unit_type')))]);
        }

        $validated = $request->validate([
            'unit_name_ar' => 'required|string|max:200',
            'unit_name_en' => 'nullable|string|max:200',
            'unit_code' => 'required|string|max:50|unique:organizational_units,unit_code,'.$unit->organizational_unit_id.',organizational_unit_id',
            'unit_type_id' => 'nullable|integer|exists:unit_types,unit_type_id',
            'unit_type' => 'required_without:unit_type_id|nullable|string|max:30|exists:unit_types,type_code',
            'parent_unit_id' => 'nullable|uuid|exists:organizational_units,organizational_unit_id',
            'is_active' => 'nullable|boolean',
        ]);

        $unitType = $this->resolveUnitTypeModel($validated);
        $parentId = $validated['parent_unit_id'] ?? null;
        if ($parentId === null) {
            $otherRootExists = OrganizationalUnit::whereNull('parent_unit_id')
                ->where('organizational_unit_id', '!=', $unit->organizational_unit_id)
                ->exists();
            if ($otherRootExists) {
                if ($unitType->type_code === 'university') {
                    return back()->withErrors([
                        'parent_unit_id' => 'لا يمكن وجود أكثر من جذر واحد (الجامعة) في الهيكل التنظيمي.',
                    ])->withInput();
                }
                $parentId = OrganizationalUnit::rootUnitId();
                $validated['parent_unit_id'] = $parentId;
            }
        }

        if ($parentId === $unit->organizational_unit_id || ($parentId && $this->lookups->wouldCreateCycle(OrganizationalUnit::class, 'organizational_unit_id', 'parent_unit_id', $unit->organizational_unit_id, $parentId))) {
            return back()->withErrors(['parent_unit_id' => 'لا يمكن ربط الوحدة بنفسها أو إنشاء حلقة تبعية هرمية مغلقة.']);
        }

        $old = ['unit_name_ar' => $unit->unit_name_ar, 'unit_code' => $unit->unit_code, 'unit_type_id' => $unit->unit_type_id, 'is_active' => $unit->is_active];
        $unit->update([
            'unit_name_ar' => $validated['unit_name_ar'],
            'unit_name_en' => $validated['unit_name_en'] ?? null,
            'unit_code' => strtoupper($validated['unit_code']),
            'unit_type_id' => $unitType->unit_type_id,
            'parent_unit_id' => $validated['parent_unit_id'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $unit->is_active,
        ]);

        AuditLogService::log('UNIT_UPDATE', 'organizational_units', $unit->organizational_unit_id, $old, array_merge($validated, ['unit_type_id' => $unitType->unit_type_id]));
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'org_units'])->with('success', 'تم تحديث الوحدة التنظيمية بنجاح.');
    }

    private function resolveUnitTypeModel(array $validated): UnitType
    {
        if (! empty($validated['unit_type_id'])) {
            return UnitType::findOrFail((int) $validated['unit_type_id']);
        }

        return UnitType::whereRaw('LOWER(type_code) = ?', [strtolower(trim((string) $validated['unit_type']))])->firstOrFail();
    }

    public function storeUnitType(Request $request)
    {
        if ($request->filled('type_code')) {
            $request->merge(['type_code' => strtolower(trim((string) $request->input('type_code')))]);
        }

        $validated = $request->validate([
            'type_code' => 'required|string|max:30|regex:/^[a-z0-9_]+$/|unique:unit_types,type_code',
            'type_name_ar' => 'required|string|max:100|unique:unit_types,type_name_ar',
            'type_name_en' => 'nullable|string|max:100',
            'is_top_branch' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createUnitType($validated, isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'unit_types'])->with('success', 'تمت إضافة نوع الوحدة بنجاح.');
    }

    public function updateUnitType(Request $request, $id)
    {
        $unitType = UnitType::findOrFail($id);
        if ($request->filled('type_code')) {
            $request->merge(['type_code' => strtolower(trim((string) $request->input('type_code')))]);
        }

        $validated = $request->validate([
            'type_code' => 'required|string|max:30|regex:/^[a-z0-9_]+$/|unique:unit_types,type_code,'.$unitType->unit_type_id.',unit_type_id',
            'type_name_ar' => 'required|string|max:100|unique:unit_types,type_name_ar,'.$unitType->unit_type_id.',unit_type_id',
            'type_name_en' => 'nullable|string|max:100',
            'is_top_branch' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
        ]);

        if ($unitType->type_code === 'university' && $validated['type_code'] !== 'university') {
            return back()->withErrors(['type_code' => 'لا يمكن تغيير رمز النوع الجذري (university).'])->withInput();
        }

        $old = $unitType->toArray();
        $unitType->update([
            'type_code' => $validated['type_code'],
            'type_name_ar' => trim($validated['type_name_ar']),
            'type_name_en' => $validated['type_name_en'] ?? null,
            'is_top_branch' => $request->has('is_top_branch') ? $request->boolean('is_top_branch') : $unitType->is_top_branch,
            'sort_order' => (int) ($validated['sort_order'] ?? $unitType->sort_order),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $unitType->is_active,
        ]);

        AuditLogService::log('UNIT_TYPE_UPDATE', 'unit_types', null, $old, $unitType->toArray());
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'unit_types'])->with('success', 'تم تحديث نوع الوحدة بنجاح.');
    }

    public function destroyUnitType($id)
    {
        $unitType = UnitType::findOrFail($id);

        if ($unitType->type_code === 'university') {
            return back()->with('error', 'لا يمكن حذف نوع الجذر الأساسي للجامعة.');
        }

        if (OrganizationalUnit::where('unit_type_id', $id)->exists()) {
            return back()->with('error', 'لا يمكن حذف نوع وحدة مرتبط بوحدات تنظيمية قائمة.');
        }

        $name = $unitType->type_name_ar;
        $unitType->delete();
        AuditLogService::log('UNIT_TYPE_DELETE', 'unit_types', null, ['name' => $name], null);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'unit_types'])->with('success', "تم حذف نوع الوحدة ({$name}).");
    }

    public function destroyUnit($id)
    {
        $unit = OrganizationalUnit::findOrFail($id);

        if (
            OrganizationalUnit::where('parent_unit_id', $id)->exists()
            || EmployeeUnitAssignment::where('organizational_unit_id', $id)->exists()
            || AppUser::where('scope_unit_id', $id)->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف هذه الوحدة لارتباطها بأقسام فرعية أو سجلات كوادر أو مستخدمين.');
        }

        $name = $unit->unit_name_ar;
        $unit->delete();
        AuditLogService::log('UNIT_DELETE', 'organizational_units', $id, ['name' => $name], null);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'org_units'])->with('success', 'تم حذف الوحدة التنظيمية بنجاح.');
    }

    // ------------------------------------------------------------------
    // 2. الرتب العلمية (Academic Ranks)
    // ------------------------------------------------------------------
    public function storeRank(Request $request)
    {
        $this->lookups->normalizeCode($request, 'rank_code');
        $validated = $request->validate([
            'rank_code' => 'required|string|max:50|unique:academic_ranks,rank_code',
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar',
            'rank_name_en' => 'nullable|string|max:120',
            'rank_order' => 'required|integer|min:1|max:50|unique:academic_ranks,rank_order',
        ]);

        if ($error = $this->lookups->validateRankNameNotQualification($validated['rank_name_ar'])) {
            return redirect()->back()->withErrors(['rank_name_ar' => $error]);
        }

        $this->lookups->createRank($validated, isQuickAdd: false);

        return redirect()->route('master_data.index', ['tab' => 'ranks'])->with('success', 'تم إضافة الرتبة الأكاديمية بنجاح.');
    }

    public function updateRank(Request $request, $id)
    {
        $rank = AcademicRank::findOrFail($id);
        $this->lookups->normalizeCode($request, 'rank_code');
        $validated = $request->validate([
            'rank_code' => 'required|string|max:50|unique:academic_ranks,rank_code,'.$rank->academic_rank_id.',academic_rank_id',
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar,'.$rank->academic_rank_id.',academic_rank_id',
            'rank_name_en' => 'nullable|string|max:120',
            'rank_order' => 'required|integer|min:1|max:50|unique:academic_ranks,rank_order,'.$rank->academic_rank_id.',academic_rank_id',
        ]);

        if ($error = $this->lookups->validateRankNameNotQualification($validated['rank_name_ar'])) {
            return redirect()->back()->withErrors(['rank_name_ar' => $error]);
        }

        $old = ['rank_name_ar' => $rank->rank_name_ar];
        $rank->update([
            'rank_code' => strtoupper($validated['rank_code']),
            'rank_name_ar' => $validated['rank_name_ar'],
            'rank_name_en' => $validated['rank_name_en'] ?? null,
            'rank_order' => $validated['rank_order'],
        ]);

        AuditLogService::log('RANK_UPDATE', 'academic_ranks', $rank->academic_rank_id, $old, $validated);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'ranks'])->with('success', 'تم تعديل الرتبة الأكاديمية بنجاح.');
    }

    public function destroyRank($id)
    {
        $rank = AcademicRank::findOrFail($id);
        if (AcademicRankHistory::where('academic_rank_id', $id)->exists()) {
            return back()->with('error', 'لا يمكن حذف هذه الرتبة لارتباطها بسجل تدرج علمي للكوادر.');
        }

        $name = $rank->rank_name_ar;
        $rank->delete();
        AuditLogService::log('RANK_DELETE', 'academic_ranks', $id, ['name' => $name], null);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'ranks'])->with('success', 'تم حذف الرتبة بنجاح.');
    }

    // ------------------------------------------------------------------
    // 3. الدرجات الوظيفية (Job Grades)
    // ------------------------------------------------------------------
    public function storeGrade(Request $request)
    {
        $this->lookups->normalizeCode($request, 'grade_code');
        $validated = $request->validate([
            'grade_code' => 'required|string|max:50|unique:job_grades,grade_code',
            'grade_name_ar' => 'required|string|max:120|unique:job_grades,grade_name_ar',
            'grade_name_en' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:500',
        ]);

        $this->lookups->createGrade($validated, isQuickAdd: false);

        return redirect()->route('master_data.index', ['tab' => 'grades'])->with('success', 'تمت إضافة الدرجة الوظيفية بنجاح.');
    }

    public function updateGrade(Request $request, $id)
    {
        $grade = JobGrade::findOrFail($id);
        $this->lookups->normalizeCode($request, 'grade_code');
        $validated = $request->validate([
            'grade_code' => 'required|string|max:50|unique:job_grades,grade_code,'.$grade->job_grade_id.',job_grade_id',
            'grade_name_ar' => 'required|string|max:120|unique:job_grades,grade_name_ar,'.$grade->job_grade_id.',job_grade_id',
            'grade_name_en' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:500',
        ]);

        $old = ['grade_name_ar' => $grade->grade_name_ar];
        $grade->update([
            'grade_code' => strtoupper($validated['grade_code']),
            'grade_name_ar' => $validated['grade_name_ar'],
            'grade_name_en' => $validated['grade_name_en'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        AuditLogService::log('GRADE_UPDATE', 'job_grades', $grade->job_grade_id, $old, $validated);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'grades'])->with('success', 'تم تعديل الدرجة الوظيفية بنجاح.');
    }

    public function destroyGrade($id)
    {
        $grade = JobGrade::findOrFail($id);
        if (
            AdministrativeGradeHistory::where('job_grade_id', $id)->exists()
            || PayrollRecord::where('job_grade_id', $id)->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف هذه الدرجة لارتباطها بسجلات وظيفية أو كشوف راتب.');
        }

        $name = $grade->grade_name_ar;
        $grade->delete();
        AuditLogService::log('GRADE_DELETE', 'job_grades', $id, ['name' => $name], null);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'grades'])->with('success', 'تم حذف الدرجة الوظيفية بنجاح.');
    }

    // ------------------------------------------------------------------
    // 4. الحالات الوظيفية (Employment Statuses)
    // ------------------------------------------------------------------
    public function storeStatus(Request $request)
    {
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_code' => 'required|string|max:40|unique:employment_statuses,status_code',
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar',
            'status_name_en' => 'nullable|string|max:120',
            'is_active_status' => 'required|boolean',
        ]);

        $this->lookups->createStatus($validated, isQuickAdd: false, isActiveStatus: (bool) $validated['is_active_status']);

        return redirect()->route('master_data.index', ['tab' => 'statuses'])->with('success', 'تم إضافة الحالة الوظيفية بنجاح.');
    }

    public function updateStatus(Request $request, $id)
    {
        $status = EmploymentStatus::findOrFail($id);
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_code' => 'required|string|max:40|unique:employment_statuses,status_code,'.$status->employment_status_id.',employment_status_id',
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar,'.$status->employment_status_id.',employment_status_id',
            'status_name_en' => 'nullable|string|max:120',
            'is_active_status' => 'required|boolean',
        ]);

        $old = ['status_name_ar' => $status->status_name_ar];
        $status->update([
            'status_code' => strtoupper($validated['status_code']),
            'status_name_ar' => $validated['status_name_ar'],
            'status_name_en' => $validated['status_name_en'] ?? null,
            'is_active_status' => (bool) $validated['is_active_status'],
        ]);

        AuditLogService::log('STATUS_UPDATE', 'employment_statuses', null, $old, $validated);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'statuses'])->with('success', 'تم تحديث الحالة الوظيفية بنجاح.');
    }

    public function destroyStatus($id)
    {
        $status = EmploymentStatus::findOrFail($id);
        if (EmploymentRecord::where('employment_status_id', $id)->exists()) {
            return back()->with('error', 'لا يمكن حذف هذه الحالة لارتباطها بسجلات التعيين الوظيفي للكوادر.');
        }

        $name = $status->status_name_ar;
        $status->delete();
        AuditLogService::log('STATUS_DELETE', 'employment_statuses', null, ['name' => $name, 'id' => $id], null);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'statuses'])->with('success', 'تم حذف الحالة الوظيفية بنجاح.');
    }

    // ------------------------------------------------------------------
    // 5. المواقف الوظيفية (Job Positions)
    // ------------------------------------------------------------------
    public function storeJobPosition(Request $request)
    {
        $this->lookups->normalizeCode($request, 'position_code');
        $validated = $request->validate([
            'position_code' => 'required|string|max:40|unique:job_positions,position_code',
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar',
            'position_name_en' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createJobPosition($validated, isQuickAdd: false, isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'job_positions'])->with('success', 'تم إضافة الموقف الوظيفي بنجاح.');
    }

    public function updateJobPosition(Request $request, $id)
    {
        $pos = JobPosition::findOrFail($id);
        $this->lookups->normalizeCode($request, 'position_code');
        $validated = $request->validate([
            'position_code' => 'required|string|max:40|unique:job_positions,position_code,'.$pos->job_position_id.',job_position_id',
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar,'.$pos->job_position_id.',job_position_id',
            'position_name_en' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['position_name_ar' => $pos->position_name_ar];
        $pos->update([
            'position_code' => strtoupper($validated['position_code']),
            'position_name_ar' => $validated['position_name_ar'],
            'position_name_en' => $validated['position_name_en'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $pos->is_active,
        ]);

        AuditLogService::log('POSITION_UPDATE', 'job_positions', null, $old, $validated);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'job_positions'])->with('success', 'تم تعديل الموقف الوظيفي بنجاح.');
    }

    public function destroyJobPosition($id)
    {
        $pos = JobPosition::findOrFail($id);
        if (EmploymentRecord::where('job_position_id', $id)->exists()) {
            return back()->with('error', 'لا يمكن حذف هذا الموقف الوظيفي لارتباطه بسجلات التعيين الوظيفي للكوادر.');
        }

        $name = $pos->position_name_ar;
        $pos->delete();
        AuditLogService::log('POSITION_DELETE', 'job_positions', null, ['name' => $name, 'id' => $id], null);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'job_positions'])->with('success', 'تم حذف الموقف الوظيفي بنجاح.');
    }

    // ------------------------------------------------------------------
    // 6. حالات كشف الراتب (Payroll Statuses)
    // ------------------------------------------------------------------
    public function storePayrollStatus(Request $request)
    {
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_code' => 'required|string|max:40|unique:payroll_statuses,status_code',
            'status_name_ar' => 'required|string|max:120|unique:payroll_statuses,status_name_ar',
            'scope' => 'required|in:all,academic,administrative',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createPayrollStatus($validated, isQuickAdd: false, isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'payroll_statuses'])->with('success', 'تم إضافة حالة كشف الراتب بنجاح.');
    }

    public function updatePayrollStatus(Request $request, $id)
    {
        $ps = PayrollStatus::findOrFail($id);
        $this->lookups->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_code' => 'required|string|max:40|unique:payroll_statuses,status_code,'.$ps->payroll_status_id.',payroll_status_id',
            'status_name_ar' => 'required|string|max:120|unique:payroll_statuses,status_name_ar,'.$ps->payroll_status_id.',payroll_status_id',
            'scope' => 'required|in:all,academic,administrative',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['status_name_ar' => $ps->status_name_ar];
        $ps->update([
            'status_code' => strtoupper($validated['status_code']),
            'status_name_ar' => $validated['status_name_ar'],
            'scope' => $validated['scope'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $ps->is_active,
        ]);

        AuditLogService::log('PAYROLL_STATUS_UPDATE', 'payroll_statuses', null, $old, $validated);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'payroll_statuses'])->with('success', 'تم تعديل حالة كشف الراتب بنجاح.');
    }

    public function destroyPayrollStatus($id)
    {
        $ps = PayrollStatus::findOrFail($id);
        if (PayrollRecord::where('payroll_status_id', $id)->exists()) {
            return back()->with('error', 'لا يمكن حذف هذه الحالة لارتباطها بسجلات كشوف الراتب.');
        }

        $name = $ps->status_name_ar;
        $ps->delete();
        AuditLogService::log('PAYROLL_STATUS_DELETE', 'payroll_statuses', null, ['name' => $name, 'id' => $id], null);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'payroll_statuses'])->with('success', 'تم حذف حالة كشف الراتب بنجاح.');
    }

    // ------------------------------------------------------------------
    // 7. أنواع الوثائق (Document Types)
    // ------------------------------------------------------------------
    public function storeDocType(Request $request)
    {
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_code' => 'required|string|max:60|unique:document_types,type_code',
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar',
            'type_name_en' => 'nullable|string|max:160',
            'applies_to' => 'required|in:employee,qualification,decision,employment,general',
            'is_required_by_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createDocType($validated, isQuickAdd: false, isRequiredByDefault: $request->boolean('is_required_by_default'), isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'doc_types'])->with('success', 'تم إضافة نوع الوثيقة بنجاح.');
    }

    public function updateDocType(Request $request, $id)
    {
        $dt = DocumentType::findOrFail($id);
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_code' => 'required|string|max:60|unique:document_types,type_code,'.$dt->document_type_id.',document_type_id',
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar,'.$dt->document_type_id.',document_type_id',
            'type_name_en' => 'nullable|string|max:160',
            'applies_to' => 'required|in:employee,qualification,decision,employment,general',
            'is_required_by_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['type_name_ar' => $dt->type_name_ar];
        $dt->update([
            'type_code' => strtoupper($validated['type_code']),
            'type_name_ar' => $validated['type_name_ar'],
            'type_name_en' => $validated['type_name_en'] ?? null,
            'applies_to' => $validated['applies_to'],
            'is_required_by_default' => $request->has('is_required_by_default') ? $request->boolean('is_required_by_default') : $dt->is_required_by_default,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $dt->is_active,
        ]);

        AuditLogService::log('DOCTYPE_UPDATE', 'document_types', $dt->document_type_id, $old, $validated);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'doc_types'])->with('success', 'تم تعديل نوع الوثيقة بنجاح.');
    }

    public function destroyDocType($id)
    {
        $dt = DocumentType::findOrFail($id);
        if (Document::where('document_type_id', $id)->exists()) {
            return back()->with('error', 'لا يمكن حذف هذا النوع لوجود وثائق مؤرشفة مرتبطة به.');
        }

        $name = $dt->type_name_ar;
        $dt->delete();
        AuditLogService::log('DOCTYPE_DELETE', 'document_types', $id, ['name' => $name], null);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'doc_types'])->with('success', 'تم حذف نوع الوثيقة بنجاح.');
    }

    // ------------------------------------------------------------------
    // 8. المسميات الوظيفية (Job Titles)
    // ------------------------------------------------------------------
    public function storeJobTitle(Request $request)
    {
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar',
            'title_name_en' => 'nullable|string|max:180',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createJobTitle($validated, isQuickAdd: false, isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'job_titles'])->with('success', 'تم إضافة المسمى الوظيفي بنجاح.');
    }

    public function updateJobTitle(Request $request, $id)
    {
        $jt = JobTitle::findOrFail($id);
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar,'.$jt->job_title_id.',job_title_id',
            'title_name_en' => 'nullable|string|max:180',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['title_name_ar' => $jt->title_name_ar];
        $jt->update([
            'title_name_ar' => $validated['title_name_ar'],
            'title_name_en' => $validated['title_name_en'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $jt->is_active,
        ]);

        AuditLogService::log('JOBTITLE_UPDATE', 'job_titles', $jt->job_title_id, $old, $validated);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'job_titles'])->with('success', 'تم تعديل المسمى الوظيفي بنجاح.');
    }

    public function destroyJobTitle($id)
    {
        $jt = JobTitle::findOrFail($id);
        if (
            EmploymentRecord::where('job_title_id', $id)->exists()
            || PayrollRecord::where('job_title_id', $id)->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف هذا المسمى الوظيفي لارتباطه بسجلات وظيفية أو كشوف راتب.');
        }

        $name = $jt->title_name_ar;
        $jt->delete();
        AuditLogService::log('JOBTITLE_DELETE', 'job_titles', $id, ['name' => $name], null);
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'job_titles'])->with('success', 'تم حذف المسمى الوظيفي بنجاح.');
    }

    // ------------------------------------------------------------------
    // 9. أنواع القرارات الإدارية (Decision Types)
    // ------------------------------------------------------------------
    public function storeDecisionType(Request $request)
    {
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_code' => 'required|string|max:50|unique:decision_types,type_code',
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar',
            'type_name_en' => 'nullable|string|max:150',
            'requires_end_date' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createDecisionType($validated, isQuickAdd: false, requiresEndDate: $request->boolean('requires_end_date'), isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'decision_types'])->with('success', 'تم إضافة نوع القرار الإداري بنجاح.');
    }

    public function updateDecisionType(Request $request, $id)
    {
        $dt = DecisionType::findOrFail($id);
        $this->lookups->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_code' => 'required|string|max:50|unique:decision_types,type_code,'.$dt->decision_type_id.',decision_type_id',
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar,'.$dt->decision_type_id.',decision_type_id',
            'type_name_en' => 'nullable|string|max:150',
            'requires_end_date' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $old = ['type_name_ar' => $dt->type_name_ar];
        $dt->update([
            'type_code' => strtoupper($validated['type_code']),
            'type_name_ar' => $validated['type_name_ar'],
            'type_name_en' => $validated['type_name_en'] ?? null,
            'requires_end_date' => $request->has('requires_end_date') ? $request->boolean('requires_end_date') : $dt->requires_end_date,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $dt->is_active,
        ]);

        AuditLogService::log('DECISIONTYPE_UPDATE', 'decision_types', null, $old, $validated);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'decision_types'])->with('success', 'تم تعديل نوع القرار الإداري بنجاح.');
    }

    public function destroyDecisionType($id)
    {
        $dt = DecisionType::findOrFail($id);
        if (EmployeeDecision::where('decision_type_id', $id)->exists()) {
            return back()->with('error', 'لا يمكن حذف هذا النوع لوجود قرارات إدارية مسجلة تحت مسماه.');
        }

        $name = $dt->type_name_ar;
        $dt->delete();
        AuditLogService::log('DECISIONTYPE_DELETE', 'decision_types', null, ['name' => $name, 'id' => $id], null);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'decision_types'])->with('success', 'تم حذف نوع القرار بنجاح.');
    }

    // ------------------------------------------------------------------
    // 10. الجامعات المانحة للمؤهلات (Universities)
    // ------------------------------------------------------------------
    public function storeUniversity(Request $request)
    {
        $validated = $request->validate([
            'university_name_ar' => 'required|string|max:220',
            'country_id' => 'nullable|exists:countries,country_id',
        ]);

        $exists = University::where('university_name_ar', $validated['university_name_ar'])
            ->where('country_id', $validated['country_id'] ?? null)
            ->exists();
        if ($exists) {
            return back()->withErrors(['university_name_ar' => 'هذه الجامعة مسجلة بالفعل لهذه الدولة.']);
        }

        $this->lookups->createUniversity($validated, isQuickAdd: false);

        return redirect()->route('master_data.index', ['tab' => 'universities'])->with('success', 'تمت إضافة الجامعة بنجاح.');
    }

    public function updateUniversity(Request $request, $id)
    {
        $u = University::findOrFail($id);
        $validated = $request->validate([
            'university_name_ar' => 'required|string|max:220',
            'country_id' => 'nullable|exists:countries,country_id',
        ]);

        $exists = University::where('university_name_ar', $validated['university_name_ar'])
            ->where('country_id', $validated['country_id'] ?? null)
            ->where('university_id', '!=', $u->university_id)
            ->exists();
        if ($exists) {
            return back()->withErrors(['university_name_ar' => 'يوجد مسمى مطابق لهذه الجامعة في نفس الدولة.']);
        }

        $old = ['university_name_ar' => $u->university_name_ar];
        $u->update([
            'university_name_ar' => $validated['university_name_ar'],
            'country_id' => $validated['country_id'] ?? null,
        ]);

        AuditLogService::log('UNIVERSITY_UPDATE', 'universities', $u->university_id, $old, $validated);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'universities'])->with('success', 'تم تعديل بيانات الجامعة بنجاح.');
    }

    public function destroyUniversity($id)
    {
        $u = University::findOrFail($id);
        if (EmployeeQualification::where('university_id', $id)->exists()) {
            return back()->with('error', 'لا يمكن حذف هذه الجامعة لوجود مؤهلات علمية مسجلة منها.');
        }

        $name = $u->university_name_ar;
        $u->delete();
        AuditLogService::log('UNIVERSITY_DELETE', 'universities', $id, ['name' => $name], null);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'universities'])->with('success', 'تم حذف الجامعة بنجاح.');
    }

    // ------------------------------------------------------------------
    // 11. التخصصات العلمية (Specializations)
    // ------------------------------------------------------------------
    public function storeSpecialization(Request $request)
    {
        $validated = $request->validate([
            'specialization_name_ar' => 'required|string|max:200',
            'specialization_name_en' => 'nullable|string|max:200',
            'specialization_type' => 'required|in:general,sub',
            'parent_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'is_active' => 'nullable|boolean',
        ]);

        $exists = Specialization::where('specialization_name_ar', $validated['specialization_name_ar'])
            ->where('specialization_type', $validated['specialization_type'])
            ->exists();
        if ($exists) {
            return back()->withErrors(['specialization_name_ar' => 'هذا التخصص مسجل بالفعل بنفس النوع.']);
        }

        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $this->lookups->createSpecialization($validated, isQuickAdd: false, isActive: $isActive);

        return redirect()->route('master_data.index', ['tab' => 'specializations'])->with('success', 'تمت إضافة التخصص العلمي بنجاح.');
    }

    public function updateSpecialization(Request $request, $id)
    {
        $spec = Specialization::findOrFail($id);
        $validated = $request->validate([
            'specialization_name_ar' => 'required|string|max:200',
            'specialization_name_en' => 'nullable|string|max:200',
            'specialization_type' => 'required|in:general,sub',
            'parent_specialization_id' => 'nullable|uuid|exists:specializations,specialization_id',
            'is_active' => 'nullable|boolean',
        ]);

        $parentId = $validated['parent_specialization_id'] ?? null;
        if ($parentId === $spec->specialization_id || ($parentId && $this->lookups->wouldCreateCycle(Specialization::class, 'specialization_id', 'parent_specialization_id', $spec->specialization_id, $parentId))) {
            return back()->withErrors(['parent_specialization_id' => 'لا يمكن ربط التخصص بنفسه أو إنشاء حلقة تبعية مغلقة.']);
        }

        $exists = Specialization::where('specialization_name_ar', $validated['specialization_name_ar'])
            ->where('specialization_type', $validated['specialization_type'])
            ->where('specialization_id', '!=', $spec->specialization_id)
            ->exists();
        if ($exists) {
            return back()->withErrors(['specialization_name_ar' => 'يوجد تخصص مسجل بنفس الاسم والنوع بالفعل.']);
        }

        $old = ['specialization_name_ar' => $spec->specialization_name_ar];
        $spec->update([
            'specialization_name_ar' => $validated['specialization_name_ar'],
            'specialization_name_en' => $validated['specialization_name_en'] ?? null,
            'specialization_type' => $validated['specialization_type'],
            'parent_specialization_id' => $validated['parent_specialization_id'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $spec->is_active,
        ]);

        AuditLogService::log('SPEC_UPDATE', 'specializations', $spec->specialization_id, $old, $validated);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'specializations'])->with('success', 'تم تحديث التخصص العلمي بنجاح.');
    }

    public function destroySpecialization($id)
    {
        $spec = Specialization::findOrFail($id);
        if (
            Specialization::where('parent_specialization_id', $id)->exists()
            || Employee::where('exact_specialization_id', $id)->exists()
            || EmployeeQualification::where('specialization_id', $id)->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف هذا التخصص لارتباطه بتخصصات فرعية أو ملفات الكوادر ومؤهلاتهم.');
        }

        $name = $spec->specialization_name_ar;
        $spec->delete();
        AuditLogService::log('SPEC_DELETE', 'specializations', $id, ['name' => $name], null);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'specializations'])->with('success', 'تم حذف التخصص العلمي بنجاح.');
    }

    // ------------------------------------------------------------------
    // 12. المستويات العلمية للمؤهلات (Qualification Levels)
    // ------------------------------------------------------------------
    public function storeQualificationLevel(Request $request)
    {
        $this->lookups->normalizeCode($request, 'level_code');
        $validated = $request->validate([
            'level_code' => 'required|string|max:40|unique:qualification_levels,level_code',
            'level_name_ar' => 'required|string|max:120|unique:qualification_levels,level_name_ar',
            'level_name_en' => 'nullable|string|max:120',
            'level_order' => 'required|integer|min:1|max:50|unique:qualification_levels,level_order',
        ]);

        $this->lookups->createQualificationLevel($validated, isQuickAdd: false);

        return redirect()->route('master_data.index', ['tab' => 'qualification_levels'])->with('success', 'تم إضافة المستوى العلمي بنجاح.');
    }

    public function updateQualificationLevel(Request $request, $id)
    {
        $ql = QualificationLevel::findOrFail($id);
        $this->lookups->normalizeCode($request, 'level_code');
        $validated = $request->validate([
            'level_code' => 'required|string|max:40|unique:qualification_levels,level_code,'.$ql->qualification_level_id.',qualification_level_id',
            'level_name_ar' => 'required|string|max:120|unique:qualification_levels,level_name_ar,'.$ql->qualification_level_id.',qualification_level_id',
            'level_name_en' => 'nullable|string|max:120',
            'level_order' => 'required|integer|min:1|max:50|unique:qualification_levels,level_order,'.$ql->qualification_level_id.',qualification_level_id',
        ]);

        $old = ['level_name_ar' => $ql->level_name_ar];
        $ql->update([
            'level_code' => strtoupper($validated['level_code']),
            'level_name_ar' => $validated['level_name_ar'],
            'level_name_en' => $validated['level_name_en'] ?? null,
            'level_order' => $validated['level_order'],
        ]);

        AuditLogService::log('QUALLEVEL_UPDATE', 'qualification_levels', null, $old, $validated);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'qualification_levels'])->with('success', 'تم تحديث المستوى العلمي بنجاح.');
    }

    public function destroyQualificationLevel($id)
    {
        $ql = QualificationLevel::findOrFail($id);
        if (
            Employee::where('appointment_qual_level_id', $id)->exists()
            || EmployeeQualification::where('qualification_level_id', $id)->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف هذا المستوى العلمي لوجود كوادر أو مؤهلات مرتبطة به.');
        }

        $name = $ql->level_name_ar;
        $ql->delete();
        AuditLogService::log('QUALLEVEL_DELETE', 'qualification_levels', null, ['name' => $name, 'id' => $id], null);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'qualification_levels'])->with('success', 'تم حذف المستوى العلمي بنجاح.');
    }

    // ------------------------------------------------------------------
    // 13. الدول والجنسيات (Countries)
    // ------------------------------------------------------------------
    public function storeCountry(Request $request)
    {
        $validated = $request->validate([
            'country_name_ar' => 'required|string|max:120|unique:countries,country_name_ar',
            'country_name_en' => 'nullable|string|max:120',
            'iso_code' => 'nullable|string|size:2|unique:countries,iso_code',
        ]);

        $this->lookups->createCountry($validated);

        return redirect()->route('master_data.index', ['tab' => 'countries'])->with('success', 'تم إضافة الدولة بنجاح.');
    }

    public function updateCountry(Request $request, $id)
    {
        $country = Country::findOrFail($id);
        $validated = $request->validate([
            'country_name_ar' => 'required|string|max:120|unique:countries,country_name_ar,'.$country->country_id.',country_id',
            'country_name_en' => 'nullable|string|max:120',
            'iso_code' => 'nullable|string|size:2|unique:countries,iso_code,'.$country->country_id.',country_id',
        ]);

        $old = ['country_name_ar' => $country->country_name_ar, 'iso_code' => $country->iso_code];
        $country->update([
            'country_name_ar' => $validated['country_name_ar'],
            'country_name_en' => $validated['country_name_en'] ?? null,
            'iso_code' => ! empty($validated['iso_code']) ? strtoupper($validated['iso_code']) : null,
        ]);

        AuditLogService::log('COUNTRY_UPDATE', 'countries', null, $old, $validated);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'countries'])->with('success', 'تم تحديث بيانات الدولة بنجاح.');
    }

    public function destroyCountry($id)
    {
        $country = Country::findOrFail($id);
        if (
            University::where('country_id', $id)->exists()
            || EmployeeQualification::where('country_id', $id)->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف هذه الدولة لارتباطها بسجلات جامعات أو مؤهلات علمية.');
        }

        $name = $country->country_name_ar;
        $country->delete();
        AuditLogService::log('COUNTRY_DELETE', 'countries', null, ['name' => $name, 'id' => $id], null);
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => 'countries'])->with('success', 'تم حذف الدولة بنجاح.');
    }
}
