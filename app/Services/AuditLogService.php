<?php

namespace App\Services;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class AuditLogService
{
    public const AUDIT_STATS_VERSION_CACHE_KEY = 'uas_audit_stats_version';

    public const SUMMARY_STATS_CACHE_KEY = 'audit_logs_summary_stats';

    /**
     * آخر عملية مسجّلة خلال الطلب الحالي لإثراء إشعارات التحديث بوصف عربي واضح.
     *
     * @var array{action_code: string, summary: string, entity_name: string}|null
     */
    private static ?array $lastActionMeta = null;

    /**
     * @return array{action_code: string, summary: string, entity_name: string}|null
     */
    public static function lastActionMeta(): ?array
    {
        return self::$lastActionMeta;
    }

    /**
     * تحويل رمز العملية واسم الكيان وقيمه إلى رسالة عربية مختصرة ومفيدة للمستخدم.
     */
    public static function describeAction(string $actionCode, string $entityName, ?array $newValues = null, ?array $oldValues = null): string
    {
        $action = strtoupper(trim($actionCode));
        $vals = array_merge($oldValues ?? [], $newValues ?? []);

        $extractLabel = static function (array $data): string {
            $keys = [
                'full_name_ar', 'employee_name', 'unit_name_ar', 'decision_number',
                'document_title', 'original_file_name', 'role_name', 'username',
                'type_name_ar', 'rank_name_ar', 'grade_name_ar', 'title_name_ar',
                'position_name_ar', 'status_name_ar', 'university_name_ar',
                'specialization_name_ar', 'country_name_ar', 'level_name_ar', 'name_ar',
                'contract_number', 'backup_name', 'file_name',
            ];
            foreach ($keys as $k) {
                if (! empty($data[$k]) && is_scalar($data[$k])) {
                    $v = trim((string) $data[$k]);
                    if ($v !== '') {
                        return mb_substr($v, 0, 80);
                    }
                }
            }

            return '';
        };

        $label = $extractLabel($newValues ?? []) ?: $extractLabel($vals);
        $suffix = $label !== '' ? " ({$label})" : '';

        $map = [
            'EMPLOYEE_CREATE' => 'تم إضافة كادر جديد',
            'EMPLOYEE_UPDATE' => 'تم تعديل بيانات كادر',
            'EMPLOYEE_ARCHIVE' => 'تم أرشفة ملف كادر',
            'EMPLOYEE_RESTORE' => 'تم استعادة ملف كادر',
            'EMPLOYEE_BULK_STATUS' => 'تم تحديث حالة مجموعة من الكوادر',
            'EMPLOYEE_EXCEL_IMPORT' => 'تم استيراد بيانات كوادر من Excel',
            'EMPLOYEE_ARCHIVE_ZIP_DOWNLOAD' => 'تم تنزيل أرشيف كادر مضغوط (ZIP)',
            'UNIT_ASSIGNMENT_CREATE' => 'تم تسجيل تنقل/إسناد وحدة لكادر',
            'UNIT_ASSIGNMENT_UPDATE' => 'تم تعديل إسناد وحدة لكادر',
            'EMPLOYMENT_ASSIGNMENT_CREATE' => 'تم إضافة سجل وظيفي لكادر',
            'EMPLOYMENT_ASSIGNMENT_UPDATE' => 'تم تعديل سجل وظيفي لكادر',
            'RANK_HISTORY_CREATE' => 'تم إضافة رتبة علمية لكادر',
            'RANK_HISTORY_UPDATE' => 'تم تعديل رتبة علمية لكادر',
            'QUALIFICATION_CREATE' => 'تم إضافة مؤهل علمي لكادر',
            'QUALIFICATION_UPDATE' => 'تم تعديل مؤهل علمي لكادر',
            'QUALIFICATION_DELETE' => 'تم حذف مؤهل علمي',
            'CONTRACT_CREATE' => 'تم إضافة عقد متعاقد',
            'CONTRACT_UPDATE' => 'تم تعديل عقد متعاقد',
            'DECISION_CREATE' => 'تم إصدار قرار إداري',
            'DECISION_UPDATE' => 'تم تعديل قرار إداري',
            'DECISION_STATUS_TOGGLE' => 'تم تغيير حالة قرار إداري',
            'DOCUMENT_UPLOAD' => 'تم رفع وثيقة جديدة للأرشيف',
            'DOCUMENT_METADATA_UPDATE' => 'تم تعديل بيانات وثيقة مؤرشفة',
            'DOCUMENT_VERSION_ACTIVATE' => 'تم اعتماد إصدار جديد لوثيقة',
            'DOCUMENT_VERSION_DELETE' => 'تم حذف إصدار وثيقة',
            'DOCUMENT_DELETE' => 'تم حذف وثيقة من الأرشيف',
            'DOCUMENT_DOWNLOAD' => 'تم تنزيل وثيقة من الأرشيف',
            'UNIT_CREATE' => 'تم إضافة وحدة تنظيمية',
            'UNIT_UPDATE' => 'تم تعديل وحدة تنظيمية',
            'UNIT_TYPE_CREATE' => 'تم إضافة نوع وحدة تنظيمية',
            'RANK_CREATE' => 'تم إضافة رتبة علمية مرجعية',
            'GRADE_CREATE' => 'تم إضافة درجة وظيفية مرجعية',
            'JOBTITLE_CREATE' => 'تم إضافة مسمى وظيفي مرجعي',
            'POSITION_CREATE' => 'تم إضافة موقف وظيفي مرجعي',
            'STATUS_CREATE' => 'تم إضافة حالة توظيف مرجعية',
            'DECISIONTYPE_CREATE' => 'تم إضافة نوع قرار إداري',
            'QUALLEVEL_CREATE' => 'تم إضافة مستوى مؤهل علمي',
            'SPEC_CREATE' => 'تم إضافة تخصص علمي',
            'UNIVERSITY_CREATE' => 'تم إضافة جامعة',
            'COUNTRY_CREATE' => 'تم إضافة دولة',
            'APPOINTING_AUTHORITY_CREATE' => 'تم إضافة جهة تعيين',
            'QUICK_ADD_UNIT' => 'تم إضافة وحدة تنظيمية (سريع)',
            'QUICK_ADD_RANK' => 'تم إضافة رتبة علمية (سريع)',
            'QUICK_ADD_GRADE' => 'تم إضافة درجة وظيفية (سريع)',
            'QUICK_ADD_JOBTITLE' => 'تم إضافة مسمى وظيفي (سريع)',
            'QUICK_ADD_POSITION' => 'تم إضافة موقف وظيفي (سريع)',
            'QUICK_ADD_STATUS' => 'تم إضافة حالة توظيف (سريع)',
            'QUICK_ADD_DECISION_TYPE' => 'تم إضافة نوع قرار (سريع)',
            'QUICK_ADD_QUALLEVEL' => 'تم إضافة مستوى مؤهل (سريع)',
            'QUICK_ADD_SPEC' => 'تم إضافة تخصص علمي (سريع)',
            'QUICK_ADD_UNIV' => 'تم إضافة جامعة (سريع)',
            'QUICK_ADD_APPOINTING_AUTHORITY' => 'تم إضافة جهة تعيين (سريع)',
            'SUBMIT_CHANGE_REQUEST' => 'تم إرسال طلب اعتماد وتعديل',
            'RESUBMIT_CHANGE_REQUEST' => 'تم إعادة إرسال طلب تعديل',
            'CHANGE_REQUEST_APPROVAL' => 'تم البت في طلب اعتماد',
            'APPLY_CHANGE_REQUEST' => 'تم تطبيق طلب تعديل معتمد',
            'CREATE_APP_USER' => 'تم إنشاء حساب مستخدم',
            'UPDATE_APP_USER' => 'تم تعديل حساب مستخدم',
            'DISABLE_APP_USER' => 'تم تعطيل حساب مستخدم',
            'TOGGLE_USER_STATUS' => 'تم تغيير حالة حساب مستخدم',
            'LOCK_APP_USER' => 'تم قفل حساب مستخدم',
            'UNLOCK_APP_USER' => 'تم فك قفل حساب مستخدم',
            'USER_REGISTER' => 'تم تسجيل مستخدم جديد',
            'PASSWORD_CHANGED' => 'تم تغيير كلمة المرور',
            'FORCE_PASSWORD_CHANGE' => 'تم فرض تغيير كلمة المرور',
            'UPDATE_USER_DIRECT_PERMISSIONS' => 'تم تعديل الصلاحيات المباشرة لمستخدم',
            'CREATE_APP_ROLE' => 'تم إضافة دور جديد',
            'UPDATE_APP_ROLE' => 'تم تعديل بيانات دور',
            'DELETE_APP_ROLE' => 'تم حذف دور وظيفي',
            'TOGGLE_APP_ROLE_STATUS' => 'تم تغيير حالة دور',
            'UPDATE_ROLE_PERMISSIONS' => 'تم تحديث صلاحيات دور',
            'SYSTEM_BACKUP_CREATE' => 'تم إنشاء نسخة احتياطية جديدة',
            'SYSTEM_BACKUP_DELETE' => 'تم حذف نسخة احتياطية',
            'SYSTEM_BACKUP_VERIFY' => 'تم التحقق من سلامة النسخة الاحتياطية',
            'SYSTEM_MAINTENANCE_RUN' => 'تم تنفيذ عملية صيانة للنظام',
            'ARCHIVE_INTEGRITY_SCAN' => 'تم فحص سلامة الأرشيف',
            'FAILED_JOB_RETRY' => 'تم إعادة تشغيل مهمة فاشلة',
            'FAILED_JOBS_FLUSH' => 'تم مسح المهام الفاشلة',
        ];

        $phrase = $map[$action] ?? "تم تنفيذ عملية ({$action})";

        return $phrase.$suffix.'.';
    }

    /**
     * مفاتيح الأسرار وبيانات التحقق الحساسة التي تُحجب بالكامل في سجلات التدقيق.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'password_hash',
        'current_password',
        'password_confirmation',
        'new_password',
        'db_password',
        'passphrase',
        'recovery_key',
        'signature',
        'x_ai_signature',
        'x_ai_internal_secret',
        'sso_secret',
        'active_session_id',
        'session_token',
        'approval_token',
        'remember_token',
        'token',
        'token_hash',
        'raw_token',
        'plain_api_token',
        'api_token',
        'access_token',
        'refresh_token',
        'authorization',
        'cookie',
        'set_cookie',
        'otp',
        'secret',
        'app_key',
        'previous_keys',
        'app_secret',
        'client_secret',
    ];

    /**
     * مفاتيح البصمات العمياء للمعرّفات الحساسة.
     *
     * @var list<string>
     */
    private const HASHED_KEYS = [
        'national_id_hash',
        'phone_number_hash',
    ];

    /**
     * مفاتيح المعرّفات الشخصية القابلة للإخفاء الجزئي أو الحجب.
     *
     * @var list<string>
     */
    private const MASKED_IDENTIFIER_KEYS = [
        'national_id',
        'phone_number',
    ];

    /**
     * تسجيل حركة تدقيق في سجل الرقابة الرقمي audit_logs
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public static function log(
        string $actionCode,
        string $entityName,
        ?string $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        string $actionResult = 'success',
        ?string $explicitUserId = null
    ): ?AuditLog {
        try {
            $userId = $explicitUserId ?? Session::get('logged_user_id') ?? AppUser::current()?->user_id;

            // التحقق من صحة وجود معرف المستخدم في جدول app_users لمنع كسر القيد المرجعي في PostgreSQL
            if ($userId) {
                if (! Str::isUuid($userId) || ! DB::table('app_users')->where('user_id', $userId)->exists()) {
                    $userId = null;
                }
            }

            // التحقق من صلاحية UUID لمعرف الكيان
            if ($entityId && ! Str::isUuid($entityId)) {
                $entityId = null;
            }

            $normalizedResult = strtolower(trim($actionResult));
            if (! in_array($normalizedResult, ['success', 'failure', 'denied'], true)) {
                $normalizedResult = 'success';
            }

            $recordData = [
                'user_id' => $userId,
                'action_code' => strtoupper($actionCode),
                'entity_name' => strtolower($entityName),
                'entity_id' => $entityId,
                'occurred_at' => now(),
                'ip_address' => Request::ip() ?? '127.0.0.1',
                'old_values' => self::redactSensitiveData($oldValues),
                'new_values' => self::redactSensitiveData($newValues),
            ];
            if (self::hasActionResultColumn()) {
                $recordData['action_result'] = $normalizedResult;
            }
            $record = AuditLog::create($recordData);

            self::invalidateAuditSummaryCache();

            $humanSummary = self::describeAction($actionCode, $entityName, $newValues, $oldValues);
            self::$lastActionMeta = [
                'action_code' => $actionCode,
                'summary' => $humanSummary,
                'entity_name' => $entityName,
            ];

            RealtimeDispatcher::dispatchThrottled(
                'audit_log',
                1,
                static fn () => new SidebarTabUpdated(
                    tab: 'audit_logs',
                    actorUserId: $userId ? (string) $userId : null,
                    title: 'حركة جديدة في سجل التدقيق',
                    summary: $humanSummary,
                    actionCode: $actionCode,
                )
            );

            return $record;
        } catch (\Throwable $e) {
            $normalizedAction = strtoupper(trim($actionCode));
            $normalizedEntity = strtolower(trim($entityName));
            $context = [
                'action_code' => $normalizedAction,
                'entity_name' => $normalizedEntity,
                'entity_id' => $entityId,
                'user_id' => $userId ?? ($explicitUserId ?? Session::get('logged_user_id')),
                'action_result' => $actionResult,
                'ip_address' => Request::ip(),
                'old_values' => self::redactSensitiveData($oldValues),
                'new_values' => self::redactSensitiveData($newValues),
                'exception' => $e,
            ];
            Log::error('فشل تسجيل حركة التدقيق.', $context);

            if (self::isCriticalSecurityAction($normalizedAction, $normalizedEntity)) {
                throw $e;
            }

            return null;
        }
    }

    private static ?bool $cachedHasActionResultColumn = null;

    private static function hasActionResultColumn(): bool
    {
        if (self::$cachedHasActionResultColumn === null) {
            try {
                self::$cachedHasActionResultColumn = Schema::hasColumn('audit_logs', 'action_result');
            } catch (\Throwable) {
                self::$cachedHasActionResultColumn = false;
            }
        }

        return self::$cachedHasActionResultColumn;
    }

    private static function isCriticalSecurityAction(string $actionCode, string $entityName): bool
    {
        return in_array($actionCode, [
            'LOGIN',
            'LOGIN_SUCCESS',
            'LOGIN_FAILED',
            'QUICK_ROLE_LOGIN',
            'LOGOUT',
            'SESSION_REPLACED',
            'PASSWORD_CHANGED',
            'PASSWORD_CHANGE_FAILED',
            'FORCE_PASSWORD_CHANGE',
            'CREATE_APP_USER',
            'DISABLE_APP_USER',
            'LOCK_APP_USER',
            'UNLOCK_APP_USER',
            'PROMOTE_SUPER_ADMIN',
            'DEMOTE_SUPER_ADMIN',
            'UPDATE_ROLE_PERMISSIONS',
            'UPDATE_USER_DIRECT_PERMISSIONS',
            'CREATE_APP_ROLE',
            'UPDATE_APP_ROLE',
            'DELETE_APP_ROLE',
            'DOCUMENT_DOWNLOAD',
            'EMPLOYEE_ARCHIVE_ZIP_DOWNLOAD',
            'REPORT_EXPORT',
            'SYSTEM_BACKUP_DOWNLOAD',
            'SYSTEM_BACKUP_RESTORE',
            'SYSTEM_RECOVERY_KEY_EXPORT',
        ], true) || in_array($entityName, ['user_permissions', 'role_permissions'], true);
    }

    /**
     * إبطال ذاكرة التخزين المؤقت لإحصائيات سجل التدقيق بشكل معزول عن بقية وحدات لوحة التحكم.
     */
    public static function invalidateAuditSummaryCache(): void
    {
        try {
            Cache::forget(self::SUMMARY_STATS_CACHE_KEY);
            Cache::forget('audit_logs_distinct_action_codes');
            Cache::forget('audit_logs_distinct_entity_names');

            $version = (int) Cache::get(self::AUDIT_STATS_VERSION_CACHE_KEY, 1);
            Cache::forever(self::AUDIT_STATS_VERSION_CACHE_KEY, $version + 1);
        } catch (\Throwable) {
            // تجاهل أي عطل عابر في الكاش حتى لا تتعطل العملية الأساسية
        }
    }

    public static function hasRollupTables(): bool
    {
        return false;
    }

    /**
     * قراءة ملخص إحصائيات سجل التدقيق الإجمالية.
     *
     * @return array{total: int, today: int, login_ok: int, login_failed: int, mutations: int, critical: int}
     */
    public static function getGlobalSummaryStats(): array
    {
        $todayStart = now()->startOfDay();
        $summary = DB::table('audit_logs')
            ->selectRaw("
                COUNT(*) as total_logs,
                SUM(CASE WHEN occurred_at >= ? THEN 1 ELSE 0 END) as today_logs,
                SUM(CASE WHEN UPPER(action_code) IN ('LOGIN', 'LOGIN_SUCCESS', 'QUICK_ROLE_LOGIN') THEN 1 ELSE 0 END) as login_ok,
                SUM(CASE WHEN UPPER(action_code) = 'LOGIN_FAILED' THEN 1 ELSE 0 END) as login_failed,
                SUM(CASE WHEN UPPER(action_code) LIKE '%CREATE%' OR UPPER(action_code) LIKE '%INSERT%' OR UPPER(action_code) LIKE '%STORE%' OR UPPER(action_code) LIKE '%UPDATE%' OR UPPER(action_code) LIKE '%UPLOAD%' OR UPPER(action_code) LIKE '%APPROVE%' THEN 1 ELSE 0 END) as mutation_logs,
                SUM(CASE WHEN UPPER(action_code) LIKE '%DELETE%' OR UPPER(action_code) LIKE '%DESTROY%' OR UPPER(action_code) LIKE '%REVOKE%' OR UPPER(action_code) LIKE '%REJECT%' OR UPPER(action_code) LIKE '%FAILED%' THEN 1 ELSE 0 END) as critical_logs
            ", [$todayStart])
            ->first();

        return [
            'total' => (int) ($summary->total_logs ?? 0),
            'today' => (int) ($summary->today_logs ?? 0),
            'login_ok' => (int) ($summary->login_ok ?? 0),
            'login_failed' => (int) ($summary->login_failed ?? 0),
            'mutations' => (int) ($summary->mutation_logs ?? 0),
            'critical' => (int) ($summary->critical_logs ?? 0),
        ];
    }

    /**
     * @return Collection<int, object>
     */
    public static function getGlobalDimensionCounts(string $dimensionType, int $limit = 8): Collection
    {
        $column = $dimensionType === 'entity' ? 'entity_name' : 'action_code';

        return DB::table('audit_logs')
            ->whereNotNull($column)
            ->select("{$column} as name", DB::raw('COUNT(*) as total'))
            ->groupBy($column)
            ->orderByDesc('total')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Collection<int, object>
     */
    public static function getGlobalDailyActivity(int $days = 7): Collection
    {
        $startDate = now()->subDays(max(0, $days - 1))->startOfDay();
        $dateExpr = DB::getDriverName() === 'pgsql' ? 'DATE(occurred_at)' : 'DATE(occurred_at)';

        return DB::table('audit_logs')
            ->where('occurred_at', '>=', $startDate)
            ->selectRaw("{$dateExpr} as name, COUNT(*) as total")
            ->groupByRaw($dateExpr)
            ->orderByRaw("{$dateExpr}")
            ->get()
            ->map(static fn (object $row): object => (object) [
                'name' => (string) $row->name,
                'total' => (int) $row->total,
            ]);
    }

    /**
     * @return Collection<int, object>
     */
    public static function getGlobalTopActors(int $limit = 6): Collection
    {
        return DB::table('audit_logs as a')
            ->join('app_users as u', 'a.user_id', '=', 'u.user_id')
            ->whereNotNull('u.username')
            ->select('u.username as name', DB::raw('COUNT(*) as total'))
            ->groupBy('u.user_id', 'u.username')
            ->orderByDesc('total')
            ->limit($limit)
            ->get();
    }

    /**
     * @return list<string>
     */
    public static function getDistinctDimensionKeys(string $dimensionType): array
    {
        $column = $dimensionType === 'entity' ? 'entity_name' : 'action_code';

        return DB::table('audit_logs')
            ->whereNotNull($column)
            ->select($column)
            ->distinct()
            ->pluck($column)
            ->all();
    }

    /**
     * تنقيح وحجب الحقول السرية والشخصية الحساسة بشكل متكرر على كافة المستويات قبل التخزين أو العرض.
     *
     * @param  array<int|string, mixed>|null  $payload
     * @return array<int|string, mixed>|null
     */
    public static function redactSensitiveData(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $sanitized = [];
        foreach ($payload as $key => $value) {
            $normalizedKey = self::normalizeKey((string) $key);

            if (in_array($normalizedKey, self::REDACTED_KEYS, true)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (in_array($normalizedKey, self::HASHED_KEYS, true)) {
                $sanitized[$key] = '[HASHED]';

                continue;
            }

            if (in_array($normalizedKey, self::MASKED_IDENTIFIER_KEYS, true)) {
                $sanitized[$key] = self::redactIdentifierValue($value);

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::redactSensitiveData($value);

                continue;
            }

            if (is_object($value)) {
                $sanitized[$key] = self::redactSensitiveData((array) $value);

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    /**
     * توحيد صيغة اسم الحقل (snake_case / camelCase / kebab-case) للمطابقة الأمنية.
     */
    private static function normalizeKey(string $key): string
    {
        $trimmed = trim($key);
        if ($trimmed === '') {
            return '';
        }

        $snake = (string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $trimmed);
        $snake = str_replace(['-', ' '], '_', $snake);

        return strtolower($snake);
    }

    /**
     * حجب أو إخفاء قيمة المعرّف الشخصي مع الحفاظ على القيم المحجوبة مسبقاً.
     */
    private static function redactIdentifierValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value) || is_object($value)) {
            return empty((array) $value) ? null : '[REDACTED]';
        }

        if (! is_scalar($value)) {
            return '[REDACTED]';
        }

        $stringValue = trim((string) $value);
        if ($stringValue === '') {
            return null;
        }

        if ($stringValue === '[REDACTED]' || $stringValue === '[HASHED]') {
            return $stringValue;
        }

        return EncryptionAtRestService::maskIdentifier($stringValue);
    }
}
