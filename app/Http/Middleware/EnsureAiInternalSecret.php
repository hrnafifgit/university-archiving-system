<?php

namespace App\Http\Middleware;

use App\Models\AppUser;
use App\Services\AuditLogService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * التحقق من المفتاح الداخلي المشترك لخدمة الذكاء الاصطناعي وتحديد سياق المستخدم.
 */
class EnsureAiInternalSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowedIps = (array) config('services.ai.allowed_ips', []);
        if (app()->environment('production') && empty($allowedIps)) {
            AuditLogService::log('AI_BRIDGE_IP_BLOCKED', 'ai_assistant', null, null, [
                'ip' => $request->ip(),
                'path' => $request->path(),
                'reason' => 'missing_allowed_ips_in_production',
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'قائمة عناوين IP المصرح بها لجسر الذكاء الاصطناعي غير مضبوطة في بيئة الإنتاج.',
            ], 403);
        }

        if (! empty($allowedIps) && ! in_array((string) $request->ip(), $allowedIps, true)) {
            AuditLogService::log('AI_BRIDGE_IP_BLOCKED', 'ai_assistant', null, null, [
                'ip' => $request->ip(),
                'path' => $request->path(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'عنوان IP غير مصرح له بالوصول إلى جسر الذكاء الاصطناعي الداخلي.',
            ], 403);
        }

        $expected = (string) config('services.ai.secret', '');
        $provided = (string) $request->header('X-AI-Internal-Secret', '');
        $minSecretLen = app()->environment('production') ? 16 : 1;

        if (strlen($expected) < $minSecretLen || $provided === '' || ! hash_equals($expected, $provided)) {
            AuditLogService::log('AI_BRIDGE_AUTH_FAILED', 'ai_assistant', null, null, [
                'reason' => 'invalid_secret',
                'path' => $request->path(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'غير مصرح بالوصول إلى جسر الذكاء الاصطناعي الداخلي.',
            ], 401);
        }

        $userId = trim((string) $request->header('X-AI-User-Id', ''));
        $requireHmac = (bool) config('services.ai.require_hmac', false) || app()->environment('production');
        $sig = (string) $request->header('X-AI-Signature', '');
        $tsRaw = (string) $request->header('X-AI-Timestamp', '');

        if ($requireHmac || $sig !== '' || $tsRaw !== '') {
            if (! ctype_digit($tsRaw) || $sig === '') {
                return response()->json([
                    'ok' => false,
                    'message' => 'توقيع التحقق الزمني لجسر الذكاء الاصطناعي مفقود أو غير صالح.',
                ], 401);
            }

            $ttl = max(10, (int) config('services.ai.hmac_ttl', 120));
            if (abs(time() - (int) $tsRaw) > $ttl) {
                return response()->json([
                    'ok' => false,
                    'message' => 'انتهت صلاحية التوقيع الزمني لطلب الذكاء الاصطناعي.',
                ], 401);
            }

            $nonce = trim((string) $request->header('X-AI-Nonce', ''));
            $bodyHashHeader = strtolower(trim((string) $request->header('X-AI-Body-Sha256', '')));
            $rawBody = (string) $request->getContent();
            $computedBodyHash = hash('sha256', $rawBody);

            if ($nonce !== '' || $bodyHashHeader !== '') {
                if ($nonce === '' || strlen($nonce) > 128) {
                    return response()->json([
                        'ok' => false,
                        'message' => 'معرّف منع إعادة الطلب (nonce) غير صالح.',
                    ], 401);
                }

                if ($bodyHashHeader !== '' && ! hash_equals($computedBodyHash, $bodyHashHeader)) {
                    return response()->json([
                        'ok' => false,
                        'message' => 'بصمة محتوى طلب جسر الذكاء الاصطناعي غير متطابقة.',
                    ], 401);
                }

                $queryParams = $request->query->all();
                ksort($queryParams);
                $canonicalQuery = http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);
                $canonical = $tsRaw.'|'.$nonce.'|'.$userId.'|'.strtoupper($request->method()).'|/'.ltrim($request->path(), '/').'|'.$canonicalQuery.'|'.$computedBodyHash;
                $expectedSig = hash_hmac('sha256', $canonical, $expected);
                if (! hash_equals($expectedSig, strtolower($sig))) {
                    AuditLogService::log('AI_BRIDGE_AUTH_FAILED', 'ai_assistant', null, null, [
                        'reason' => 'invalid_hmac_v2',
                        'path' => $request->path(),
                    ]);

                    return response()->json([
                        'ok' => false,
                        'message' => 'توقيع طلب جسر الذكاء الاصطناعي غير متطابق.',
                    ], 401);
                }

                if (! \Illuminate\Support\Facades\Cache::add("ai_hmac_nonce:{$nonce}", 1, $ttl)) {
                    AuditLogService::log('AI_BRIDGE_AUTH_FAILED', 'ai_assistant', null, null, [
                        'reason' => 'replayed_nonce',
                        'path' => $request->path(),
                    ]);

                    return response()->json([
                        'ok' => false,
                        'message' => 'تم رفض طلب مكرر (nonce مستخدم مسبقاً).',
                    ], 401);
                }
            } elseif (app()->environment('production')) {
                return response()->json([
                    'ok' => false,
                    'message' => 'توقيع التحقق المحسّن (nonce/body) مطلوب في بيئة الإنتاج.',
                ], 401);
            } else {
                $canonical = $tsRaw.'|'.$userId.'|'.strtoupper($request->method()).'|/'.ltrim($request->path(), '/');
                $expectedSig = hash_hmac('sha256', $canonical, $expected);
                if (! hash_equals($expectedSig, strtolower($sig))) {
                    AuditLogService::log('AI_BRIDGE_AUTH_FAILED', 'ai_assistant', null, null, [
                        'reason' => 'invalid_hmac',
                        'path' => $request->path(),
                    ]);

                    return response()->json([
                        'ok' => false,
                        'message' => 'توقيع طلب جسر الذكاء الاصطناعي غير متطابق.',
                    ], 401);
                }
            }
        }

        $user = ($userId !== '' && Str::isUuid($userId))
            ? AppUser::query()->where('user_id', $userId)->where('is_active', true)->first()
            : null;

        if (! $user) {
            return response()->json([
                'ok' => false,
                'message' => 'المستخدم المحدد غير موجود أو غير نشط.',
            ], 403);
        }

        if (! $user->hasPermission('ai_assistant.view')) {
            return response()->json([
                'ok' => false,
                'message' => 'لا يملك المستخدم صلاحية استخدام المساعد الذكي.',
            ], 403);
        }

        $request->attributes->set('ai_user', $user);

        return $next($request);
    }
}
