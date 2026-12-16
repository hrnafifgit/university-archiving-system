<?php

namespace App\Services;

use App\Events\Realtime\AuditLogRecorded;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class AuditLogService
{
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
                'action_result' => $normalizedResult,
                'entity_name' => strtolower($entityName),
                'entity_id' => $entityId,
                'occurred_at' => now(),
                'ip_address' => Request::ip() ?? '127.0.0.1',
                'old_values' => self::redactSensitiveData($oldValues),
                'new_values' => self::redactSensitiveData($newValues),
            ]);

            Cache::forget('audit_logs_summary_stats');

            RealtimeDispatcher::dispatchThrottled(
                'audit_log',
                1,
                static fn () => new AuditLogRecorded(
                    $record->action_code,
                    $record->entity_name,
                    $record->action_result,
                    $record->log_id ? (string) $record->log_id : null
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
