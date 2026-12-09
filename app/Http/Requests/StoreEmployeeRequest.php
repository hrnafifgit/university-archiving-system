<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\Employee;
use App\Models\QualificationLevel;
use App\Rules\ValidFileSignature;
use App\Services\CareerProgressionService;
use App\Services\EncryptionAtRestService;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmployeeRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.create', checkEmployeeScope: false);
    }

    protected function prepareForValidation(): void
    {
        $staffType = $this->input('staff_type');
        $academicFields = ['academic_rank_id', 'academic_appointment_date', 'is_department_head', 'rank_histories'];
        $adminFields = ['admin_appointment_date', 'contract_type', 'job_grade_id', 'grade_histories'];
        $hourlyFields = [
            'first_contract_date', 'job_classification', 'contract_number',
            'wage_system', 'approved_wage', 'weekly_hours',
            'contract_start_date', 'contract_end_date', 'contract_notes',
        ];
        $payrollFields = ['payroll_month', 'payroll_status_id', 'payroll_job_title_id', 'payroll_job_grade_id', 'payroll_notes'];

        $fieldsToClear = match ($staffType) {
            'academic' => array_merge($adminFields, $hourlyFields),
            'administrative' => array_merge($academicFields, $hourlyFields),
            'dual' => array_merge($adminFields, $hourlyFields),
            'hourly' => array_merge(['employee_number'], $academicFields, $adminFields, $payrollFields),
            default => [],
        };

        if ($fieldsToClear !== []) {
            $this->merge(array_fill_keys($fieldsToClear, null));
        }

        if ($staffType === 'hourly' && $this->filled('job_classification')) {
            $this->merge([
                'job_classification' => StaffConstants::normalizeHourlyClassification((string) $this->input('job_classification')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            // بيانات الكادر الأساسية (جدول employees المشترك)
            'full_name_ar' => 'required|string|max:250',
            'employee_number' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:employees,employee_number'],
            'national_id' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $hash = EncryptionAtRestService::blindIndex((string) $value, 'pii');
                    if ($hash && Employee::where('national_id_hash', $hash)->exists()) {
                        $fail('الرقم الوطني مسجل مسبقاً لكادر آخر.');
                    }
                },
            ],
            'gender' => 'required|in:male,female,M,F,ذكر,أنثى',
            'phone_number' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:180',
            'date_of_birth' => 'nullable|date|before:today',
            'place_of_birth' => 'nullable|string|max:180',
            'first_appointment_date' => 'nullable|date',
            'initial_appointing_entity' => 'nullable|string|max:220',
            'exact_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'appointment_qual_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'approval_status' => 'nullable|in:pending,under_review,approved,rejected',
            'notes' => 'nullable|string|max:2000',
            'contract_notes' => 'nullable|string|max:1000',
            'staff_type' => 'required|in:academic,administrative,hourly,dual',
            'is_dual_role' => 'nullable|boolean',

            // بيانات تفصيلية اختيارية تُستكمل عادة من ملف الكادر 360° (مُبقاة للتوافق والاستيراد)
            'organizational_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'unit_start_date' => 'nullable|date',

            // السجل الوظيفي (employment_records)
            'employment_status_id' => 'nullable|exists:employment_statuses,employment_status_id',
            'job_position_id' => 'nullable|exists:job_positions,job_position_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'start_date' => 'nullable|date',
            'decision_number' => 'nullable|string|max:100',

            // بيانات المسار الأكاديمي (academic_staff + يتدرج_برتبة)
            'academic_rank_id' => 'nullable|exists:academic_ranks,academic_rank_id',
            'academic_appointment_date' => 'nullable|date',
            'is_department_head' => 'nullable|boolean',
            'rank_histories' => 'nullable|array',
            'rank_histories.*.academic_rank_id' => 'nullable|exists:academic_ranks,academic_rank_id',
            'rank_histories.*.start_date' => 'nullable|date',
            'rank_histories.*.end_date' => 'nullable|date|after_or_equal:rank_histories.*.start_date',
            'rank_histories.*.is_current' => 'nullable|boolean',

            // بيانات المسار الإداري (administrative_staff)
            'admin_appointment_date' => 'nullable|date',
            'contract_type' => 'nullable|string|max:50',
            'grade_histories' => 'nullable|array',
            'grade_histories.*.job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'grade_histories.*.start_date' => 'nullable|date',
            'grade_histories.*.end_date' => 'nullable|date|after_or_equal:grade_histories.*.start_date',
            'grade_histories.*.is_current' => 'nullable|boolean',

            // بيانات المتعاقد (hourly_contractors + عقد متعاقد contractor_contracts)
            'first_contract_date' => 'nullable|date',
            'job_classification' => 'nullable|in:academic,administrative',
            'contract_number' => 'nullable|string|max:60',
            'wage_system' => 'nullable|in:hourly,monthly',
            'approved_wage' => 'nullable|numeric|min:0',
            'weekly_hours' => 'nullable|integer|min:1|max:168',
            'contract_start_date' => 'nullable|date',
            'contract_end_date' => 'nullable|date|after_or_equal:contract_start_date',

            // كشف الراتب الأولي (payroll_records)
            'payroll_month' => 'nullable|string|max:20',
            'payroll_status_id' => 'nullable|exists:payroll_statuses,payroll_status_id',
            'payroll_job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'payroll_job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'payroll_notes' => 'nullable|string|max:1000',

            // المؤهلات العلمية (employee_qualifications 1:N)
            'qualifications' => 'nullable|array',
            'qualifications.*.qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'qualifications.*.specialization_id' => 'nullable|exists:specializations,specialization_id',
            'qualifications.*.university_id' => 'nullable|exists:universities,university_id',
            'qualifications.*.country_id' => 'nullable|exists:countries,country_id',
            'qualifications.*.degree_title' => 'nullable|string|max:200',
            'qualifications.*.grade_or_gpa' => 'nullable|string|max:100',
            'qualifications.*.study_mode' => 'nullable|in:internal,external',
            'qualifications.*.graduation_date' => 'nullable|date',
            'qualifications.*.award_date' => 'nullable|date|after_or_equal:qualifications.*.graduation_date',
            'qualifications.*.verification_status' => 'nullable|in:unknown,verified,pending,rejected',
            'qualifications.*.is_highest_qualification' => 'nullable|boolean',
            'qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'qual_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'degree_title' => 'nullable|string|max:200',
            'qual_title' => 'nullable|string|max:200',
            'graduation_date' => 'nullable|date',
            'graduation_year' => 'nullable|integer|min:1940|max:2100',
            'award_date' => 'nullable|date',
            'study_mode' => 'nullable|in:internal,external',
            'verification_status' => 'nullable|in:unknown,verified,pending,rejected',
            'university_id' => 'nullable|exists:universities,university_id',
            'university_name' => 'nullable|string|max:200',
            'country_id' => 'nullable|exists:countries,country_id',
            'grade_or_gpa' => 'nullable|string|max:100',

            // المرفقات والصور (documents)
            'photo_file' => ['nullable', 'image', 'max:10240', new ValidFileSignature(['jpg', 'jpeg', 'png'])],
            'document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
            'document_type_id' => 'nullable|exists:document_types,document_type_id',
            'document_title' => 'nullable|string|max:250',
            'auto_link_number' => 'nullable|string|max:100',
            'documents' => 'nullable|array',
            'documents.*.document_type_id' => 'nullable|exists:document_types,document_type_id',
            'documents.*.document_title' => 'nullable|string|max:250',
            'documents.*.auto_link_number' => 'nullable|string|max:100',
            'documents.*.document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $data = $this->all();
            $careerService = app(CareerProgressionService::class);

            // 1. التحقق من التوافق الزمني لتاريخ الميلاد مع تواريخ التعيين والبدء والانتهاء
            if (! empty($data['date_of_birth'])) {
                try {
                    $dob = Carbon::parse($data['date_of_birth']);
                    $minAge = 18;

                    $appointmentDates = [
                        'first_appointment_date' => 'تاريخ التعيين الأول',
                        'start_date' => 'تاريخ المباشرة / التعيين',
                        'academic_appointment_date' => 'تاريخ التعيين الأكاديمي',
                        'admin_appointment_date' => 'تاريخ التعيين الإداري',
                        'contract_start_date' => 'تاريخ بدء العقد',
                        'unit_start_date' => 'تاريخ التسكين بالوحدة',
                    ];

                    foreach ($appointmentDates as $field => $label) {
                        if (! empty($data[$field])) {
                            $appDate = Carbon::parse($data[$field]);
                            if ($appDate->lte($dob)) {
                                $validator->errors()->add($field, "{$label} ({$data[$field]}) لا يمكن أن يكون مساوياً أو سابقاً لتاريخ الميلاد ({$data['date_of_birth']}).");
                            } elseif ($dob->diffInYears($appDate) < $minAge) {
                                $validator->errors()->add($field, "العمر عند {$label} غير منطقي (أقل من {$minAge} عاماً)؛ يرجى مراجعة تاريخ الميلاد وتاريخ التعيين.");
                            }
                        }
                    }

                    // التحقق من تواريخ التخرج للمؤهلات مقابل تاريخ الميلاد
                    if (! empty($data['qualifications']) && is_array($data['qualifications'])) {
                        foreach ($data['qualifications'] as $qIdx => $qual) {
                            if (! empty($qual['graduation_date'])) {
                                $gradDate = Carbon::parse($qual['graduation_date']);
                                if ($gradDate->lte($dob)) {
                                    $validator->errors()->add("qualifications.{$qIdx}.graduation_date", 'تاريخ التخرج لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                                } elseif ($dob->diffInYears($gradDate) < 16) {
                                    $validator->errors()->add("qualifications.{$qIdx}.graduation_date", 'العمر عند التخرج غير منطقي (أقل من 16 عاماً).');
                                }
                            }
                        }
                    }
                } catch (\Throwable) {
                    // Handled by base date rules
                }
            }

            // 2. التحقق من التوافق بين الرتبة العلمية والمؤهل العلمي (منع تعيين دكتور كمعيد أو العكس)
            $staffType = $data['staff_type'] ?? 'academic';
            if (in_array($staffType, ['academic', 'dual'], true)) {
                // استخراج معرف المؤهل إما من المؤهل عند التعيين أو من قائمة المؤهلات
                $qualLevelId = $data['appointment_qual_level_id'] ?? null;
                $highestQualLevelId = null;

                if (! empty($data['qualifications']) && is_array($data['qualifications'])) {
                    $qualRows = collect($data['qualifications'])->filter(fn ($q) => is_array($q) && ! empty($q['qualification_level_id']));
                    $explicitHighest = $qualRows->firstWhere('is_highest_qualification', '1')
                        ?? $qualRows->firstWhere('is_highest_qualification', true);

                    if ($explicitHighest) {
                        $highestQualLevelId = $explicitHighest['qualification_level_id'];
                    } elseif ($qualRows->isNotEmpty()) {
                        // البحث عن أعلى مستوى علمي بناءً على ترتيب المستوى
                        $levelIds = $qualRows->pluck('qualification_level_id')->unique()->all();
                        $highestQualLevelId = QualificationLevel::whereIn('qualification_level_id', $levelIds)
                            ->orderByDesc('level_order')
                            ->value('qualification_level_id');
                    }
                }

                $effectiveQualId = $highestQualLevelId ?? $qualLevelId;

                // استخراج معرف الرتبة العلمية (من academic_rank_id أو سجل الرتب)
                $rankId = $data['academic_rank_id'] ?? null;
                if (! $rankId && ! empty($data['rank_histories']) && is_array($data['rank_histories'])) {
                    $rankRows = collect($data['rank_histories'])->filter(fn ($r) => is_array($r) && ! empty($r['academic_rank_id']));
                    $currentRankRow = $rankRows->firstWhere('is_current', '1')
                        ?? $rankRows->firstWhere('is_current', true)
                        ?? $rankRows->last();
                    $rankId = $currentRankRow['academic_rank_id'] ?? null;
                }

                if ($rankId && $effectiveQualId) {
                    $compatError = $careerService->validateRankQualificationCompatibility($rankId, $effectiveQualId);
                    if ($compatError) {
                        $validator->errors()->add('academic_rank_id', $compatError);
                        $validator->errors()->add('appointment_qual_level_id', $compatError);
                    }
                } elseif ($effectiveQualId) {
                    $ql = QualificationLevel::find($effectiveQualId);
                    if ($ql && $careerService->isQualificationBelowBachelor($ql)) {
                        $validator->errors()->add('appointment_qual_level_id', "لا يمكن تسجيل كادر في المسار الأكاديمي بمؤهل أقل من البكالوريوس (المؤهل المحدد: {$ql->level_name_ar}).");
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'employee_number.regex' => 'الرقم الوظيفي يجب أن يحتوي على أحرف إنجليزية وأرقام والرموز (- أو _) فقط دون مسافات أو مسارات.',
            'date_of_birth.before' => 'تاريخ الميلاد يجب أن يكون تاريخاً سابقاً لتاريخ اليوم.',
            'rank_histories.*.end_date.after_or_equal' => 'تاريخ انتهاء الرتبة العلمية يجب أن يكون بعد أو مساوياً لتاريخ الحصول عليها.',
            'grade_histories.*.end_date.after_or_equal' => 'تاريخ انتهاء الدرجة الوظيفية يجب أن يكون بعد أو مساوياً لتاريخ استحقاقها.',
            'qualifications.*.award_date.after_or_equal' => 'تاريخ المنح أو المعادلة للمؤهل يجب أن يكون بعد أو مساوياً لتاريخ التخرج.',
            'contract_end_date.after_or_equal' => 'تاريخ انتهاء العقد يجب أن يكون بعد أو مساوياً لتاريخ بدء العقد.',
        ];
    }
}
