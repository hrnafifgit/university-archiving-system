<?php

namespace App\Models;

use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory;

    protected $table = 'audit_logs';

    protected $primaryKey = 'audit_log_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action_code',
        'action_result',
        'entity_name',
        'entity_id',
        'occurred_at',
        'ip_address',
        'old_values',
        'new_values',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public const ACTION_RESULT_LABELS = [
        'success' => 'ناجحة',
        'failure' => 'فاشلة',
        'denied' => 'مرفوضة',
    ];

    public function actionResultLabel(): string
    {
        return self::ACTION_RESULT_LABELS[$this->action_result ?? 'success'] ?? ($this->action_result ?: 'ناجحة');
    }

    public function actionResultBadgeClass(): string
    {
        return match ($this->action_result ?? 'success') {
            'failure' => 'bg-rose-50 text-rose-700 border-rose-200',
            'denied' => 'bg-amber-50 text-amber-800 border-amber-200',
            default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        };
    }

    public const ACTION_LABELS = [
        // المصادقة والحسابات
        'LOGIN' => 'تسجيل دخول',
        'LOGIN_SUCCESS' => 'تسجيل دخول ناجح',
        'QUICK_ROLE_LOGIN' => 'دخول سريع بالدور',
        'LOGIN_FAILED' => 'محاولة دخول فاشلة',
        'LOGOUT' => 'تسجيل خروج',
        'USER_REGISTER' => 'تسجيل حساب جديد',
        'PASSWORD_CHANGED' => 'تغيير كلمة المرور',
        'CREATE_APP_USER' => 'إنشاء مستخدم جديد',
        'UPDATE_APP_USER' => 'تحديث بيانات مستخدم',
        'TOGGLE_USER_STATUS' => 'تغيير حالة مستخدم',
        'CREATE_APP_ROLE' => 'إنشاء دور وظيفي',
        'UPDATE_APP_ROLE' => 'تعديل دور وظيفي',
        'UPDATE_ROLE_PERMISSIONS' => 'تحديث صلاحيات الدور',
        'UPDATE_USER_DIRECT_PERMISSIONS' => 'تحديث الصلاحيات الاستثنائية',
        'CRITICAL_OWNER_ASSIGNED' => 'تعيين مسؤول النظام الحساس',
        'CRITICAL_OWNER_TRANSFERRED' => 'نقل امتياز مسؤول النظام الحساس',
        'CRITICAL_OWNER_RECOVERED' => 'استعادة تعيين مسؤول النظام الحساس',
        'API_TOKEN_CREATED' => 'إنشاء مفتاح API',
        'API_TOKEN_REVOKED' => 'إلغاء مفتاح API',

        // الأرشيف والوثائق
        'DOCUMENT_UPLOAD' => 'رفع وثيقة جديدة',
        'DOCUMENT_VERSION_UPLOAD' => 'رفع إصدار وثيقة',
        'DOCUMENT_METADATA_UPDATE' => 'تحديث بيانات وثيقة',
        'DOCUMENT_DOWNLOAD' => 'تنزيل وثيقة',
        'DOCUMENT_VERSION_ACTIVATE' => 'اعتماد إصدار وثيقة',
        'DOCUMENT_VERSION_DELETE' => 'حذف إصدار وثيقة',
        'DOCUMENT_DELETE' => 'حذف وثيقة',
        'DOCTYPE_CREATE' => 'إضافة نوع وثيقة',
        'ARCHIVE_INTEGRITY_SCAN' => 'فحص سلامة الأرشيف',

        // الكادر الوظيفي وشؤون الموظفين
        'EMPLOYEE_CREATE' => 'إضافة كادر جديد',
        'EMPLOYEE_UPDATE' => 'تحديث بيانات كادر',
        'EMPLOYEE_ARCHIVE' => 'أرشفة ملف كادر',
        'EMPLOYEE_RESTORE' => 'إعادة تنشيط كادر',
        'EMPLOYEE_EXCEL_IMPORT' => 'استيراد كوادر (Excel)',
        'EMPLOYEE_BULK_TRANSFER' => 'نقل جماعي للكوادر',
        'EMPLOYEE_BULK_STATUS' => 'تحديث حالة جماعي',
        'ACADEMIC_UPDATE' => 'تحديث البيانات الأكاديمية',
        'ACADEMIC_REMOVE' => 'إزالة الصفة الأكاديمية',
        'ADMIN_UPDATE' => 'تحديث البيانات الإدارية',
        'ADMIN_REMOVE' => 'إزالة الصفة الإدارية',
        'HOURLY_UPDATE' => 'تحديث بيانات الساعات',
        'HOURLY_REMOVE' => 'إزالة التعاقد بالساعات',
        'CONTRACT_CREATE' => 'إضافة عقد عمل',
        'CONTRACT_UPDATE' => 'تحديث عقد عمل',
        'CONTRACT_DELETE' => 'حذف عقد عمل',
        'UNIT_ASSIGNMENT_CREATE' => 'تسكين وحدة تنظيمية',
        'UNIT_ASSIGNMENT_UPDATE' => 'تحديث تسكين وحدة',
        'RANK_CREATE' => 'إضافة رتبة علمية',
        'RANK_HISTORY_CREATE' => 'إضافة سجل رتبة علمية',
        'RANK_HISTORY_UPDATE' => 'تحديث رتبة علمية',
        'EMPLOYMENT_ASSIGNMENT_CREATE' => 'إضافة تعيين وظيفي',
        'EMPLOYMENT_ASSIGNMENT_UPDATE' => 'تحديث تعيين وظيفي',
        'PAYROLL_CREATE' => 'إضافة سجل راتب',
        'PAYROLL_UPDATE' => 'تحديث سجل راتب',
        'PAYROLL_DELETE' => 'حذف سجل راتب',
        'QUALIFICATION_CREATE' => 'إضافة مؤهل علمي',
        'QUALIFICATION_UPDATE' => 'تحديث مؤهل علمي',

        // القرارات الإدارية
        'DECISION_CREATE' => 'إصدار قرار إداري',
        'DECISION_UPDATE' => 'تعديل قرار إداري',
        'DECISION_DELETE' => 'حذف قرار إداري',

        // طلبات التعديل والاعتماد
        'SUBMIT_CHANGE_REQUEST' => 'تقديم طلب تعديل',
        'CHANGE_REQUEST_APPROVAL' => 'مراجعة/اعتماد طلب تعديل',
        'APPLY_CHANGE_REQUEST' => 'تطبيق طلب معتمد',

        // الثوابت والبيانات المرجعية
        'COUNTRY_CREATE' => 'إضافة دولة جديدة',
        'UNIVERSITY_CREATE' => 'إضافة جامعة مانحة',

        // النسخ الاحتياطي وصيانة النظام
        'SYSTEM_BACKUP_CREATE' => 'إنشاء نسخة احتياطية',
        'SYSTEM_BACKUP_VERIFY' => 'فحص نسخة احتياطية',
        'SYSTEM_BACKUP_DELETE' => 'حذف نسخة احتياطية',
        'SYSTEM_MAINTENANCE_RUN' => 'تشغيل صيانة النظام',

        // العمليات العامة في قاعدة البيانات
        'DB_INSERT' => 'إضافة سجل جديد',
        'DB_UPDATE' => 'تحديث بيانات',
        'DB_DELETE' => 'حذف سجل',
    ];

    public const ENTITY_LABELS = [
        'employees' => 'ملفات الكادر الوظيفي',
        'academic_staff' => 'الكادر الأكاديمي',
        'administrative_staff' => 'الكادر الإداري',
        'hourly_contractors' => 'المتعاقدون بالساعة',
        'contractor_contracts' => 'عقود المتعاقدين',
        'employment_records' => 'السجلات والتعيينات الوظيفية',
        'employee_organizational_units' => 'تسكين الوحدات التنظيمية',
        'employee_unit_assignments' => 'تسكين الوحدات التنظيمية',
        'organizational_units' => 'الهيكل والوحدات التنظيمية',
        'payroll_records' => 'سجلات الرواتب',
        'payroll_statuses' => 'حالات الرواتب',
        'qualifications' => 'المؤهلات العلمية',
        'employee_qualifications' => 'المؤهلات العلمية',
        'academic_ranks' => 'الرتب العلمية',
        'academic_rank_histories' => 'سجلات التدرج الأكاديمي',
        'administrative_grade_histories' => 'سجلات التدرج الإداري',
        'job_positions' => 'المواقف الوظيفية',
        'job_titles' => 'المسميات الوظيفية',
        'job_grades' => 'الدرجات الوظيفية',
        'specializations' => 'التخصصات العلمية',
        'universities' => 'الجامعات المانحة',
        'countries' => 'الدول',
        'documents' => 'وثائق الأرشيف',
        'document_versions' => 'إصدارات الوثائق',
        'document_types' => 'أنواع الوثائق',
        'employee_decisions' => 'القرارات الإدارية',
        'employee_decision_members' => 'المشمولون بالقرارات',
        'decision_types' => 'أنواع القرارات',
        'change_requests' => 'طلبات التعديل والاعتماد',
        'change_request_approvals' => 'اعتمادات الطلبات',
        'app_users' => 'حسابات المستخدمين',
        'app_roles' => 'الأدوار الوظيفية',
        'role_permissions' => 'صلاحيات الأدوار',
        'user_permissions' => 'الصلاحيات الاستثنائية',
        'system_critical_owners' => 'امتياز مسؤول النظام الحساس',
        'api_tokens' => 'مفاتيح الربط والـ API',
        'system' => 'النظام العام',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }

    /**
     * ترجمة رمز العملية إلى وصف عربي واضح للمستخدم.
     */
    public static function formatActionLabel(?string $actionCode): string
    {
        if (! $actionCode) {
            return 'عملية نظامية';
        }

        $code = strtoupper($actionCode);

        if (isset(self::ACTION_LABELS[$code])) {
            return self::ACTION_LABELS[$code];
        }

        return match (true) {
            str_contains($code, 'CREATE'),
            str_contains($code, 'INSERT'),
            str_contains($code, 'STORE'),
            str_contains($code, 'UPLOAD') => 'إضافة سجل ('.$actionCode.')',

            str_contains($code, 'UPDATE'),
            str_contains($code, 'EDIT') => 'تحديث بيانات ('.$actionCode.')',

            str_contains($code, 'DELETE'),
            str_contains($code, 'DESTROY'),
            str_contains($code, 'REMOVE'),
            str_contains($code, 'REVOKE') => 'حذف / إلغاء ('.$actionCode.')',

            str_contains($code, 'APPROVE') => 'اعتماد ('.$actionCode.')',
            str_contains($code, 'REJECT') => 'رفض ('.$actionCode.')',
            str_contains($code, 'LOGIN') => 'تسجيل دخول ('.$actionCode.')',
            str_contains($code, 'LOGOUT') => 'تسجيل خروج ('.$actionCode.')',

            default => $actionCode,
        };
    }

    /**
     * ترجمة اسم الكيان أو جدول قاعدة البيانات إلى مسمى عربي واضح.
     */
    public static function formatEntityLabel(?string $entityName): string
    {
        if (! $entityName) {
            return '—';
        }

        $entity = strtolower(trim($entityName));

        if (isset(self::ENTITY_LABELS[$entity])) {
            return self::ENTITY_LABELS[$entity];
        }

        return ucwords(str_replace('_', ' ', $entity));
    }

    /**
     * ترجمة رمز العملية إلى وصف عربي واضح للمستخدم (دالة عامة ثابتة).
     */
    public static function actionLabelFor(?string $actionCode): string
    {
        return self::formatActionLabel($actionCode);
    }

    /**
     * ترجمة اسم الكيان أو جدول قاعدة البيانات إلى مسمى عربي واضح.
     */
    public static function entityLabelFor(?string $entityName): string
    {
        return self::formatEntityLabel($entityName);
    }

    /**
     * ترجمة رمز العملية لهذا السجل.
     */
    public function actionLabel(): string
    {
        return self::formatActionLabel($this->action_code);
    }

    /**
     * ترجمة اسم الكيان لهذا السجل.
     */
    public function entityLabel(): string
    {
        return self::formatEntityLabel($this->entity_name);
    }

    /**
     * تنسيق نص نوع العملية في سجل التدقيق (بدون خلفية).
     */
    public function actionBadgeClass(): string
    {
        $action = strtoupper((string) $this->action_code);

        return match (true) {
            str_contains($action, 'CREATE'),
            str_contains($action, 'INSERT'),
            str_contains($action, 'STORE'),
            str_contains($action, 'UPLOAD'),
            str_contains($action, 'APPROVE') => 'text-primary',

            str_contains($action, 'DELETE'),
            str_contains($action, 'DESTROY'),
            str_contains($action, 'REVOKE'),
            str_contains($action, 'REJECT'),
            str_contains($action, 'FAILED') => 'text-rose-700',

            default => 'text-slate-700',
        };
    }

    /**
     * تنقيح وحجب الحقول الحساسة في الحمولات المحملة داخل النموذج في الذاكرة قبل العرض.
     */
    public function redactPayloads(): self
    {
        $this->old_values = $this->redactedPayloadAttribute($this->old_values);
        $this->new_values = $this->redactedPayloadAttribute($this->new_values);

        return $this;
    }

    /**
     * حمولة البيانات المعدلة لاستعراضها في نافذة المقارنة بعد تنقيح البيانات الحساسة.
     *
     * @return array<string, mixed>
     */
    public function payloadMeta(): array
    {
        return [
            'id' => $this->audit_log_id,
            'action' => $this->action_code,
            'actionLabel' => $this->actionLabel(),
            'entity' => $this->entity_name,
            'entityLabel' => $this->entityLabel(),
            'entityId' => $this->entity_id,
            'ip' => $this->ip_address ?: '127.0.0.1',
            'occurredAt' => $this->occurred_at ? $this->occurred_at->format('Y-m-d H:i:s') : '—',
            'old' => $this->redactedPayloadAttribute($this->old_values),
            'new' => $this->redactedPayloadAttribute($this->new_values),
        ];
    }

    /**
     * تحويل سجل التدقيق إلى مصفوفة مع فرض تنقيح الحمولات الحساسة.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = parent::toArray();
        $data['old_values'] = $this->redactedPayloadAttribute($this->old_values);
        $data['new_values'] = $this->redactedPayloadAttribute($this->new_values);

        return $data;
    }

    /**
     * استخراج حمولة قيم التدقيق بعد تمريرها عبر خدمة التنقيح الأمني.
     *
     * @return array<int|string, mixed>|null
     */
    private function redactedPayloadAttribute(mixed $value): ?array
    {
        return AuditLogService::redactSensitiveData(is_array($value) ? $value : null);
    }
}
