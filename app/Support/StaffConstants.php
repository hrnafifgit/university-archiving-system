<?php

namespace App\Support;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\AppUser;
use App\Services\AuditLogService;
use App\Services\OperationalAlertService;
use App\Services\ReferenceCacheService;
use App\Support\Realtime\RealtimeDispatcher;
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

    public const SCOPE_LEVELS = [
        'university' => 'الجامعة ككل (وحدة الجامعة)',
        'faculty' => 'على مستوى كلية / مركز',
        'department' => 'على مستوى قسم',
        'unit' => 'على مستوى وحدة',
        'self' => 'الملف الشخصي فقط (ذاتي)',
    ];

    public const UNIT_SCOPED_LEVELS = ['university', 'faculty', 'department', 'unit', 'center', 'administration', 'college', 'institute'];

    public const STAFF_CATEGORY_OPTIONS = [
        'academic' => 'أكاديمي',
        'administrative' => 'إداري',
    ];

    public const HOURLY_CLASSIFICATIONS = [
        'academic' => 'متعاقد أكاديمي',
        'administrative' => 'متعاقد إداري',
    ];

    public const DATA_DOMAINS = [
        'all' => 'أكاديمي وإداري',
        'academic' => 'أكاديمي',
        'administrative' => 'إداري',
    ];

    /**
     * النطاقات النوعية المبسطة المعروضة في واجهات الصلاحيات والأدوار (أكاديمي / إداري / الكل).
     */
    public const UI_DATA_DOMAINS = [
        'all' => 'أكاديمي وإداري',
        'academic' => 'أكاديمي',
        'administrative' => 'إداري',
    ];

    /**
     * النطاق الجغرافي المبسط المعروض في واجهات الصلاحيات والأدوار (الملف الشخصي / الوحدة التنظيمية).
     */
    public const UI_SCOPE_MODES = [
        'self' => 'الملف الشخصي',
        'unit' => 'الوحدة التنظيمية',
    ];

    public static function normalizeUiDataDomain(?string $raw): string
    {
        return match (strtolower(trim((string) $raw))) {
            'academic', 'academic_and_contractor' => 'academic',
            'administrative' => 'administrative',
            default => 'all',
        };
    }

    public static function normalizeHourlyClassification(?string $raw): string
    {
        $v = mb_strtolower(trim((string) $raw));
        if (in_array($v, ['academic', 'أكاديمي', 'اكاديمي', 'تدريس'], true)) {
            return 'academic';
        }

        return 'administrative';
    }

    public static function hourlyClassificationLabel(?string $raw): string
    {
        return self::normalizeHourlyClassification($raw) === 'academic'
            ? self::HOURLY_CLASSIFICATIONS['academic']
            : self::HOURLY_CLASSIFICATIONS['administrative'];
    }

    public static function hourlyAcademicSqlCondition(string $alias = 'hrc'): string
    {
        return "LOWER(COALESCE({$alias}.job_classification, 'administrative')) IN ('academic', 'أكاديمي', 'اكاديمي', 'تدريس')";
    }

    /**
     * النطاقات المكانية المتاحة ديناميكياً حسب أنواع الوحدات المفعلة (الجامعة، الكلية/المركز، القسم إذا فُعّل، الذاتي).
     *
     * @return array<string, string>
     */
    public static function assignableScopeLevels(bool $includeSystem = false): array
    {
        $levels = ['university' => 'الجامعة ككل (وحدة الجامعة)'];
        try {
            $unitTypes = ReferenceCacheService::unitTypes()
                ->filter(fn ($ut) => $ut->isScopeEligible());

            foreach ($unitTypes as $ut) {
                $tier = $ut->effectiveScopeLevel();

                if ($tier === 'university') {
                    $levels['university'] = 'الجامعة ككل (وحدة الجامعة)';
                } elseif ($tier === 'faculty') {
                    $levels['faculty'] = 'على مستوى كلية / مركز';
                } elseif ($tier === 'department') {
                    $levels['department'] = 'على مستوى قسم';
                } elseif (! isset($levels[$tier])) {
                    $levels[$tier] = self::SCOPE_LEVELS[$tier] ?? ('على مستوى '.$ut->type_name_ar);
                }
            }
        } catch (\Throwable) {
            $levels['faculty'] = 'على مستوى كلية / مركز';
        }

        $levels['self'] = 'الملف الشخصي فقط (ذاتي)';

        return $levels;
    }

    /**
     * تطبيع مصفوفة الفئات المسموحة (أكاديمي، إداري، أو الكل) بصنفين فقط.
     *
     * @return list<string>
     */
    public static function normalizeStaffTypes(mixed $types, ?string $legacyDomain = null): array
    {
        if (is_string($types)) {
            $decoded = json_decode($types, true);
            $types = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $types)));
        }

        if (is_array($types) && ! empty($types)) {
            $clean = [];
            foreach ($types as $t) {
                $t = strtolower(trim((string) $t));
                if ($t === 'all') {
                    return ['all'];
                }
                if (in_array($t, ['academic', 'administrative'], true) && ! in_array($t, $clean, true)) {
                    $clean[] = $t;
                }
            }
            if (! empty($clean)) {
                if (count($clean) === 2) {
                    return ['all'];
                }

                return $clean;
            }
        }

        if ($legacyDomain !== null && $legacyDomain !== '') {
            return match ($legacyDomain) {
                'academic', 'dispatched' => ['academic'],
                'administrative', 'contractor' => ['administrative'],
                'self' => [],
                default => ['all'],
            };
        }

        return ['all'];
    }

    public static function staffTypeLabel(?string $type): string
    {
        return match (strtolower(trim((string) $type))) {
            'academic' => 'أكاديمي',
            'administrative' => 'إداري',
            'hourly', 'contractor' => 'متعاقد بالساعات',
            'dual' => 'مزدوج الصفة',
            default => (string) ($type ?: 'غير محدد'),
        };
    }

    public static function staffTypesLabel(array $types): string
    {
        $normalized = self::normalizeStaffTypes($types);
        if (in_array('all', $normalized, true)) {
            return 'الكل (أكاديمي + إداري)';
        }
        if (empty($normalized)) {
            return 'الملف الشخصي فقط';
        }

        return implode(' + ', array_map(fn ($t) => self::STAFF_CATEGORY_OPTIONS[$t] ?? $t, $normalized));
    }

    /**
     * ملف التعريف القياسي لكل دور: يربط الدور تلقائياً بنطاقه ومجال بياناته ومتطلباته.
     */
    public const ROLE_PROFILES = [
        'SUPER_ADMIN' => [
            'scope_level' => 'university',
            'data_domain' => 'all',
            'requires_unit' => true,
            'requires_employee' => false,
            'summary' => 'صلاحية كاملة على النظام وإدارة المستخدمين والهيكل التنظيمي (ضمن وحدة الجامعة ككل)',
        ],
        'UNIVERSITY_LEADERSHIP' => [
            'scope_level' => 'university',
            'data_domain' => 'all',
            'requires_unit' => true,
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
        'HR_MANAGER' => [
            'scope_level' => 'university',
            'data_domain' => 'administrative',
            'requires_unit' => true,
            'requires_employee' => false,
            'summary' => 'إدارة كاملة للموظفين الإداريين والمتعاقدين بالساعات وقراراتهم وأرشيفهم في الجامعة كلها',
        ],
        'ACADEMIC_AFFAIRS_MANAGER' => [
            'scope_level' => 'university',
            'data_domain' => 'academic',
            'requires_unit' => true,
            'requires_employee' => false,
            'summary' => 'إدارة كاملة للكادر الأكاديمي الدائم وقراراته وأرشيفه في الجامعة كلها',
        ],
        'ARCHIVE_OFFICER' => [
            'scope_level' => 'university',
            'data_domain' => 'all',
            'requires_unit' => true,
            'requires_employee' => false,
            'summary' => 'إدارة المستودع الرقمي ورفع وأرشفة الوثائق واستعراض التقارير',
        ],
        'LEGAL_AFFAIRS' => [
            'scope_level' => 'university',
            'data_domain' => 'legal',
            'requires_unit' => true,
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
        'qualification' => 'المؤهلات العلمية',
        'decision' => 'القرارات الإدارية',
        'employment' => 'التعيين والسجل الوظيفي',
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
        'hr' => 'الموارد البشرية (الإداريون والمتعاقدون)',
        'academic_affairs' => 'الشؤون الأكاديمية (الأكاديميون الدائمون)',
        'archive' => 'الأرشيف الرقمي والوثائق',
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

    /**
     * أعمدة الإجراءات القياسية في مصفوفة الصلاحيات (الشاشة × الإجراء).
     */
    public const PERMISSION_ACTIONS = [
        'view' => ['label' => 'عرض',    'icon' => 'fa-eye'],
        'create' => ['label' => 'إضافة',  'icon' => 'fa-plus'],
        'update' => ['label' => 'تعديل',  'icon' => 'fa-pen'],
        'delete' => ['label' => 'حذف',    'icon' => 'fa-trash'],
        'export' => ['label' => 'تصدير',  'icon' => 'fa-file-export'],
        'approve' => ['label' => 'اعتماد', 'icon' => 'fa-circle-check'],
    ];

    /**
     * شاشات النظام بالترتيب المعتمد في مصفوفة الصلاحيات.
     */
    public const SYSTEM_ADMIN_ONLY_SCREENS = ['users', 'roles', 'audit_logs'];

    public const EMPLOYEE_SELF_EXCLUDED_SCREENS = ['dashboard'];

    public const PERMISSION_SCREENS = [
        'dashboard' => [
            'name' => 'الرئيسية',
            'icon' => 'fa-chart-pie',
            'actions' => ['view'],
        ],
        'ai_assistant' => [
            'name' => 'المساعد الذكي',
            'icon' => 'fa-wand-magic-sparkles',
            'actions' => ['view'],
        ],
        'profile' => [
            'name' => 'الملف الشخصي',
            'icon' => 'fa-id-badge',
            'actions' => ['view', 'update'],
        ],
        'employees' => [
            'name' => 'الكادر',
            'icon' => 'fa-users',
            'actions' => ['view', 'create', 'update', 'delete', 'export'],
        ],
        'decisions' => [
            'name' => 'الشؤون القانونية',
            'icon' => 'fa-gavel',
            'actions' => ['view', 'create', 'update', 'delete', 'export'],
        ],
        'archive' => [
            'name' => 'الأرشيف',
            'icon' => 'fa-folder-tree',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'master_data' => [
            'name' => 'الهيكل',
            'icon' => 'fa-sitemap',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'reports' => [
            'name' => 'التقارير',
            'icon' => 'fa-file-lines',
            'actions' => ['view', 'export'],
        ],
        'change_requests' => [
            'name' => 'الاعتمادات',
            'icon' => 'fa-clipboard-check',
            'actions' => ['view', 'approve'],
        ],
        'roles' => [
            'name' => 'الصلاحيات',
            'icon' => 'fa-user-shield',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'users' => [
            'name' => 'المستخدمين',
            'icon' => 'fa-users-gear',
            'actions' => ['view', 'create', 'update', 'delete'],
        ],
        'audit_logs' => [
            'name' => 'سجل التدقيق والصيانة',
            'icon' => 'fa-clipboard-list',
            'actions' => ['view', 'create', 'delete', 'export'],
        ],
    ];

    public const ALL_PERMISSIONS = [
        'dashboard.view',
        'ai_assistant.view',
        'profile.view',
        'profile.update',
        'employees.view',
        'employees.create',
        'employees.update',
        'employees.delete',
        'employees.export',
        'decisions.view',
        'decisions.create',
        'decisions.update',
        'decisions.delete',
        'decisions.export',
        'archive.view',
        'archive.create',
        'archive.update',
        'archive.delete',
        'master_data.view',
        'master_data.create',
        'master_data.update',
        'master_data.delete',
        'reports.view',
        'reports.export',
        'change_requests.view',
        'change_requests.approve',
        'users.view',
        'users.create',
        'users.update',
        'users.delete',
        'roles.view',
        'roles.create',
        'roles.update',
        'roles.delete',
        'audit_logs.view',
        'audit_logs.create',
        'audit_logs.delete',
        'audit_logs.export',
    ];

    /**
     * خريطة توافق انتقالية للرموز القديمة (Legacy aliases -> Granular codes).
     */
    public const LEGACY_PERMISSION_ALIASES = [
        'manage_employees' => ['employees.create', 'employees.update'],
        'delete_employees' => ['employees.delete'],
        'manage_decisions' => ['decisions.create', 'decisions.update'],
        'delete_decisions' => ['decisions.delete'],
        'manage_archive' => ['archive.create', 'archive.update'],
        'delete_archive' => ['archive.delete'],
        'manage_master_data' => ['master_data.view', 'master_data.create', 'master_data.update', 'master_data.delete'],
        'view_reports' => ['reports.view'],
        'approve_change_requests' => ['change_requests.approve'],
        'manage_users' => ['users.view', 'users.create', 'users.update', 'users.delete', 'roles.view', 'audit_logs.view'],
    ];

    /**
     * تعريف الشاشة والعملية لكل صلاحية في المصفوفة التفصيلية (الشاشة × الإجراء).
     */
    public const PERMISSION_METADATA = [
        // 1. الشاشة الرئيسية
        'dashboard.view' => [
            'screen_key' => 'dashboard', 'action_key' => 'view', 'sort_order' => 10,
            'screen_name' => 'الشاشة الرئيسية', 'operation_name' => 'عرض',
            'description' => 'الدخول إلى لوحة المؤشرات والإحصائيات المركزية',
        ],
        'ai_assistant.view' => [
            'screen_key' => 'ai_assistant', 'action_key' => 'view', 'sort_order' => 15,
            'screen_name' => 'المساعد الذكي', 'operation_name' => 'استخدام',
            'description' => 'فتح نظام الذكاء الاصطناعي الخارجي',
        ],
        // 1b. الملف الشخصي (الخدمة الذاتية المستقلة عن دليل الكادر والأرشيف)
        'profile.view' => [
            'screen_key' => 'profile', 'action_key' => 'view', 'sort_order' => 18,
            'screen_name' => 'الملف الشخصي', 'operation_name' => 'عرض',
            'description' => 'استعراض الملف الشخصي والوثائق الذاتية وصورة المستخدم المرتبط بسجل كادر',
        ],
        'profile.update' => [
            'screen_key' => 'profile', 'action_key' => 'update', 'sort_order' => 19,
            'screen_name' => 'الملف الشخصي', 'operation_name' => 'تعديل',
            'description' => 'رفع ومتابعة وإعادة إرسال طلبات تعديل بيانات الملف الشخصي (تُطبَّق بعد الاعتماد في شاشة الاعتمادات)',
        ],
        // 2. شاشة الكادر
        'employees.view' => [
            'screen_key' => 'employees', 'action_key' => 'view', 'sort_order' => 20,
            'screen_name' => 'شاشة الكادر', 'operation_name' => 'عرض',
            'description' => 'استعراض دليل الكادر وملفات الموظفين ضمن النطاق المصرح به',
        ],
        'employees.create' => [
            'screen_key' => 'employees', 'action_key' => 'create', 'sort_order' => 21,
            'screen_name' => 'شاشة الكادر', 'operation_name' => 'إضافة',
            'description' => 'إضافة كادر جديد واستيراد السجلات وإضافة العقود والمؤهلات',
        ],
        'employees.update' => [
            'screen_key' => 'employees', 'action_key' => 'update', 'sort_order' => 22,
            'screen_name' => 'شاشة الكادر', 'operation_name' => 'تعديل',
            'description' => 'تعديل بيانات الكادر والرتب والوحدات وكشوف الراتب',
        ],
        'employees.delete' => [
            'screen_key' => 'employees', 'action_key' => 'delete', 'sort_order' => 23,
            'screen_name' => 'شاشة الكادر', 'operation_name' => 'حذف',
            'description' => 'أرشفة وتعطيل وإعادة تنشيط ملفات الكادر وحذف السجلات الفرعية',
        ],
        'employees.export' => [
            'screen_key' => 'employees', 'action_key' => 'export', 'sort_order' => 24,
            'screen_name' => 'شاشة الكادر', 'operation_name' => 'تصدير',
            'description' => 'تصدير بيانات الكادر إلى Excel وطباعة العقود',
        ],
        // 3. شاشة الشؤون القانونية (القرارات)
        'decisions.view' => [
            'screen_key' => 'decisions', 'action_key' => 'view', 'sort_order' => 30,
            'screen_name' => 'شاشة الشؤون القانونية', 'operation_name' => 'عرض',
            'description' => 'الاطلاع على سجل القرارات الإدارية',
        ],
        'decisions.create' => [
            'screen_key' => 'decisions', 'action_key' => 'create', 'sort_order' => 31,
            'screen_name' => 'شاشة الشؤون القانونية', 'operation_name' => 'إضافة',
            'description' => 'إصدار قرار إداري جديد',
        ],
        'decisions.update' => [
            'screen_key' => 'decisions', 'action_key' => 'update', 'sort_order' => 32,
            'screen_name' => 'شاشة الشؤون القانونية', 'operation_name' => 'تعديل',
            'description' => 'تعديل بيانات وسريان القرارات الإدارية',
        ],
        'decisions.delete' => [
            'screen_key' => 'decisions', 'action_key' => 'delete', 'sort_order' => 33,
            'screen_name' => 'شاشة الشؤون القانونية', 'operation_name' => 'حذف',
            'description' => 'حذف وإلغاء القرارات الإدارية',
        ],
        'decisions.export' => [
            'screen_key' => 'decisions', 'action_key' => 'export', 'sort_order' => 34,
            'screen_name' => 'شاشة الشؤون القانونية', 'operation_name' => 'تصدير',
            'description' => 'تصدير وطباعة تقارير القرارات والمتعاقدين',
        ],
        // 4. شاشة الأرشيف
        'archive.view' => [
            'screen_key' => 'archive', 'action_key' => 'view', 'sort_order' => 40,
            'screen_name' => 'شاشة الأرشيف', 'operation_name' => 'عرض',
            'description' => 'استعراض ومعاينة وتنزيل وثائق الأرشيف الرقمي',
        ],
        'archive.create' => [
            'screen_key' => 'archive', 'action_key' => 'create', 'sort_order' => 41,
            'screen_name' => 'شاشة الأرشيف', 'operation_name' => 'إضافة',
            'description' => 'رفع وثائق وإصدارات جديدة في الأرشيف الرقمي',
        ],
        'archive.update' => [
            'screen_key' => 'archive', 'action_key' => 'update', 'sort_order' => 42,
            'screen_name' => 'شاشة الأرشيف', 'operation_name' => 'تعديل',
            'description' => 'تحديث بيانات الوثائق واعتماد الإصدار النشط',
        ],
        'archive.delete' => [
            'screen_key' => 'archive', 'action_key' => 'delete', 'sort_order' => 43,
            'screen_name' => 'شاشة الأرشيف', 'operation_name' => 'حذف',
            'description' => 'حذف وثائق الأرشيف وإصداراتها',
        ],
        // 5. شاشة الهيكل
        'master_data.view' => [
            'screen_key' => 'master_data', 'action_key' => 'view', 'sort_order' => 50,
            'screen_name' => 'شاشة الهيكل', 'operation_name' => 'عرض',
            'description' => 'عرض الهيكل التنظيمي والبيانات المرجعية',
        ],
        'master_data.create' => [
            'screen_key' => 'master_data', 'action_key' => 'create', 'sort_order' => 51,
            'screen_name' => 'شاشة الهيكل', 'operation_name' => 'إضافة',
            'description' => 'إضافة وحدات تنظيمية أو بيانات مرجعية جديدة',
        ],
        'master_data.update' => [
            'screen_key' => 'master_data', 'action_key' => 'update', 'sort_order' => 52,
            'screen_name' => 'شاشة الهيكل', 'operation_name' => 'تعديل',
            'description' => 'تعديل بيانات الوحدات التنظيمية والمراجع',
        ],
        'master_data.delete' => [
            'screen_key' => 'master_data', 'action_key' => 'delete', 'sort_order' => 53,
            'screen_name' => 'شاشة الهيكل', 'operation_name' => 'حذف',
            'description' => 'حذف الوحدات التنظيمية والبيانات المرجعية',
        ],
        // 6. شاشة التقارير
        'reports.view' => [
            'screen_key' => 'reports', 'action_key' => 'view', 'sort_order' => 60,
            'screen_name' => 'شاشة التقارير', 'operation_name' => 'عرض',
            'description' => 'استعراض التقارير الإحصائية والمصفوفات وبيان الحالة',
        ],
        'reports.export' => [
            'screen_key' => 'reports', 'action_key' => 'export', 'sort_order' => 61,
            'screen_name' => 'شاشة التقارير', 'operation_name' => 'تصدير',
            'description' => 'تصدير التقارير والمصفوفات إلى Excel / طباعة',
        ],
        // 7. شاشة الاعتمادات
        'change_requests.view' => [
            'screen_key' => 'change_requests', 'action_key' => 'view', 'sort_order' => 70,
            'screen_name' => 'شاشة الاعتمادات', 'operation_name' => 'عرض',
            'description' => 'استعراض طلبات التعديل الخاصة بالمستخدم أو ضمن نطاقه وتتبّع مراحلها',
        ],
        'change_requests.approve' => [
            'screen_key' => 'change_requests', 'action_key' => 'approve', 'sort_order' => 71,
            'screen_name' => 'شاشة الاعتمادات', 'operation_name' => 'اعتماد',
            'description' => 'مراجعة واعتماد أو رفض طلبات التعديل (يتطلب نطاق قسم أو كلية أو جامعة)',
        ],
        // 8. شاشة المستخدمين
        'users.view' => [
            'screen_key' => 'users', 'action_key' => 'view', 'sort_order' => 80,
            'screen_name' => 'شاشة المستخدمين', 'operation_name' => 'عرض',
            'description' => 'استعراض قائمة حسابات المستخدمين ونطاقاتهم',
        ],
        'users.create' => [
            'screen_key' => 'users', 'action_key' => 'create', 'sort_order' => 81,
            'screen_name' => 'شاشة المستخدمين', 'operation_name' => 'إضافة',
            'description' => 'إنشاء حسابات مستخدمين جديدة وربطها بالكادر',
        ],
        'users.update' => [
            'screen_key' => 'users', 'action_key' => 'update', 'sort_order' => 82,
            'screen_name' => 'شاشة المستخدمين', 'operation_name' => 'تعديل',
            'description' => 'تعديل بيانات الحسابات وتفعيلها/تعطيلها ومنح صلاحيات استثنائية',
        ],
        'users.delete' => [
            'screen_key' => 'users', 'action_key' => 'delete', 'sort_order' => 83,
            'screen_name' => 'شاشة المستخدمين', 'operation_name' => 'حذف',
            'description' => 'حذف حسابات المستخدمين نهائياً',
        ],
        // 9. شاشة الصلاحيات
        'roles.view' => [
            'screen_key' => 'roles', 'action_key' => 'view', 'sort_order' => 90,
            'screen_name' => 'شاشة الصلاحيات', 'operation_name' => 'عرض',
            'description' => 'استعراض الأدوار الوظيفية ومصفوفة الصلاحيات',
        ],
        'roles.create' => [
            'screen_key' => 'roles', 'action_key' => 'create', 'sort_order' => 91,
            'screen_name' => 'شاشة الصلاحيات', 'operation_name' => 'إضافة',
            'description' => 'إنشاء أدوار وظيفية جديدة',
        ],
        'roles.update' => [
            'screen_key' => 'roles', 'action_key' => 'update', 'sort_order' => 92,
            'screen_name' => 'شاشة الصلاحيات', 'operation_name' => 'تعديل',
            'description' => 'تعديل بيانات الأدوار وتحديث مصفوفة الصلاحيات',
        ],
        'roles.delete' => [
            'screen_key' => 'roles', 'action_key' => 'delete', 'sort_order' => 93,
            'screen_name' => 'شاشة الصلاحيات', 'operation_name' => 'حذف',
            'description' => 'حذف الأدوار الوظيفية غير المرتبطة بمستخدمين',
        ],
        // 10. سجل التدقيق والصيانة
        'audit_logs.view' => [
            'screen_key' => 'audit_logs', 'action_key' => 'view', 'sort_order' => 100,
            'screen_name' => 'سجل التدقيق والصيانة', 'operation_name' => 'عرض',
            'description' => 'عرض سجل الرقابة والتدقيق وحالة النظام والنسخ الاحتياطية',
        ],
        'audit_logs.create' => [
            'screen_key' => 'audit_logs', 'action_key' => 'create', 'sort_order' => 101,
            'screen_name' => 'سجل التدقيق والصيانة', 'operation_name' => 'إضافة',
            'description' => 'إنشاء نسخ احتياطية وتشغيل فحص السلامة ومهام الصيانة',
        ],
        'audit_logs.delete' => [
            'screen_key' => 'audit_logs', 'action_key' => 'delete', 'sort_order' => 102,
            'screen_name' => 'سجل التدقيق والصيانة', 'operation_name' => 'حذف',
            'description' => 'حذف النسخ الاحتياطية أو تفريغ المهام الفاشلة',
        ],
        'audit_logs.export' => [
            'screen_key' => 'audit_logs', 'action_key' => 'export', 'sort_order' => 103,
            'screen_name' => 'سجل التدقيق والصيانة', 'operation_name' => 'تصدير',
            'description' => 'تنزيل حزم النسخ الاحتياطي',
        ],
    ];

    private const MANAGER_BASE_PERMISSIONS = [
        'dashboard.view',
        'profile.view',
        'profile.update',
        'employees.view',
        'employees.create',
        'employees.update',
        'employees.delete',
        'employees.export',
        'decisions.view',
        'decisions.create',
        'decisions.update',
        'decisions.delete',
        'decisions.export',
        'archive.view',
        'archive.create',
        'archive.update',
        'archive.delete',
        'reports.view',
        'reports.export',
        'change_requests.view',
        'change_requests.approve',
    ];

    public const ROLE_DEFAULT_PERMISSIONS = [
        'SUPER_ADMIN' => self::ALL_PERMISSIONS,
        'UNIVERSITY_LEADERSHIP' => [
            'dashboard.view',
            'profile.view',
            'profile.update',
            'employees.view',
            'employees.export',
            'decisions.view',
            'decisions.export',
            'archive.view',
            'reports.view',
            'reports.export',
            'change_requests.view',
        ],
        'FACULTY_ADMIN' => self::MANAGER_BASE_PERMISSIONS,
        'HR_MANAGER' => self::MANAGER_BASE_PERMISSIONS,
        'ACADEMIC_AFFAIRS_MANAGER' => self::MANAGER_BASE_PERMISSIONS,
        'ARCHIVE_OFFICER' => [
            'dashboard.view',
            'profile.view',
            'profile.update',
            'employees.view',
            'archive.view',
            'archive.create',
            'archive.update',
            'archive.delete',
            'change_requests.view',
            'change_requests.approve',
            'reports.view',
            'reports.export',
        ],
        'LEGAL_AFFAIRS' => [
            'dashboard.view',
            'profile.view',
            'profile.update',
            'employees.view',
            'decisions.view',
            'decisions.create',
            'decisions.update',
            'decisions.delete',
            'decisions.export',
            'reports.view',
            'reports.export',
        ],
        'EMPLOYEE_SELF' => [
            'profile.view',
            'profile.update',
        ],
    ];

    /**
     * قائمة الحقول المسموح بتطبيقها آلياً عند اعتماد طلبات التعديل وفق جداول ERD-MAIN.
     */
    public const WORKFLOW_ALLOWED_FIELDS = [
        'employees' => [
            'full_name_ar',
            'gender',
            'date_of_birth',
            'birth_governorate_id',
            'place_of_birth',
            'national_id',
            'phone_number',
            'address',
            'email',
            'first_appointment_date',
            'appointing_authority_id',
            'exact_specialization_id',
            'appointment_qual_level_id',
        ],
        'academic_staff' => [
            'academic_appointment_date',
        ],
        'administrative_staff' => [
            'admin_appointment_date',
        ],
        'hourly_contractors' => [
            'first_contract_date',
            'job_classification',
        ],
        'contractor_contracts' => [
            'contract_number',
            'weekly_hours',
            'contract_start_date',
            'contract_end_date',
        ],
        'employee_organizational_units' => [
            'organizational_unit_id',
            'start_date',
            'is_primary_unit',
        ],
        'academic_rank_histories' => [
            'academic_rank_id',
            'decision_id',
            'start_date',
        ],
        'employment_records' => [
            'employment_status_id',
            'job_position_id',
            'job_title_id',
            'start_date',
            'end_date',
            'is_primary',
        ],
        'administrative_grade_histories' => [
            'job_grade_id',
            'decision_id',
            'start_date',
        ],
        'employee_qualifications' => [
            'qualification_level_id',
            'specialization_id',
            'university_id',
            'qualification_grade_id',
            'graduation_date',
        ],
        'documents' => [
            'document_type_id',
            'document_title',
            'document_date',
            'qualification_id',
            'decision_id',
            'contract_id',
            'is_confidential',
        ],
        'document_versions' => [
            'document_id',
            'document_version_id',
            'version_number',
        ],
        'employee_decisions' => [
            'decision_type_id',
            'decision_number',
            'issue_date',
            'effective_start_date',
            'effective_end_date',
            'is_valid',
            'statement',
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
        'birth_governorate_id' => 'محافظة الميلاد',
        'place_of_birth' => 'محل الميلاد',
        'address' => 'عنوان السكن',
        'email' => 'البريد الإلكتروني',
        'phone_number' => 'رقم الهاتف',
        'first_appointment_date' => 'تاريخ التعيين أول مرة',
        'appointing_authority_id' => 'الجهة المعين بها أول مرة',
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
        'qualification_level_id' => 'المستوى العلمي',
        'specialization_id' => 'التخصص العلمي',
        'university_id' => 'الجامعة المانحة',
        'country_id' => 'الدولة',
        'degree_title' => 'عنوان الدرجة العلمية',
        'qualification_grade_id' => 'التقدير',
        'graduation_date' => 'تاريخ التخرج',
        'award_date' => 'تاريخ المنح / المعادلة',
        'is_highest_qualification' => 'أعلى مؤهل علمي',
        'verification_status' => 'حالة التحقق والمصادقة',
        'document_type_id' => 'نوع الوثيقة',
        'document_title' => 'عنوان الوثيقة',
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
        'statement' => 'منطوق القرار',
        'contract_id' => 'العقد المرتبط',
        'document_id' => 'الوثيقة المرتبطة',
        'document_version_id' => 'معرف الإصدار',
        'version_number' => 'رقم الإصدار',
        '_employee_ids' => 'الكوادر المشمولة',
        'username' => 'اسم الدخول',
        'scope_level' => 'مستوى النطاق الهرمي',
        'scope_unit_id' => 'وحدة النطاق',
        'data_domain' => 'نطاق البيانات',
        'role_code' => 'رمز الدور',
        'role_name' => 'اسم الدور',
        'roles' => 'الأدوار المسندة',
        'new_role_ids' => 'الأدوار الجديدة',
        'permissions_count' => 'عدد الصلاحيات',
        'default_scope_level' => 'مستوى النطاق الافتراضي',
        'direct_allow_count' => 'عدد صلاحيات المنح الاستثنائية',
        'direct_deny_count' => 'عدد صلاحيات المنع الاستثنائية',
        'changed' => 'تم التغيير',
        'source' => 'المصدر',
        'status' => 'الحالة',
        'is_active' => 'الحالة (مفعل)',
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
    public static function clearStatsCache(?string $unitId = null, ?string $staffType = null): void
    {
        Cache::forget('dashboard_core_metrics');
        $version = (int) Cache::get('uas_stats_version', 1);
        Cache::forever('uas_stats_version', $version + 1);
        AuditLogService::invalidateAuditSummaryCache();
        ReferenceCacheService::clearCache(false);
        OperationalAlertService::clearSnapshotCache();

        $actorId = AppUser::current()?->user_id;
        $throttleKey = 'dashboard_metrics'.($unitId ? ':'.$unitId : '');
        RealtimeDispatcher::dispatchThrottled(
            $throttleKey,
            1,
            static fn () => new SidebarTabUpdated(
                tab: 'dashboard',
                actorUserId: $actorId ? (string) $actorId : null,
                unitId: $unitId,
                staffType: $staffType,
                title: 'تحديث إحصائيات الرئيسية',
                summary: 'تم تحديث مؤشرات وإحصائيات لوحة التحكم الرئيسية.',
                actionCode: 'DASHBOARD_REFRESH',
            )
        );
    }
}
