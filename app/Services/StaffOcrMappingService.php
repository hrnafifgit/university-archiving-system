<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\OrganizationalUnit;
use App\Models\QualificationGrade;

/**
 * مطابقة البيانات النصية المستخرجة عبر OCR مع الجداول المرجعية وصلاحيات المستخدم في نموذج إضافة كادر.
 */
class StaffOcrMappingService
{
    /**
     * @param  array<string, mixed>  $rawFields
     * @return array{fields: array<string, mixed>, matched_labels: array<int, string>}
     */
    public function map(?AppUser $user, array $rawFields): array
    {
        $fields = [];
        $matchedLabels = [];

        $str = static fn (string $key): string => trim((string) ($rawFields[$key] ?? ''));

        // 1. الحقول النصية والتاريخية المباشرة
        $directMap = [
            'full_name_ar' => 'الاسم',
            'gender' => 'الجنس',
            'employee_number' => 'الرقم الوظيفي',
            'national_id' => 'الرقم الوطني',
            'date_of_birth' => 'تاريخ الميلاد',
            'place_of_birth' => 'محل الميلاد',
            'phone_number' => 'رقم التليفون',
            'email' => 'البريد الإلكتروني',
            'address' => 'العنوان',
            'first_appointment_date' => 'تاريخ أول تعيين',
            'unit_start_date' => 'تاريخ التسكين بالوحدة',
            'start_date' => 'تاريخ المباشرة / التعيين',
            'decision_number' => 'رقم قرار التعيين',
            'academic_appointment_date' => 'تاريخ التعيين الأكاديمي',
            'academic_rank_date' => 'تاريخ الرتبة العلمية',
            'admin_appointment_date' => 'تاريخ التعيين الإداري',
            'grade_start_date' => 'تاريخ استحقاق الدرجة',
            'contract_number' => 'رقم العقد',
            'weekly_hours' => 'الساعات الأسبوعية',
            'contract_start_date' => 'تاريخ بدء العقد',
            'contract_end_date' => 'تاريخ انتهاء العقد',
            'graduation_date' => 'تاريخ التخرج',
            'grade_or_gpa' => 'التقدير / المعدل',
            'document_title' => 'عنوان الوثيقة',
        ];

        foreach ($directMap as $key => $label) {
            $val = $str($key);
            if ($val !== '') {
                $fields[$key] = $val;
                $matchedLabels[] = $label;
            }
        }

        // 2. نوع الكادر (مع التحقق من صلاحية المستخدم)
        $staffType = $str('staff_type');
        if (in_array($staffType, ['academic', 'administrative', 'hourly'], true)) {
            $allowed = match ($staffType) {
                'academic' => ! $user || $user->canAccessStaffType('academic'),
                'administrative' => ! $user || $user->canAccessStaffType('administrative'),
                'hourly' => ! $user || $user->canAccessStaffType('academic') || $user->canAccessStaffType('administrative'),
            };
            if ($allowed) {
                $fields['staff_type'] = $staffType;
                $matchedLabels[] = 'نوع الكادر';
            }
        }

        $jobClass = $str('job_classification');
        if (in_array($jobClass, ['academic', 'administrative'], true)) {
            $fields['job_classification'] = $jobClass;
        }

        // 3. مطابقة الجهة (الكلية / المركز) والإدارة / القسم ضمن الوحدات المتاحة للمستخدم
        $allowedIds = $user?->accessibleUnitIds();
        $colleges = OrganizationalUnit::accessibleTopBranches($allowedIds, withActiveChildren: true);
        $unitOptions = OrganizationalUnit::buildHierarchyOptions($allowedIds, onlyActive: true);

        $facultyName = $str('faculty_name');
        $deptName = $str('department_name');

        if ($facultyName !== '') {
            $matchedCollege = $this->findBestMatch(
                $facultyName,
                $colleges,
                static fn ($c) => (string) $c->unit_name_ar,
                static fn ($c) => (string) $c->organizational_unit_id
            );
            if ($matchedCollege !== null) {
                $fields['faculty_id'] = $matchedCollege;
                $matchedLabels[] = 'الجهة';
            }
        }

        $deptSearchPool = collect($unitOptions);
        if (! empty($fields['faculty_id'])) {
            $filteredPool = $deptSearchPool->filter(
                static fn (array $opt): bool => (string) ($opt['root_branch_id'] ?? '') === (string) $fields['faculty_id']
            );
            if ($filteredPool->isNotEmpty()) {
                $deptSearchPool = $filteredPool;
            }
        }

        $unitTarget = $deptName !== '' ? $deptName : $facultyName;
        if ($unitTarget !== '') {
            $matchedUnitId = $this->findBestMatch(
                $unitTarget,
                $deptSearchPool,
                static fn (array $opt): string => (string) ($opt['name'] ?? ''),
                static fn (array $opt): string => (string) ($opt['id'] ?? '')
            );
            if ($matchedUnitId !== null) {
                $fields['organizational_unit_id'] = $matchedUnitId;
                $matchedUnitOpt = collect($unitOptions)->firstWhere('id', $matchedUnitId);
                if (is_array($matchedUnitOpt) && ! empty($matchedUnitOpt['root_branch_id']) && empty($fields['faculty_id'])) {
                    $fields['faculty_id'] = (string) $matchedUnitOpt['root_branch_id'];
                }
                $matchedLabels[] = 'الإدارة / القسم';
            }
        }

        // 4. مطابقة الجداول المرجعية المخزنة مؤقتاً
        $specializations = ReferenceCacheService::specializations();
        $qualLevels = ReferenceCacheService::qualificationLevels();
        $ranks = ReferenceCacheService::academicRanks();
        $grades = ReferenceCacheService::jobGrades();
        $statuses = ReferenceCacheService::employmentStatuses();
        $positions = ReferenceCacheService::jobPositions();
        $titles = ReferenceCacheService::jobTitles();
        $universities = ReferenceCacheService::universities();
        $docTypes = ReferenceCacheService::documentTypes();
        $authorities = ReferenceCacheService::appointingAuthorities();
        $governorates = ReferenceCacheService::governorates();
        $qualGrades = class_exists(QualificationGrade::class)
            ? QualificationGrade::all()
            : collect();

        $refLookups = [
            [
                'raw' => $str('place_of_birth'),
                'target' => 'birth_governorate_id',
                'label' => 'محافظة الميلاد',
                'items' => $governorates,
                'nameFn' => static fn ($x) => (string) $x->name_ar,
                'idFn' => static fn ($x) => (string) $x->governorate_id,
            ],
            [
                'raw' => $str('appointing_authority_name'),
                'target' => 'appointing_authority_id',
                'label' => 'الجهة المعين بها',
                'items' => $authorities,
                'nameFn' => static fn ($x) => (string) $x->name_ar,
                'idFn' => static fn ($x) => (string) $x->appointing_authority_id,
            ],
            [
                'raw' => $str('exact_specialization_name'),
                'target' => 'exact_specialization_id',
                'label' => 'التخصص الدقيق',
                'items' => $specializations,
                'nameFn' => static fn ($x) => (string) $x->specialization_name_ar,
                'idFn' => static fn ($x) => (string) $x->specialization_id,
            ],
            [
                'raw' => $str('appointment_qual_level_name'),
                'target' => 'appointment_qual_level_id',
                'label' => 'المؤهل عند التعيين',
                'items' => $qualLevels,
                'nameFn' => static fn ($x) => (string) $x->level_name_ar,
                'idFn' => static fn ($x) => (string) $x->qualification_level_id,
            ],
            [
                'raw' => $str('employment_status_name'),
                'target' => 'employment_status_id',
                'label' => 'الوضع الحالي',
                'items' => $statuses,
                'nameFn' => static fn ($x) => (string) $x->status_name_ar,
                'idFn' => static fn ($x) => (string) $x->employment_status_id,
            ],
            [
                'raw' => $str('job_title_name'),
                'target' => 'job_title_id',
                'label' => 'المسمى الوظيفي',
                'items' => $titles,
                'nameFn' => static fn ($x) => (string) $x->title_name_ar,
                'idFn' => static fn ($x) => (string) $x->job_title_id,
            ],
            [
                'raw' => $str('job_position_name'),
                'target' => 'job_position_id',
                'label' => 'الموقف الوظيفي',
                'items' => $positions,
                'nameFn' => static fn ($x) => (string) $x->position_name_ar,
                'idFn' => static fn ($x) => (string) $x->job_position_id,
            ],
            [
                'raw' => $str('academic_rank_name'),
                'target' => 'academic_rank_id',
                'label' => 'الرتبة العلمية',
                'items' => $ranks,
                'nameFn' => static fn ($x) => (string) $x->rank_name_ar,
                'idFn' => static fn ($x) => (string) $x->academic_rank_id,
            ],
            [
                'raw' => $str('job_grade_name'),
                'target' => 'job_grade_id',
                'label' => 'الدرجة الوظيفية',
                'items' => $grades,
                'nameFn' => static fn ($x) => (string) $x->grade_name_ar,
                'idFn' => static fn ($x) => (string) $x->job_grade_id,
            ],
            [
                'raw' => $str('qualification_level_name'),
                'target' => 'qualification_level_id',
                'label' => 'المؤهل العلمي',
                'items' => $qualLevels,
                'nameFn' => static fn ($x) => (string) $x->level_name_ar,
                'idFn' => static fn ($x) => (string) $x->qualification_level_id,
            ],
            [
                'raw' => $str('qualification_specialization_name') !== '' ? $str('qualification_specialization_name') : $str('exact_specialization_name'),
                'target' => 'qualification_specialization_id',
                'label' => 'تخصص المؤهل',
                'items' => $specializations,
                'nameFn' => static fn ($x) => (string) $x->specialization_name_ar,
                'idFn' => static fn ($x) => (string) $x->specialization_id,
            ],
            [
                'raw' => $str('university_name'),
                'target' => 'university_id',
                'label' => 'الجامعة',
                'items' => $universities,
                'nameFn' => static fn ($x) => (string) $x->university_name_ar,
                'idFn' => static fn ($x) => (string) $x->university_id,
            ],
            [
                'raw' => $str('document_type_name'),
                'target' => 'document_type_id',
                'label' => 'نوع الوثيقة',
                'items' => $docTypes,
                'nameFn' => static fn ($x) => (string) $x->type_name_ar,
                'idFn' => static fn ($x) => (string) $x->document_type_id,
            ],
            [
                'raw' => $str('grade_or_gpa'),
                'target' => 'qualification_grade_id',
                'label' => 'التقدير',
                'items' => $qualGrades,
                'nameFn' => static fn ($x) => (string) $x->grade_name_ar,
                'idFn' => static fn ($x) => (string) $x->qualification_grade_id,
            ],
        ];

        foreach ($refLookups as $cfg) {
            if ($cfg['raw'] === '') {
                continue;
            }
            $matchedId = $this->findBestMatch($cfg['raw'], $cfg['items'], $cfg['nameFn'], $cfg['idFn']);
            if ($matchedId !== null) {
                $fields[$cfg['target']] = $matchedId;
                $matchedLabels[] = $cfg['label'];
            }
        }

        return [
            'fields' => $fields,
            'matched_labels' => array_values(array_unique($matchedLabels)),
        ];
    }

    /**
     * إيجاد أفضل مطابقة عربية بين النص المستخرج وقائمة المراجع باستخدام التطبيع وتطابق الكلمات.
     *
     * @param  iterable<mixed>  $items
     */
    private function findBestMatch(string $needle, iterable $items, callable $nameFn, callable $idFn): ?string
    {
        $normNeedle = $this->stripArabicArticle(ArabicSearchService::normalize($needle));
        if ($normNeedle === '' || mb_strlen($normNeedle, 'UTF-8') < 2) {
            return null;
        }

        $needleTokens = array_values(array_filter(
            explode(' ', $normNeedle),
            static fn (string $t): bool => mb_strlen($t, 'UTF-8') >= 2
        ));

        $bestId = null;
        $bestScore = 0.0;

        foreach ($items as $item) {
            $candidateRaw = (string) $nameFn($item);
            $normCand = $this->stripArabicArticle(ArabicSearchService::normalize($candidateRaw));
            if ($normCand === '') {
                continue;
            }

            if ($normCand === $normNeedle) {
                return (string) $idFn($item);
            }

            $score = 0.0;
            if (str_contains($normNeedle, $normCand)) {
                $score = 0.88;
            } elseif (str_contains($normCand, $normNeedle)) {
                $lenRatio = mb_strlen($normNeedle, 'UTF-8') / max(1, mb_strlen($normCand, 'UTF-8'));
                $score = 0.72 + (0.23 * $lenRatio);
            } elseif ($needleTokens !== []) {
                $candTokens = array_values(array_filter(
                    explode(' ', $normCand),
                    static fn (string $t): bool => mb_strlen($t, 'UTF-8') >= 2
                ));
                if ($candTokens !== []) {
                    $common = count(array_intersect($needleTokens, $candTokens));
                    if ($common > 0) {
                        $score = (2.0 * $common) / (count($needleTokens) + count($candTokens));
                    }
                }
            }

            if ($score > $bestScore && $score >= 0.55) {
                $bestScore = $score;
                $bestId = (string) $idFn($item);
            }
        }

        return $bestId;
    }

    private function stripArabicArticle(string $normalized): string
    {
        return preg_replace('/\bال(?=[\p{Arabic}]{2,})/u', '', $normalized) ?? $normalized;
    }
}
