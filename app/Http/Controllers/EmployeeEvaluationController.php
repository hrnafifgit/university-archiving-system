<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeEvaluation;
use App\Services\AuditLogService;
use Illuminate\Http\Request;

class EmployeeEvaluationController extends Controller
{
    public function store(Request $request, string $id)
    {
        $user = $this->currentUser();
        abort_unless($user && $user->hasPermission('employees.update|employees.create'), 403, 'لا تملك صلاحية تسجيل التقييم الفصلي.');

        $employee = Employee::findOrFail($id);
        $this->authorizePolicy($user, 'update', $employee, 'لا تملك صلاحية تقييم هذا الكادر ضمن نطاقك.');

        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'max:20', 'regex:/^\d{4}\s*[-\/]\s*\d{4}$/'],
            'semester' => ['required', 'integer', 'in:1,2'],
            'performance_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'discipline_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'academic_year.required' => 'يرجى إدخال العام الجامعي.',
            'academic_year.regex' => 'صيغة العام الجامعي يجب أن تكون مثل: 2026-2027.',
            'semester.required' => 'يرجى اختيار الفصل الدراسي.',
            'performance_score.required' => 'يرجى إدخال نسبة مستوى الأداء الوظيفي.',
            'performance_score.min' => 'نسبة الأداء الوظيفي يجب أن تكون بين 0 و 100.',
            'performance_score.max' => 'نسبة الأداء الوظيفي يجب أن تكون بين 0 و 100.',
            'discipline_score.required' => 'يرجى إدخال نسبة مستوى الانضباط.',
            'discipline_score.min' => 'نسبة الانضباط يجب أن تكون بين 0 و 100.',
            'discipline_score.max' => 'نسبة الانضباط يجب أن تكون بين 0 و 100.',
        ]);

        $academicYear = preg_replace('/\s*\/\s*/', '-', trim($validated['academic_year']));
        $academicYear = preg_replace('/\s+/', '', (string) $academicYear);

        $existing = EmployeeEvaluation::withoutGlobalScopes()
            ->where('employee_id', $employee->employee_id)
            ->where('academic_year', $academicYear)
            ->where('semester', (int) $validated['semester'])
            ->first();

        $payload = [
            'performance_score' => round((float) $validated['performance_score'], 2),
            'discipline_score' => round((float) $validated['discipline_score'], 2),
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            'evaluated_by' => $user->user_id,
            'is_active' => true,
        ];

        if ($existing) {
            $old = [
                'performance_score' => $existing->performance_score,
                'discipline_score' => $existing->discipline_score,
                'notes' => $existing->notes,
            ];
            $existing->update($payload);
            $evaluation = $existing;
            AuditLogService::log('EMPLOYEE_EVALUATION_UPDATE', 'employee_evaluations', $evaluation->evaluation_id, $old, $payload);
            $message = "تم تحديث التقييم الفصلي ({$evaluation->semester_label} - {$academicYear}) بنجاح.";
        } else {
            $evaluation = EmployeeEvaluation::create(array_merge([
                'employee_id' => $employee->employee_id,
                'academic_year' => $academicYear,
                'semester' => (int) $validated['semester'],
            ], $payload));
            AuditLogService::log('EMPLOYEE_EVALUATION_CREATE', 'employee_evaluations', $evaluation->evaluation_id, null, $payload);
            $message = "تم تسجيل التقييم الفصلي ({$evaluation->semester_label} - {$academicYear}) بنجاح.";
        }

        if ($request->expectsJson() || $request->header('X-Live-Form')) {
            return response()->json(['ok' => true, 'message' => $message, 'evaluation_id' => $evaluation->evaluation_id]);
        }

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', $message);
    }

    public function destroy(Request $request, string $id, string $evaluationId)
    {
        $user = $this->currentUser();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('employees.delete')), 403, 'لا تملك صلاحية حذف التقييم.');

        $employee = Employee::findOrFail($id);
        $this->authorizePolicy($user, 'update', $employee, 'لا تملك صلاحية تعديل تقييم هذا الكادر.');

        $evaluation = EmployeeEvaluation::where('employee_id', $employee->employee_id)
            ->where('evaluation_id', $evaluationId)
            ->firstOrFail();

        $evaluation->update(['is_active' => false]);

        AuditLogService::log('EMPLOYEE_EVALUATION_DELETE', 'employee_evaluations', $evaluation->evaluation_id, [
            'academic_year' => $evaluation->academic_year,
            'semester' => $evaluation->semester,
            'performance_score' => $evaluation->performance_score,
            'discipline_score' => $evaluation->discipline_score,
        ], ['is_active' => false]);

        if ($request->expectsJson() || $request->header('X-Live-Form')) {
            return response()->json(['ok' => true, 'message' => 'تم حذف التقييم الفصلي بنجاح.']);
        }

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم حذف التقييم الفصلي بنجاح.');
    }
}
