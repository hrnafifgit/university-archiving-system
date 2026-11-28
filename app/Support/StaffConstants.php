<?php

namespace App\Support;

use App\Services\OperationalAlertService;
use App\Services\ReferenceCacheService;
use Illuminate\Support\Facades\Cache;

/**
 * ثوابت ودوال مساعدة موحدة لمنظومة شؤون الكادر والأرشفة وفق مخطط ERD-MAIN.
 */
final class StaffConstants
{
    public const GENDER_MALE = 'male';

    public const GENDER_FEMALE = 'female';

    public const GENDER_LABELS = [
        self::GENDER_MALE => 'ذكر',
        self::GENDER_FEMALE => 'أنثى',
    ];

    public const STAFF_TYPE_ACADEMIC = 'academic';

    public const STAFF_TYPE_ADMINISTRATIVE = 'administrative';

    public const STAFF_TYPE_CONTRACTOR = 'contractor';

    public const STAFF_TYPE_LABELS = [
        self::STAFF_TYPE_ACADEMIC => 'أكاديمي',
        self::STAFF_TYPE_ADMINISTRATIVE => 'إداري',
        self::STAFF_TYPE_CONTRACTOR => 'متعاقد',
    ];

    public const DATA_DOMAINS = [
        'all' => 'كافة البيانات',
        'academic' => 'الأكاديميون فقط',
        'administrative' => 'الموارد البشرية (الإداريون)',
        'contractor' => 'المتعاقدون فقط',
        'academic_and_contractor' => 'الشؤون الأكاديمية (الأكاديميون والمتعاقدون)',
        'dispatched' => 'البعثات والموفدون',
        'legal' => 'الشؤون القانونية (القرارات)',
        'self' => 'الملف الشخصي فقط',
    ];

    /**
     * ملف التعريف القياسي لكل دور: يربط الدور تلقائياً بنطاقه ومجال بياناته ومتطلباته.
     */
    public const ROLE_PROFILES = [
        'SUPER_ADMIN' => [
            'scope_level' => 'system',
            'data_domain' => 'all',
            'requires_unit' => false,
            'requires_employee' => false,
            'summary' => 'صلاحية كاملة على النظام وإدارة المستخدمين والهيكل التنظيمي',
        ],
        'UNIVERSITY_LEADERSHIP' => [
            'scope_level' => 'university',
            'data_domain' => 'all',
            'requires_unit' => false,
            'requires_employee' => false,
            'summary' => 'عرض كافة الإحصائيات والتقارير التفصيلية على مستوى الجامعة فقط (للقراءة)',
        ],
        'FACULTY_ADMIN' => [
            'scope_level' => 'faculty',
            'data_domain' => 'all',
            'requires_unit' => true,
            'requires_employee' => false,
            'summary' => 'إدارة كاملة لبيانات الموظفين والقرارات والأرشيف في كلية محددة فقط',
        ],
        'COLLEGE_DATA_ENTRY' => [
            'scope_level' => 'faculty',
            'data_domain' => 'all',
            'requires_unit' => true,
            'requires_employee' => false,
            'summary' => 'مُدخل بيانات الكلية / مسؤول النافذة: إدخال بيانات ووثائق الكوادر ورفعها للمراجعة دون اعتماد نهائي',
        ],
        'HR_MANAGER' => [
            'scope_level' => 'university',
            'data_domain' => 'administrative',
            'requires_unit' => false,
            'requires_employee' => false,
            'summary' => 'إدارة كاملة للموظفين الإداريين وقراراتهم وأرشيفهم في الجامعة كلها',
        ],
        'ACADEMIC_AFFAIRS_MANAGER' => [
            'scope_level' => 'university',
            'data_domain' => 'academic_and_contractor',
            'requires_unit' => false,
            'requires_employee' => false,
            'summary' => 'إدارة كاملة للأكاديميين والمتعاقدين وقراراتهم وأرشيفهم في الجامعة كلها',
        ],
        'ARCHIVE_OFFICER' => [
            'scope_level' => 'university',
            'data_domain' => 'all',
            'requires_unit' => false,
            'requires_employee' => false,
            'summary' => 'إدارة المستودع الرقمي ورفع وأرشفة الوثائق واستعراض التقارير',
        ],
        'LEGAL_AFFAIRS' => [
            'scope_level' => 'university',
            'data_domain' => 'legal',
            'requires_unit' => false,
            'requires_employee' => false,
            'summary' => 'إصدار وتعديل وحذف القرارات الإدارية واستعراض تقاريرها على مستوى الجامعة',
        ],
        'EMPLOYEE_SELF' => [
            'scope_level' => 'self',
            'data_domain' => 'self',
            'requires_unit' => false,
            'requires_employee' => true,
            'summary' => 'عرض بيانات الملف الشخصي للموظف فقط بدون أي صلاحيات أخرى',
        ],
    ];

    public const CHANGE_REQUEST_CATEGORIES = [
        'personal_data' => 'البيانات الشخصية',
        'academic_data' => 'البيانات الأكاديمية',
        'admin_data' => 'البيانات الإدارية',
        'hourly_data' => 'تعاقد بالساعات',
        'unit_data' => 'الوحدة التنظيمية والتنقلات',
        'rank_data' => 'الرتبة العلمية والتدرج',
        'employment_data' => 'التعيين والسجل الوظيفي',
        'payroll_data' => 'بيانات كشف الراتب',
        'qualification' => 'المؤهلات العلمية',
        'document_upload' => 'الوثائق والأرشيف',
        'other' => 'تعديل بيانات عامة',
    ];

    public const CHANGE_REQUEST_STATUSES = [
        'pending' => 'قيد الانتظار',
        'in_review' => 'قيد المراجعة',
        'approved' => 'معتمد',
        'rejected' => 'مرفوض',
        'applied' => 'منفذ',
    ];

    public const APPROVAL_STATUSES = [
        'pending' => 'قيد انتظار الاعتماد',
        'under_review' => 'قيد المراجعة والتأكيد',
        'approved' => 'معتمد ومدرج رسمياً',
        'rejected' => 'مرفوض',
    ];

    public const CHANGE_REQUEST_TYPES = [
        'accreditation' => 'طلب اعتماد كادر جديد',
        'modification' => 'طلب تعديل بيانات',
        'document_attachment' => 'طلب إرفاق وثيقة',
    ];

    public const COMPETENT_AUTHORITIES = [
        'hr' => 'الموارد البشرية (الإداريون)',
        'academic_affairs' => 'الشؤون الأكاديمية (الأكاديميون والمتعاقدون)',
        'legal_affairs' => 'الشؤون القانونية',
        'system_admin' => 'إدارة النظام',
    ];

    public const REQUEST_CHANNELS = [
        'web_portal' => 'البوابة الإلكترونية',
        'college_office' => 'مكتب الكلية',
        'phone' => 'اتصال / متابعة مباشرة',
        'paper_referral' => 'إحالة ورقية / رسالة',
        'api' => 'واجهة برمجية (API)',
    ];

    public const ALL_PERMISSIONS = [
        'manage_employees',
        'delete_employees',
        'manage_decisions',
        'delete_decisions',
        'manage_archive',
        'delete_archive',
        'manage_master_data',
        'view_reports',
        'manage_change_requests',
        'approve_change_requests',
        'manage_users',
    ];

    /**
     * تعريف الشاشة والعملية لكل صلاحية في المخطط (الشاشة / العملية).
     */
    public const PERMISSION_METADATA = [
        'manage_employees' => [
            'screen_name' => 'دليل وملف الكادر',
            'operation_name' => 'إضافة وتعديل السجلات',
            'description' => 'إضافة وتعديل بيانات الكادر والوحدات والرتب وكشوف الراتب والمؤهلات',
        ],
        'delete_employees' => [
            'screen_name' => 'دليل وملف الكادر',
            'operation_name' => 'أرشفة وتنشيط الملف',
            'description' => 'أرشفة وتعطيل ملفات الكادر وإعادة تنشيطها',
        ],
        'manage_decisions' => [
            'screen_name' => 'القرارات الإدارية',
            'operation_name' => 'إصدار وتعديل القرارات',
            'description' => 'إصدار وتعديل القرارات الإدارية',
        ],
        'delete_decisions' => [
            'screen_name' => 'القرارات الإدارية',
            'operation_name' => 'حذف القرارات',
            'description' => 'حذف وإلغاء القرارات الإدارية',
        ],
        'manage_archive' => [
            'screen_name' => 'المستودع الرقمي والأرشيف',
            'operation_name' => 'رفع وترقية الوثائق',
            'description' => 'رفع وترقية الوثائق بالأرشيف الرقمي',
        ],
        'delete_archive' => [
            'screen_name' => 'المستودع الرقمي والأرشيف',
            'operation_name' => 'حذف الوثائق',
            'description' => 'حذف وثائق الأرشيف وإصداراتها',
        ],
        'manage_master_data' => [
            'screen_name' => 'الهيكل والبيانات المرجعية',
            'operation_name' => 'إدارة المراجع والوحدات',
            'description' => 'إدارة الهيكل التنظيمي والبيانات المرجعية',
        ],
        'view_reports' => [
            'screen_name' => 'مركز التقارير والإحصائيات',
            'operation_name' => 'استعراض وتصدير التقارير',
            'description' => 'استعراض وتصدير التقارير والمصفوفات الإحصائية',
        ],
        'manage_change_requests' => [
            'screen_name' => 'طلبات التعديل وسير العمل',
            'operation_name' => 'تقديم ومتابعة الطلبات',
            'description' => 'إنشاء ومتابعة طلبات التعديل الرقمية',
        ],
        'approve_change_requests' => [
            'screen_name' => 'طلبات التعديل وسير العمل',
            'operation_name' => 'اعتماد وتوقيع الطلبات',
            'description' => 'اعتماد وتوقيع طلبات التعديل وسير العمل',
        ],
        'manage_users' => [
            'screen_name' => 'إدارة المستخدمين والتدقيق',
            'operation_name' => 'إدارة الحسابات والصلاحيات',
            'description' => 'إدارة حسابات المستخدمين والأدوار والصلاحيات الاستثنائية وسجل التدقيق',
        ],
    ];

    public const ROLE_DEFAULT_PERMISSIONS = [
        'SUPER_ADMIN' => self::ALL_PERMISSIONS,
        'UNIVERSITY_LEADERSHIP' => [
            'view_reports',
        ],
        'FACULTY_ADMIN' => [
            'manage_employees',
            'delete_employees',
            'manage_decisions',
            'delete_decisions',
            'manage_archive',
            'delete_archive',
            'view_reports',
            'manage_change_requests',
            'approve_change_requests',
        ],
        'COLLEGE_DATA_ENTRY' => [
            'manage_employees',
            'manage_archive',
            'view_reports',
            'manage_change_requests',
        ],
        'HR_MANAGER' => [
            'manage_employees',
            'delete_employees',
            'manage_decisions',
            'delete_decisions',
            'manage_archive',
            'delete_archive',
            'view_reports',
            'manage_change_requests',
            'approve_change_requests',
        ],
        'ACADEMIC_AFFAIRS_MANAGER' => [
            'manage_employees',
            'delete_employees',
            'manage_decisions',
            'delete_decisions',
            'manage_archive',
            'delete_archive',
            'view_reports',
            'manage_change_requests',
            'approve_change_requests',
        ],
        'ARCHIVE_OFFICER' => [
            'manage_archive',
            'delete_archive',
            'view_reports',
        ],
        'LEGAL_AFFAIRS' => [
            'manage_decisions',
            'delete_decisions',
            'view_reports',
        ],
        'EMPLOYEE_SELF' => [],
    ];

    /**
     * قائمة الحقول المسموح بتطبيقها آلياً عند اعتماد طلبات التعديل وفق جداول ERD-MAIN.
     */
    public const WORKFLOW_ALLOWED_FIELDS = [
        'employees' => [
            'full_name_ar',
            'gender',
            'date_of_birth',
            'place_of_birth',
            'national_id',
            'phone_number',
            'address',
            'email',
            'first_appointment_date',
            'initial_appointing_entity',
            'exact_specialization_id',
            'appointment_qual_level_id',
            'approval_status',
            'notes',
        ],
        'academic_staff' => [
            'academic_appointment_date',
            'is_department_head',
        ],
        'administrative_staff' => [
            'admin_appointment_date',
            'contract_type',
        ],
        'hourly_contractors' => [
            'first_contract_date',
            'job_classification',
            'contract_start_date',
            'contract_end_date',
            'weekly_hours',
        ],
        'contractor_contracts' => [
            'contract_number',
            'wage_system',
            'approved_wage',
            'weekly_hours',
            'contract_start_date',
            'contract_end_date',
            'notes',
        ],
        'employee_organizational_units' => [
            'organizational_unit_id',
            'start_date',
            'end_date',
            'is_primary_unit',
        ],
        'academic_rank_histories' => [
            'academic_rank_id',
            'start_date',
            'end_date',
            'is_current',
        ],
        'employment_records' => [
            'employment_status_id',
            'job_position_id',
            'job_title_id',
            'start_date',
            'end_date',
            'is_primary',
            'notes',
        ],
        'administrative_grade_histories' => [
            'job_grade_id',
            'start_date',
            'end_date',
            'is_current',
        ],
        'payroll_records' => [
            'payroll_month',
            'payroll_status_id',
            'job_title_id',
            'job_grade_id',
            'notes',
        ],
        'employee_qualifications' => [
            'qualification_level_id',
            'specialization_id',
            'university_id',
            'country_id',
            'degree_title',
            'grade_or_gpa',
            'study_mode',
            'dispatch_decision_id',
            'graduation_date',
            'award_date',
            'is_highest_qualification',
            'verification_status',
        ],
    ];

    public static function normalizeGender(?string $gender): ?string
    {
        if ($gender === null) {
            return null;
        }

        $value = mb_strtolower(trim($gender));

        return match ($value) {
            'male', 'm', 'ذكر' => self::GENDER_MALE,
            'female', 'f', 'أنثى', 'انثى' => self::GENDER_FEMALE,
            default => null,
        };
    }

    public static function isFemale(?string $gender): bool
    {
        return self::normalizeGender($gender) === self::GENDER_FEMALE;
    }

    public static function isMale(?string $gender): bool
    {
        return self::normalizeGender($gender) === self::GENDER_MALE;
    }

    public static function genderLabel(?string $gender): string
    {
        $normalized = self::normalizeGender($gender);

        return $normalized !== null ? (self::GENDER_LABELS[$normalized] ?? 'غير محدد') : 'غير محدد';
    }

    public static function changeRequestCategoryLabel(?string $category): string
    {
        return self::CHANGE_REQUEST_CATEGORIES[$category ?? ''] ?? ($category ?: 'تعديل بيانات');
    }

    public static function changeRequestStatusLabel(?string $status): string
    {
        return self::CHANGE_REQUEST_STATUSES[$status ?? ''] ?? ($status ?: 'قيد المعالجة');
    }

    public static function approvalStatusLabel(?string $status): string
    {
        return self::APPROVAL_STATUSES[$status ?? ''] ?? ($status ?: 'معتمد');
    }

    public static function changeRequestTypeLabel(?string $type): string
    {
        return self::CHANGE_REQUEST_TYPES[$type ?? ''] ?? ($type ?: 'طلب تعديل بيانات');
    }

    public static function competentAuthorityLabel(?string $authority): string
    {
        return self::COMPETENT_AUTHORITIES[$authority ?? ''] ?? ($authority ?: 'غير محدد');
    }

    public static function requestChannelLabel(?string $channel): string
    {
        return self::REQUEST_CHANNELS[$channel ?? ''] ?? ($channel ?: 'البوابة الإلكترونية');
    }

    /**
     * تسميات عربية موحدة لحقول قاعدة البيانات عند عرض طلبات التعديل وسجلات التدقيق.
     */
    public const FIELD_LABELS_AR = [
        'full_name_ar' => 'الاسم الكامل بالعربية',
        'employee_number' => 'الرقم الوظيفي',
        'national_id' => 'الرقم الوطني / الهوية',
        'gender' => 'النوع الاجتماعي',
        'date_of_birth' => 'تاريخ الميلاد',
        'place_of_birth' => 'محل الميلاد',
        'phone_number' => 'رقم الهاتف',
        'first_appointment_date' => 'تاريخ التعيين أول مرة',
        'initial_appointing_entity' => 'الجهة المعين بها أول مرة',
        'exact_specialization_id' => 'التخصص الدقيق',
        'appointment_qual_level_id' => 'المؤهل عند التعيين',
        'approval_status' => 'حالة الاعتماد',
        'is_active_record' => 'نشط بالنظام',
        'academic_appointment_date' => 'تاريخ التعيين الأكاديمي',
        'is_department_head' => 'رئيس قسم علمي',
        'admin_appointment_date' => 'تاريخ التعيين الإداري',
        'contract_type' => 'نوع العقد والتعيين',
        'contract_start_date' => 'تاريخ بدء العقد',
        'contract_end_date' => 'تاريخ انتهاء العقد',
        'first_contract_date' => 'تاريخ التعاقد الأول',
        'job_classification' => 'تصنيف الوظيفة',
        'contract_number' => 'رقم العقد',
        'wage_system' => 'نظام الأجر',
        'approved_wage' => 'الأجر المعتمد',
        'weekly_hours' => 'الساعات الأسبوعية',
        'organizational_unit_id' => 'الوحدة التنظيمية',
        'is_primary_unit' => 'وحدة أساسية',
        'academic_rank_id' => 'الرتبة العلمية',
        'is_current' => 'الرتبة الحالية',
        'employment_status_id' => 'الحالة الوظيفية',
        'job_position_id' => 'الموقف الوظيفي',
        'job_title_id' => 'المسمى الوظيفي',
        'job_grade_id' => 'الدرجة الوظيفية',
        'start_date' => 'تاريخ البدء',
        'end_date' => 'تاريخ الانتهاء',
        'is_primary' => 'التكليف الرئيسي',
        'payroll_month' => 'شهر الكشف',
        'payroll_status_id' => 'الحالة بكشف الراتب',
        'qualification_level_id' => 'المستوى العلمي',
        'specialization_id' => 'التخصص العلمي',
        'university_id' => 'الجامعة المانحة',
        'country_id' => 'الدولة',
        'degree_title' => 'عنوان الدرجة العلمية',
        'grade_or_gpa' => 'التقدير / المعدل',
        'graduation_date' => 'تاريخ التخرج',
        'award_date' => 'تاريخ المنح / المعادلة',
        'is_highest_qualification' => 'أعلى مؤهل علمي',
        'verification_status' => 'حالة التحقق والمصادقة',
        'document_type_id' => 'نوع الوثيقة',
        'document_title' => 'عنوان الوثيقة',
        'auto_link_number' => 'رقم الربط / القيد',
        'document_date' => 'تاريخ الوثيقة',
        'qualification_id' => 'المؤهل المرتبط',
        'decision_id' => 'القرار المرتبط',
        'is_confidential' => 'وثيقة سرية',
        'decision_type_id' => 'نوع القرار',
        'decision_number' => 'رقم القرار',
        'issue_date' => 'تاريخ الإصدار',
        'effective_start_date' => 'تاريخ النفاذ',
        'effective_end_date' => 'تاريخ انتهاء السريان',
        'is_valid' => 'سريان القرار',
        'username' => 'اسم الدخول',
        'scope_level' => 'مستوى النطاق الهرمي',
        'scope_unit_id' => 'وحدة النطاق',
        'is_active' => 'الحالة (مفعل)',
        'notes' => 'ملاحظات',
    ];

    public static function fieldLabel(string $field): string
    {
        return self::FIELD_LABELS_AR[$field] ?? $field;
    }

    public static function defaultPermissionsForRole(?string $roleCode): array
    {
        return self::ROLE_DEFAULT_PERMISSIONS[$roleCode ?? ''] ?? [];
    }

    public static function filterWorkflowValues(string $table, array $values): array
    {
        $allowed = self::WORKFLOW_ALLOWED_FIELDS[$table] ?? [];
        if (empty($allowed)) {
            return [];
        }

        $filtered = array_intersect_key($values, array_flip($allowed));

        if ($table === 'employees' && array_key_exists('gender', $filtered)) {
            $normalized = self::normalizeGender($filtered['gender']);
            if ($normalized !== null) {
                $filtered['gender'] = $normalized;
            } else {
                unset($filtered['gender']);
            }
        }

        return $filtered;
    }

    /**
     * مسح ذاكرة التخزين المؤقت للإحصائيات مع رفع إصدار المفاتيح المفلترة.
     */
    public static function clearStatsCache(): void
    {
        Cache::forget('dashboard_core_metrics');
        $version = (int) Cache::get('uas_stats_version', 1);
        Cache::forever('uas_stats_version', $version + 1);
        ReferenceCacheService::clearCache();
        OperationalAlertService::clearSnapshotCache();
    }
}
