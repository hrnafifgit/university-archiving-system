<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class AuditLogService
{
    /**
     * تسجيل حركة تدقيق في سجل الرقابة الرقمي audit_logs
     */
    public static function log(string $actionCode, string $entityName, ?string $entityId = null, ?array $oldValues = null, ?array $newValues = null): ?AuditLog
    {
        try {
            $userId = Session::get('logged_user_id') ?? AppUser::current()?->user_id;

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

            return AuditLog::create([
                'user_id' => $userId,
                'action_code' => strtoupper($actionCode),
                'entity_name' => strtolower($entityName),
                'entity_id' => $entityId,
                'occurred_at' => now(),
                'ip_address' => Request::ip() ?? '127.0.0.1',
                'old_values' => self::sanitizePayload($oldValues),
                'new_values' => self::sanitizePayload($newValues),
            ]);
        } catch (\Exception $e) {
            // سجل التدقيق لا ينبغي أن يعطل العملية الرئيسية في حال حدوث استثناء عابر
            Log::warning('فشل تسجيل حركة التدقيق: '.$e->getMessage());

            return null;
        }
    }

    /**
     * تنقيح وحجب الحقول السرية والشخصية الحساسة قبل حفظها في سجل التدقيق.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private static function sanitizePayload(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $sanitized = [];
        foreach ($payload as $key => $value) {
            $lowerKey = strtolower((string) $key);

            if (is_array($value)) {
                $sanitized[$key] = self::sanitizePayload($value);

                continue;
            }

            if (in_array($lowerKey, [
                'password',
                'password_hash',
                'current_password',
                'password_confirmation',
                'active_session_id',
                'token_hash',
                'raw_token',
                'plain_api_token',
                'token',
            ], true)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (in_array($lowerKey, ['national_id_hash', 'phone_number_hash'], true)) {
                $sanitized[$key] = '[HASHED]';

                continue;
            }

            if (in_array($lowerKey, ['national_id', 'phone_number'], true)) {
                $sanitized[$key] = EncryptionAtRestService::maskIdentifier(
                    is_scalar($value) ? (string) $value : null
                );

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }
}
