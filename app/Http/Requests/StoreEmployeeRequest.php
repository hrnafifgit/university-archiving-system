<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\Employee;
use App\Models\QualificationLevel;
use App\Rules\ValidFileSignature;
use App\Services\ArabicSearchService;
use App\Services\CareerProgressionService;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class StoreEmployeeRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        return $this->authorizeEmployeeRequest('employees.create', checkEmployeeScope: false);
    }

    protected function isUpdateRequest(): bool
    {
        return false;
    }

    protected function currentRouteEmployeeId(): ?string
    {
        return null;
    }

    protected function prepareForValidation(): void
    {
        $staffType = $this->input('staff_type');
        if ($this->filled('full_name_ar')) {
            $normalizedSpaces = preg_replace('/\s+/u', ' ', trim((string) $this->input('full_name_ar'))) ?? trim((string) $this->input('full_name_ar'));
            $this->merge(['full_name_ar' => $normalizedSpaces]);
        }
        if ($this->filled('employee_number')) {
            $this->merge(['employee_number' => trim((string) $this->input('employee_number'))]);
        }

        $academicFields = ['academic_rank_id', 'academic_appointment_date', 'rank_histories'];
        $adminFields = ['admin_appointment_date', 'job_grade_id', 'grade_histories'];
        $hourlyFields = [
            'first_contract_date', 'job_classification', 'contract_number',
            'weekly_hours', 'contract_start_date', 'contract_end_date',
        ];

        $fieldsToClear = match ($staffType) {
            'academic' => array_merge($adminFields, $hourlyFields),
            'administrative' => array_merge($academicFields, $hourlyFields),
            'dual' => array_merge($adminFields, $hourlyFields),
            'hourly' => array_merge($academicFields, $adminFields),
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
            'full_name_ar' => [
                'required',
                'string',
                'max:200',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $raw = trim((string) $value);
                    $normalized = ArabicSearchService::normalize($raw);
                    if ($normalized === '') {
                        return;
                    }
                    $ignoreId = $this->currentRouteEmployeeId();
                    $exists = Employee::query()
                        ->when($ignoreId, fn ($q) => $q->where('employee_id', '!=', $ignoreId))
                        ->when(
                            DB::getDriverName() === 'pgsql',
                            fn ($q) => $q->whereRaw('uas_normalize_ar(full_name_ar) = ?', [$normalized]),
                            fn ($q) => $q->whereRaw('LOWER(TRIM(full_name_ar)) = ?', [mb_strtolower($raw)])
                        )
                        ->exists();

                    if ($exists) {
                        $fail('الاسم مسجل مسبقاً في قاعدة البيانات؛ لا يمكن إضافة أكثر من كادر بنفس الاسم.');
                    }
                },
            ],
            'employee_number' => [
                'required_unless:staff_type,hourly',
                'nullable',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $normalized = mb_strtolower(trim((string) $value));
                    $ignoreId = $this->currentRouteEmployeeId();
                    if ($normalized !== '' && Employee::whereRaw('LOWER(TRIM(employee_number)) = ?', [$normalized])->when($ignoreId, fn ($q) => $q->where('employee_id', '!=', $ignoreId))->exists()) {
                        $fail('الرقم الوظيفي مسجل مسبقاً لكادر آخر.');
                    }
                },
            ],
            'national_id' => [
                'nullable',
                'string',
                'max:50',
            ],
            'gender' => 'required|in:male,female,M,F,ذكر,أنثى',
            'phone_number' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'email' => ['nullable', 'string', 'max:150', 'email:filter', 'regex:/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}$/'],
            'date_of_birth' => 'nullable|date_format:Y-m-d|after_or_equal:1925-01-01|before:today',
            'birth_governorate_id' => 'nullable|integer|exists:governorates,governorate_id',
            'place_of_birth' => 'nullable|string|max:120',
            'first_appointment_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'appointing_authority_id' => 'nullable|integer|exists:appointing_authorities,appointing_authority_id',
            'exact_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'appointment_qual_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'staff_type' => 'required|in:academic,administrative,hourly,dual',
            'is_dual_role' => 'nullable|boolean',

            // بيانات تفصيلية اختيارية تُستكمل عادة من ملف الكادر 360° (مُبقاة للتوافق والاستيراد)
            'organizational_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'unit_start_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',

            // السجل الوظيفي (employment_records)
            'employment_status_id' => 'nullable|exists:employment_statuses,employment_status_id',
            'job_position_id' => 'nullable|exists:job_positions,job_position_id',
            'job_title_id' => 'nullable|exists:job_titles,job_title_id',
            'job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'start_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'decision_number' => 'nullable|string|max:100',

            // بيانات المسار الأكاديمي (academic_staff + يتدرج_برتبة)
            'academic_rank_id' => 'nullable|exists:academic_ranks,academic_rank_id',
            'academic_appointment_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'rank_histories' => 'nullable|array',
            'rank_histories.*.academic_rank_id' => 'nullable|exists:academic_ranks,academic_rank_id',
            'rank_histories.*.start_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',

            // بيانات المسار الإداري (administrative_staff)
            'admin_appointment_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'grade_histories' => 'nullable|array',
            'grade_histories.*.job_grade_id' => 'nullable|exists:job_grades,job_grade_id',
            'grade_histories.*.start_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',

            // بيانات المتعاقد (hourly_contractors + عقد متعاقد contractor_contracts)
            'first_contract_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'job_classification' => 'nullable|in:academic,administrative',
            'contract_number' => 'nullable|string|max:60',
            'weekly_hours' => 'nullable|integer|min:1|max:168',
            'contract_start_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'contract_end_date' => 'required_with:contract_start_date,contract_number|nullable|date_format:Y-m-d|after_or_equal:contract_start_date',

            // المؤهلات العلمية (employee_qualifications 1:N)
            'qualifications' => 'nullable|array',
            'qualifications.*.qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'qualifications.*.specialization_id' => 'nullable|exists:specializations,specialization_id',
            'qualifications.*.university_id' => 'nullable|exists:universities,university_id',
            'qualifications.*.qualification_grade_id' => 'nullable|integer|exists:qualification_grades,qualification_grade_id',
            'qualifications.*.graduation_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'qualification_level_id' => 'nullable|exists:qualification_levels,qualification_level_id',
            'qual_specialization_id' => 'nullable|exists:specializations,specialization_id',
            'graduation_date' => 'nullable|date_format:Y-m-d|after_or_equal:1950-01-01',
            'graduation_year' => 'nullable|integer|min:1940|max:2100',
            'university_id' => 'nullable|exists:universities,university_id',
            'university_name' => 'nullable|string|max:200',
            'qualification_grade_id' => 'nullable|integer|exists:qualification_grades,qualification_grade_id',

            // المرفقات والصور (documents)
            'photo_file' => ['nullable', 'image', 'max:10240', new ValidFileSignature(['jpg', 'jpeg', 'png'])],
            'document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
            'document_type_id' => 'nullable|exists:document_types,document_type_id',
            'document_title' => 'nullable|string|max:250',
            'documents' => 'nullable|array',
            'documents.*.document_type_id' => 'nullable|exists:document_types,document_type_id',
            'documents.*.document_title' => 'nullable|string|max:250',
            'documents.*.document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $data = $this->all();
            $careerService = app(CareerProgressionService::class);
            $staffType = $data['staff_type'] ?? 'academic';

            // 0. منع حقول الرقم الوظيفي والسجل الوظيفي الثابت للمتعاقد بالساعات
            if ($staffType === 'hourly') {
                $forbiddenHourlyFields = [
                    'employee_number' => 'المتعاقد بالساعات لا يمتلك رقماً وظيفياً.',
                    'employment_status_id' => 'المتعاقد بالساعات لا يملك سجلاً وظيفياً (حالة وظيفية ثابتة)؛ تُدار عقوده من قسم العقود.',
                    'job_position_id' => 'المتعاقد بالساعات لا يملك سجلاً وظيفياً (موقف وظيفي ثابت).',
                    'job_title_id' => 'المتعاقد بالساعات لا يملك سجلاً وظيفياً (مسمى وظيفي ثابت).',
                    'job_grade_id' => 'المتعاقد بالساعات لا يملك درجة وظيفية ثابتة.',
                    'start_date' => 'المتعاقد بالساعات لا يملك تاريخ مباشرة سجل وظيفي ثابت؛ استخدم تاريخ بدء العقد.',
                ];

                foreach ($forbiddenHourlyFields as $field => $msg) {
                    if ($this->filled($field)) {
                        $validator->errors()->add($field, $msg);
                    }
                }
            }

            $minLegalAge = $careerService->minLegalAgeForStaff($staffType, $data['job_classification'] ?? null);

            // 1. التحقق من التوافق الزمني لتاريخ الميلاد والعمر القانوني والمنطقي
            if (! empty($data['date_of_birth'])) {
                try {
                    $dob = Carbon::createFromFormat('Y-m-d', trim((string) $data['date_of_birth']));
                    if ($dob === false) {
                        throw new \InvalidArgumentException('Invalid DOB');
                    }
                    $dob->startOfDay();
                    $today = now()->startOfDay();

                    if ($dob->diffInYears($today, false) < $minLegalAge) {
                        $validator->errors()->add('date_of_birth', "العمر الحالي للكادر لا يمكن أن يقل عن {$minLegalAge} سنة لهذا التصنيف الوظيفي.");
                    }

                    $appointmentDates = [
                        'first_appointment_date' => 'تاريخ التعيين الأول',
                        'start_date' => 'تاريخ المباشرة / التعيين',
                        'academic_appointment_date' => 'تاريخ التعيين الأكاديمي',
                        'admin_appointment_date' => 'تاريخ التعيين الإداري',
                        'first_contract_date' => 'تاريخ التعاقد الأول',
                        'contract_start_date' => 'تاريخ بدء العقد',
                        'unit_start_date' => 'تاريخ التسكين بالوحدة',
                    ];

                    foreach ($appointmentDates as $field => $label) {
                        if (! empty($data[$field])) {
                            $appDate = Carbon::createFromFormat('Y-m-d', trim((string) $data[$field]));
                            if ($appDate === false) {
                                continue;
                            }
                            $appDate->startOfDay();
                            if ($appDate->lte($dob)) {
                                $validator->errors()->add($field, "{$label} ({$data[$field]}) لا يمكن أن يكون مساوياً أو سابقاً لتاريخ الميلاد ({$data['date_of_birth']}).");
                            } elseif ($dob->diffInYears($appDate, false) < $minLegalAge) {
                                $validator->errors()->add($field, "العمر عند {$label} غير منطقي (أقل من {$minLegalAge} عاماً)؛ يرجى مراجعة تاريخ الميلاد وتاريخ التعيين.");
                            }
                        }
                    }

                    foreach (['rank_histories' => 'الرتبة العلمية', 'grade_histories' => 'الدرجة الوظيفية'] as $histKey => $histLabel) {
                        if (! empty($data[$histKey]) && is_array($data[$histKey])) {
                            foreach ($data[$histKey] as $hIdx => $hRow) {
                                if (! empty($hRow['start_date'])) {
                                    $hDate = Carbon::createFromFormat('Y-m-d', trim((string) $hRow['start_date']));
                                    if ($hDate && $dob->diffInYears($hDate->startOfDay(), false) < $minLegalAge) {
                                        $validator->errors()->add("{$histKey}.{$hIdx}.start_date", "العمر عند تاريخ بدء {$histLabel} لا يمكن أن يقل عن {$minLegalAge} عاماً.");
                                    }
                                }
                            }
                        }
                    }

                    // التحقق من تواريخ التخرج للمؤهلات مقابل تاريخ الميلاد والحد الأدنى لعمر المؤهل
                    if (! empty($data['qualifications']) && is_array($data['qualifications'])) {
                        $levelMinAges = QualificationLevel::all()->mapWithKeys(
                            fn (QualificationLevel $lvl) => [$lvl->qualification_level_id => $lvl->minimumGraduationAge()]
                        );
                        foreach ($data['qualifications'] as $qIdx => $qual) {
                            if (! empty($qual['graduation_date'])) {
                                $gradDate = Carbon::createFromFormat('Y-m-d', trim((string) $qual['graduation_date']));
                                if ($gradDate === false) {
                                    continue;
                                }
                                $gradDate->startOfDay();
                                $lvlMinAge = (int) ($levelMinAges[$qual['qualification_level_id'] ?? 0] ?? 16);
                                $lvlMinAge = max(15, $lvlMinAge);
                                if ($gradDate->lte($dob)) {
                                    $validator->errors()->add("qualifications.{$qIdx}.graduation_date", 'تاريخ التخرج لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                                } elseif ($dob->diffInYears($gradDate, false) < $lvlMinAge) {
                                    $validator->errors()->add("qualifications.{$qIdx}.graduation_date", "العمر عند التخرج غير منطقي (أقل من {$lvlMinAge} عاماً لهذا المؤهل).");
                                }
                            }
                        }
                    }
                } catch (\Throwable) {
                    // Handled by base date rules
                }
            }

            // 2. التحقق من التوافق بين الرتبة العلمية والمؤهل العلمي عند الإضافة فقط (يُسمح بالتعديل الطبيعي للسجلات القائمة)
            if (! $this->isUpdateRequest() && in_array($staffType, ['academic', 'dual'], true)) {
                // استخراج معرف المؤهل إما من المؤهل عند التعيين أو من قائمة المؤهلات
                $qualLevelId = $data['appointment_qual_level_id'] ?? null;
                $highestQualLevelId = null;

                if (! empty($data['qualifications']) && is_array($data['qualifications'])) {
                    $qualRows = collect($data['qualifications'])->filter(fn ($q) => is_array($q) && ! empty($q['qualification_level_id']));
                    if ($qualRows->isNotEmpty()) {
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
                    $currentRankRow = $rankRows->sortByDesc(fn ($r) => (string) ($r['start_date'] ?? ''))->first();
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

            // 3. منع إنشاء قرار تعيين دون إرفاق وثيقة موقعة (البند 6.2)
            $routeEmployeeId = $this->currentRouteEmployeeId();
            $routeEmployee = $routeEmployeeId ? Employee::find($routeEmployeeId) : null;

            if (! empty($data['decision_number'])) {
                $decisionNumber = trim((string) $data['decision_number']);
                $isExistingDecision = $routeEmployee !== null
                    && $routeEmployee->decisions()->where('decision_number', $decisionNumber)->exists();

                if (! $isExistingDecision) {
                    $hasMainDoc = $this->hasFile('document_file');
                    $hasMultiDocs = collect((array) $this->file('documents', []))->filter()->isNotEmpty();
                    if (! $hasMainDoc && ! $hasMultiDocs) {
                        $validator->errors()->add('document_file', 'لا يمكن تسجيل قرار تعيين دون إرفاق الوثيقة الموقعة الخاصة بالقرار.');
                    }
                }
            }

            // 4. قصر حقل التقدير على مستوى البكالوريوس فقط + التحقق من تسلسل المؤهلات وتوافق المسار (عند الإضافة فقط)
            if (! empty($data['qualifications']) && is_array($data['qualifications'])) {
                if (! $this->isUpdateRequest()) {
                    $batchErrors = $careerService->validateQualificationBatch(
                        $data['qualifications'],
                        $staffType,
                        $data['job_classification'] ?? null,
                        null
                    );
                    foreach ($batchErrors as $fieldKey => $msg) {
                        $validator->errors()->add($fieldKey, $msg);
                    }
                }

                $bachelorIds = QualificationLevel::where('level_name_ar', 'like', '%بكالوريوس%')
                    ->pluck('qualification_level_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $existingQualifications = $routeEmployee !== null
                    ? $routeEmployee->qualifications()->get()->keyBy('qualification_id')
                    : collect();

                foreach ($data['qualifications'] as $qIdx => $qual) {
                    if (! empty($qual['qualification_grade_id']) && ! empty($qual['qualification_level_id'])
                        && ! in_array((int) $qual['qualification_level_id'], $bachelorIds, true)) {
                        $qualId = $qual['qualification_id'] ?? null;
                        $existingQual = $qualId ? $existingQualifications->get($qualId) : null;
                        $isUnchangedLegacyGrade = $existingQual !== null
                            && (int) $existingQual->qualification_level_id === (int) $qual['qualification_level_id']
                            && (int) ($existingQual->qualification_grade_id ?? 0) === (int) $qual['qualification_grade_id'];

                        if (! $isUnchangedLegacyGrade) {
                            $validator->errors()->add("qualifications.{$qIdx}.qualification_grade_id", 'حقل التقدير مخصص لمؤهل البكالوريوس فقط.');
                        }
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'employee_number.required_unless' => 'الرقم الوظيفي إلزامي للكوادر الأكاديمية والإدارية.',
            'employee_number.regex' => 'الرقم الوظيفي يجب أن يحتوي على أحرف إنجليزية وأرقام والرموز (- أو _) فقط دون مسافات أو مسارات.',
            'date_of_birth.before' => 'تاريخ الميلاد يجب أن يكون تاريخاً سابقاً لتاريخ اليوم.',
            'date_of_birth.date_format' => 'صيغة تاريخ الميلاد غير مكتملة أو غير صحيحة.',
            'date_of_birth.after_or_equal' => 'تاريخ الميلاد يجب أن يكون من عام 1925 فما بعد.',
            '*.date_format' => 'صيغة التاريخ غير مكتملة أو غير صحيحة (المطلوب: YYYY-MM-DD).',
            '*.after_or_equal' => 'التاريخ المدخل غير منطقي (أقدم من الحد المسموح).',
            'rank_histories.*.end_date.after_or_equal' => 'تاريخ انتهاء الرتبة العلمية يجب أن يكون بعد أو مساوياً لتاريخ الحصول عليها.',
            'grade_histories.*.end_date.after_or_equal' => 'تاريخ انتهاء الدرجة الوظيفية يجب أن يكون بعد أو مساوياً لتاريخ استحقاقها.',
            'contract_end_date.required_with' => 'تاريخ انتهاء العقد إلزامي للمتعاقد بالساعات.',
            'contract_end_date.after_or_equal' => 'تاريخ انتهاء العقد يجب أن يكون بعد أو مساوياً لتاريخ بدء العقد.',
        ];
    }
}
