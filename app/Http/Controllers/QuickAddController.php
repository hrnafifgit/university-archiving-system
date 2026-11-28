<?php

namespace App\Http\Controllers;

use App\Models\AcademicRank;
use App\Models\DecisionType;
use App\Models\DocumentType;
use App\Models\EmploymentStatus;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollStatus;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\University;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class QuickAddController extends Controller
{
    private function normalizeCode(Request $request, string $field): void
    {
        if ($request->filled($field)) {
            $request->merge([$field => strtoupper(trim((string) $request->input($field)))]);
        }
    }

    public function storeUnit(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'unit_code');
        $validated = $request->validate([
            'unit_name_ar' => 'required|string|max:200',
            'unit_code' => 'nullable|string|max:50|unique:organizational_units,unit_code',
            'unit_type' => 'nullable|in:university,faculty,college,center,department,administration,office,other',
            'parent_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
        ]);

        $unit = OrganizationalUnit::create([
            'unit_name_ar' => trim($validated['unit_name_ar']),
            'unit_code' => !empty($validated['unit_code']) ? strtoupper($validated['unit_code']) : 'UNIT-' . strtoupper(Str::random(5)),
            'unit_type' => $validated['unit_type'] ?? (!empty($validated['parent_unit_id']) ? 'department' : 'faculty'),
            'parent_unit_id' => $validated['parent_unit_id'] ?? null,
            'is_active' => true,
            'created_at' => now(),
        ]);

        AuditLogService::log('QUICK_ADD_UNIT', 'organizational_units', $unit->organizational_unit_id, null, $unit->toArray());

        return response()->json(['success' => true, 'item' => $unit, 'id' => $unit->organizational_unit_id, 'name' => $unit->unit_name_ar]);
    }

    public function storeRank(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'rank_code');
        $validated = $request->validate([
            'rank_name_ar' => 'required|string|max:120|unique:academic_ranks,rank_name_ar',
            'rank_code' => 'nullable|string|max:50|unique:academic_ranks,rank_code',
            'rank_order' => 'nullable|integer|min:1|max:50|unique:academic_ranks,rank_order',
        ]);

        // Block qualification-like names from being entered as academic ranks
        $forbidden = ['بكالريوس','بكالوريوس','ماجستير','دكتوراه','دبلوم','ثانوية','بورد'];
        foreach ($forbidden as $word) {
            if (stripos($validated['rank_name_ar'], $word) !== false) {
                return response()->json(['error' => "اسم الرتبة لا يمكن أن يحتوي على كلمة \"$word\" لأنها تخص مستويات المؤهل."] , 422);
            }
        }

        $rank = AcademicRank::create([
            'rank_name_ar' => trim($validated['rank_name_ar']),
            'rank_code' => !empty($validated['rank_code']) ? strtoupper($validated['rank_code']) : 'RNK-' . strtoupper(Str::random(4)),
            'rank_order' => $validated['rank_order'] ?? ((int) AcademicRank::max('rank_order') + 1),
        ]);

        AuditLogService::log('QUICK_ADD_RANK', 'academic_ranks', $rank->academic_rank_id, null, $rank->toArray());

        return response()->json(['success' => true, 'item' => $rank, 'id' => $rank->academic_rank_id, 'name' => $rank->rank_name_ar]);
    }

    public function storeGrade(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'grade_code');
        $validated = $request->validate([
            'grade_name_ar' => 'required|string|max:120|unique:job_grades,grade_name_ar',
            'grade_code' => 'nullable|string|max:50|unique:job_grades,grade_code',
        ]);

        $grade = JobGrade::create([
            'grade_name_ar' => trim($validated['grade_name_ar']),
            'grade_code' => !empty($validated['grade_code']) ? strtoupper($validated['grade_code']) : 'GRD-' . strtoupper(Str::random(4)),
        ]);

        AuditLogService::log('QUICK_ADD_GRADE', 'job_grades', $grade->job_grade_id, null, $grade->toArray());

        return response()->json(['success' => true, 'item' => $grade, 'id' => $grade->job_grade_id, 'name' => $grade->grade_name_ar]);
    }

    public function storeStatus(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_name_ar' => 'required|string|max:120|unique:employment_statuses,status_name_ar',
            'status_code' => 'nullable|string|max:40|unique:employment_statuses,status_code',
            'is_active_status' => 'nullable|boolean',
        ]);

        $status = EmploymentStatus::create([
            'status_name_ar' => trim($validated['status_name_ar']),
            'status_code' => !empty($validated['status_code']) ? strtoupper($validated['status_code']) : 'STS-' . strtoupper(Str::random(4)),
            'is_active_status' => $request->has('is_active_status') ? $request->boolean('is_active_status') : true,
        ]);

        AuditLogService::log('QUICK_ADD_STATUS', 'employment_statuses', null, null, $status->toArray());

        return response()->json(['success' => true, 'item' => $status, 'id' => $status->employment_status_id, 'name' => $status->status_name_ar]);
    }

    public function storeJobPosition(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'position_code');
        $validated = $request->validate([
            'position_name_ar' => 'required|string|max:120|unique:job_positions,position_name_ar',
            'position_code' => 'nullable|string|max:40|unique:job_positions,position_code',
        ]);

        $pos = JobPosition::create([
            'position_name_ar' => trim($validated['position_name_ar']),
            'position_code' => !empty($validated['position_code']) ? strtoupper($validated['position_code']) : 'POS-' . strtoupper(Str::random(4)),
            'is_active' => true,
        ]);

        AuditLogService::log('QUICK_ADD_POSITION', 'job_positions', null, null, $pos->toArray());

        return response()->json(['success' => true, 'item' => $pos, 'id' => $pos->job_position_id, 'name' => $pos->position_name_ar]);
    }

    public function storePayrollStatus(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'status_code');
        $validated = $request->validate([
            'status_name_ar' => 'required|string|max:120|unique:payroll_statuses,status_name_ar',
            'status_code' => 'nullable|string|max:40|unique:payroll_statuses,status_code',
            'scope' => 'nullable|in:all,academic,administrative',
        ]);

        $ps = PayrollStatus::create([
            'status_name_ar' => trim($validated['status_name_ar']),
            'status_code' => !empty($validated['status_code']) ? strtoupper($validated['status_code']) : 'PAY-' . strtoupper(Str::random(4)),
            'scope' => $validated['scope'] ?? 'all',
            'is_active' => true,
        ]);

        AuditLogService::log('QUICK_ADD_PAYROLL_STATUS', 'payroll_statuses', null, null, $ps->toArray());

        return response()->json(['success' => true, 'item' => $ps, 'id' => $ps->payroll_status_id, 'name' => $ps->status_name_ar]);
    }

    public function storeDocType(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:160|unique:document_types,type_name_ar',
            'type_code' => 'nullable|string|max:60|unique:document_types,type_code',
            'applies_to' => 'nullable|in:employee,qualification,decision,employment,general',
        ]);

        $dt = DocumentType::create([
            'type_name_ar' => trim($validated['type_name_ar']),
            'type_code' => !empty($validated['type_code']) ? strtoupper($validated['type_code']) : 'DOC-' . strtoupper(Str::random(4)),
            'applies_to' => $validated['applies_to'] ?? 'employee',
            'is_active' => true,
        ]);

        AuditLogService::log('QUICK_ADD_DOCTYPE', 'document_types', $dt->document_type_id, null, $dt->toArray());

        return response()->json(['success' => true, 'item' => $dt, 'id' => $dt->document_type_id, 'name' => $dt->type_name_ar]);
    }

    public function storeQualificationLevel(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'level_code');
        $validated = $request->validate([
            'level_name_ar' => 'required|string|max:120|unique:qualification_levels,level_name_ar',
            'level_code' => 'nullable|string|max:40|unique:qualification_levels,level_code',
            'level_order' => 'nullable|integer|min:1|max:50|unique:qualification_levels,level_order',
        ]);

        $ql = QualificationLevel::create([
            'level_name_ar' => trim($validated['level_name_ar']),
            'level_code' => !empty($validated['level_code']) ? strtoupper($validated['level_code']) : 'QL-' . strtoupper(Str::random(4)),
            'level_order' => $validated['level_order'] ?? ((int) QualificationLevel::max('level_order') + 1),
        ]);

        AuditLogService::log('QUICK_ADD_QUALLEVEL', 'qualification_levels', null, null, $ql->toArray());

        return response()->json(['success' => true, 'item' => $ql, 'id' => $ql->qualification_level_id, 'name' => $ql->level_name_ar]);
    }

    public function storeSpecialization(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'specialization_name_ar' => 'required|string|max:200',
            'specialization_type' => 'nullable|in:general,sub',
            'parent_specialization_id' => 'nullable|exists:specializations,specialization_id',
        ]);

        $spec = Specialization::firstOrCreate(
            [
                'specialization_name_ar' => trim($validated['specialization_name_ar']),
                'specialization_type' => $validated['specialization_type'] ?? 'sub',
            ],
            [
                'parent_specialization_id' => $validated['parent_specialization_id'] ?? null,
                'is_active' => true,
            ]
        );

        AuditLogService::log('QUICK_ADD_SPEC', 'specializations', $spec->specialization_id, null, $spec->toArray());

        return response()->json(['success' => true, 'item' => $spec, 'id' => $spec->specialization_id, 'name' => $spec->specialization_name_ar]);
    }

    public function storeJobTitle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title_name_ar' => 'required|string|max:180|unique:job_titles,title_name_ar',
            'title_name_en' => 'nullable|string|max:180',
        ]);

        $jt = JobTitle::create([
            'title_name_ar' => trim($validated['title_name_ar']),
            'title_name_en' => $validated['title_name_en'] ?? null,
            'is_active' => true,
        ]);

        AuditLogService::log('QUICK_ADD_JOBTITLE', 'job_titles', $jt->job_title_id, null, $jt->toArray());

        return response()->json(['success' => true, 'item' => $jt, 'id' => $jt->job_title_id, 'name' => $jt->title_name_ar]);
    }

    public function storeUniversity(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'university_name_ar' => 'required|string|max:220',
            'country_id' => 'nullable|exists:countries,country_id',
        ]);

        $u = University::firstOrCreate(
            [
                'university_name_ar' => trim($validated['university_name_ar']),
                'country_id' => $validated['country_id'] ?? null,
            ],
            ['is_active' => true]
        );

        AuditLogService::log('QUICK_ADD_UNIV', 'universities', $u->university_id, null, $u->toArray());

        return response()->json(['success' => true, 'item' => $u, 'id' => $u->university_id, 'name' => $u->university_name_ar]);
    }

    public function storeDecisionType(Request $request): JsonResponse
    {
        $this->normalizeCode($request, 'type_code');
        $validated = $request->validate([
            'type_name_ar' => 'required|string|max:150|unique:decision_types,type_name_ar',
            'type_code' => 'nullable|string|max:50|unique:decision_types,type_code',
            'requires_end_date' => 'nullable|boolean',
        ]);

        $dt = DecisionType::create([
            'type_name_ar' => trim($validated['type_name_ar']),
            'type_code' => !empty($validated['type_code']) ? strtoupper($validated['type_code']) : 'DEC-' . strtoupper(Str::random(4)),
            'requires_end_date' => $request->boolean('requires_end_date'),
            'is_active' => true,
        ]);

        AuditLogService::log('QUICK_ADD_DECISION_TYPE', 'decision_types', null, null, $dt->toArray());

        return response()->json(['success' => true, 'item' => $dt, 'id' => $dt->decision_type_id, 'name' => $dt->type_name_ar]);
    }
}
