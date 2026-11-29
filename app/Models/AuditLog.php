<?php

namespace App\Models;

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'user_id', 'user_id');
    }

    /**
     * ترجمة رمز العملية إلى وصف عربي واضح للمستخدم.
     */
    public function actionLabel(): string
    {
        $action = strtoupper((string) $this->action_code);

        $map = [
            'DB_INSERT' => 'إضافة سجل جديد',
            'DB_UPDATE' => 'تحديث بيانات',
            'DB_DELETE' => 'حذف سجل',
            'LOGIN' => 'تسجيل دخول',
            'LOGIN_SUCCESS' => 'تسجيل دخول',
            'QUICK_ROLE_LOGIN' => 'دخول سريع بالدور',
            'LOGIN_FAILED' => 'محاولة دخول فاشلة',
            'LOGOUT' => 'تسجيل خروج',
            'USER_REGISTER' => 'تسجيل حساب جديد',
            'PASSWORD_CHANGED' => 'تغيير كلمة المرور',
            'API_TOKEN_CREATED' => 'إنشاء مفتاح API',
            'API_TOKEN_REVOKED' => 'إلغاء مفتاح API',
            'DOCUMENT_UPLOAD' => 'رفع وثيقة جديدة',
            'DOCUMENT_VERSION_UPLOAD' => 'رفع إصدار وثيقة',
            'DOCUMENT_METADATA_UPDATE' => 'تحديث بيانات وثيقة',
            'DOCUMENT_DOWNLOAD' => 'تنزيل وثيقة',
            'DOCUMENT_VERSION_ACTIVATE' => 'اعتماد إصدار وثيقة',
            'DOCUMENT_VERSION_DELETE' => 'حذف إصدار وثيقة',
            'DOCUMENT_DELETE' => 'حذف وثيقة',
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
            'RANK_HISTORY_CREATE' => 'إضافة ترقية/رتبة علمية',
            'RANK_HISTORY_UPDATE' => 'تحديث رتبة علمية',
            'EMPLOYMENT_ASSIGNMENT_CREATE' => 'إضافة تعيين وظيفي',
            'EMPLOYMENT_ASSIGNMENT_UPDATE' => 'تحديث تعيين وظيفي',
            'PAYROLL_CREATE' => 'إضافة سجل راتب',
            'PAYROLL_UPDATE' => 'تحديث سجل راتب',
            'PAYROLL_DELETE' => 'حذف سجل راتب',
            'QUALIFICATION_CREATE' => 'إضافة مؤهل علمي',
            'QUALIFICATION_UPDATE' => 'تحديث مؤهل علمي',
            'DECISION_CREATE' => 'إصدار قرار إداري',
            'DECISION_UPDATE' => 'تعديل قرار إداري',
            'DECISION_DELETE' => 'حذف قرار إداري',
            'SUBMIT_CHANGE_REQUEST' => 'تقديم طلب تعديل',
            'CHANGE_REQUEST_APPROVAL' => 'مراجعة/اعتماد طلب',
            'APPLY_CHANGE_REQUEST' => 'تطبيق طلب معتمد',
            'SYSTEM_BACKUP_CREATE' => 'إنشاء نسخة احتياطية',
            'SYSTEM_BACKUP_VERIFY' => 'فحص نسخة احتياطية',
            'SYSTEM_BACKUP_DELETE' => 'حذف نسخة احتياطية',
            'ARCHIVE_INTEGRITY_SCAN' => 'فحص سلامة الأرشيف',
        ];

        if (isset($map[$action])) {
            return $map[$action];
        }

        return match (true) {
            str_contains($action, 'CREATE'),
            str_contains($action, 'INSERT'),
            str_contains($action, 'STORE'),
            str_contains($action, 'UPLOAD') => 'إضافة سجل',

            str_contains($action, 'UPDATE'),
            str_contains($action, 'EDIT') => 'تحديث بيانات',

            str_contains($action, 'DELETE'),
            str_contains($action, 'DESTROY'),
            str_contains($action, 'REMOVE'),
            str_contains($action, 'REVOKE') => 'حذف / إلغاء',

            str_contains($action, 'APPROVE') => 'اعتماد',
            str_contains($action, 'REJECT') => 'رفض',
            str_contains($action, 'LOGIN') => 'تسجيل دخول',
            str_contains($action, 'LOGOUT') => 'تسجيل خروج',

            default => $this->action_code ?: 'عملية نظامية',
        };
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
     * حمولة البيانات المعدلة لاستعراضها في نافذة المقارنة.
     *
     * @return array<string, mixed>
     */
    public function payloadMeta(): array
    {
        return [
            'id' => $this->audit_log_id,
            'action' => $this->action_code,
            'entity' => $this->entity_name,
            'entityId' => $this->entity_id,
            'ip' => $this->ip_address ?: '127.0.0.1',
            'occurredAt' => $this->occurred_at ? $this->occurred_at->format('Y-m-d H:i:s') : '—',
            'old' => $this->old_values,
            'new' => $this->new_values,
        ];
    }
}
