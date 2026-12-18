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
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class AuditLogService
{
    public const AUDIT_STATS_VERSION_CACHE_KEY = 'uas_audit_stats_version';

    public const SUMMARY_STATS_CACHE_KEY = 'audit_logs_summary_stats';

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
        'active_session_id',
        'remember_token',
        'token',
        'two_factor_secret',
        'token_hash',
        'raw_token',
        'plain_api_token',
        'api_token',
        'access_token',
        'refresh_token',
        'secret',
        'app_key',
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

            $record = AuditLog::create([
                'user_id' => $userId,
                'action_code' => strtoupper($actionCode),
                'entity_name' => strtolower($entityName),
                'entity_id' => $entityId,
                'occurred_at' => now(),
                'ip_address' => Request::ip() ?? '127.0.0.1',
                'old_values' => self::redactSensitiveData($oldValues),
                'new_values' => self::redactSensitiveData($newValues),
            ]);

            self::invalidateAuditSummaryCache();

            RealtimeDispatcher::dispatchThrottled(
                'audit_log',
                1,
                static fn () => new SidebarTabUpdated(
                    tab: 'audit_logs',
                    actorUserId: $userId ? (string) $userId : null,
                    title: 'حركة جديدة في سجل التدقيق',
                    summary: "تم تسجيل عملية ({$actionCode}) على {$entityName}.",
                    actionCode: $actionCode,
                )
            );

            return $record;
        } catch (\Exception $e) {
            // سجل التدقيق لا ينبغي أن يعطل العملية الرئيسية في حال حدوث استثناء عابر
            Log::warning('فشل تسجيل حركة التدقيق: '.$e->getMessage());

            return null;
        }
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
