<?php

namespace App\Services;

use App\Models\AppUser;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * وسيط الاتصال الآمن بين نظام Laravel وخدمة الذكاء الاصطناعي المحلية (FastAPI + Ollama).
 */
class AiBridgeService
{
    public function health(): array
    {
        $baseUrl = rtrim((string) config('services.ai.url', 'http://127.0.0.1:8100'), '/');

        try {
            $resp = Http::timeout(5)->get("{$baseUrl}/health");
            if ($resp->successful()) {
                return $resp->json() ?? ['ok' => false];
            }

            return [
                'ok' => false,
                'error' => 'HTTP '.$resp->status(),
            ];
        } catch (\Throwable $e) {
            Log::warning('AI service health check failed', ['message' => $e->getMessage()]);

            return [
                'ok' => false,
                'error' => 'خدمة الذكاء الاصطناعي غير متاحة حالياً.',
            ];
        }
    }

    public function cancel(AppUser $user): bool
    {
        $baseUrl = rtrim((string) config('services.ai.url', 'http://127.0.0.1:8100'), '/');

        try {
            $resp = Http::timeout(3)
                ->withHeaders($this->internalHeaders($user, 'POST', '/api/ai/cancel'))
                ->post("{$baseUrl}/api/ai/cancel", [
                    'user_id' => (string) $user->user_id,
                ]);

            return $resp->successful() && (bool) ($resp->json('cancelled') ?? false);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $feedback
     * @return array<string, mixed>
     */
    public function submitFeedback(AppUser $user, array $feedback): array
    {
        $baseUrl = rtrim((string) config('services.ai.url', 'http://127.0.0.1:8100'), '/');

        try {
            $resp = Http::timeout(5)
                ->withHeaders($this->internalHeaders($user, 'POST', '/api/ai/feedback'))
                ->post("{$baseUrl}/api/ai/feedback", [
                    'user_id' => (string) $user->user_id,
                    'rating' => (string) ($feedback['rating'] ?? 'up'),
                    'correlation_id' => (string) ($feedback['correlation_id'] ?? ''),
                    'domain' => (string) ($feedback['domain'] ?? ''),
                    'question' => mb_substr((string) ($feedback['question'] ?? ''), 0, 2000),
                    'reply_excerpt' => mb_substr((string) ($feedback['reply_excerpt'] ?? ''), 0, 1000),
                    'tools_used' => array_values((array) ($feedback['tools_used'] ?? [])),
                    'note' => mb_substr((string) ($feedback['note'] ?? ''), 0, 1000),
                ]);

            if ($resp->successful()) {
                return $resp->json() ?? ['ok' => true];
            }

            return ['ok' => false, 'status' => $resp->status()];
        } catch (\Throwable $e) {
            Log::warning('AI feedback submit failed', ['message' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'تعذر إرسال التقييم حالياً.'];
        }
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<string, mixed>
     */
    public function chat(AppUser $user, string $message, array $history = [], ?string $model = null, ?string $threadId = null): array
    {
        $baseUrl = rtrim((string) config('services.ai.url', 'http://127.0.0.1:8100'), '/');
        $timeout = max(30, (int) config('services.ai.timeout', 180));

        $payload = [
            'message' => $message,
            'history' => array_slice($history, -8),
            'thread_id' => $threadId ?: null,
            'model' => $model ?: null,
            'user' => $this->buildUserContext($user),
        ];

        $response = Http::timeout($timeout)
            ->withHeaders($this->internalHeaders($user, 'POST', '/api/ai/chat'))
            ->post("{$baseUrl}/api/ai/chat", $payload);

        if ($response->failed()) {
            Log::warning('AI chat upstream error', [
                'status' => $response->status(),
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);

            return [
                'ok' => false,
                'status' => $response->status(),
                'error' => 'تعذر الاتصال بخدمة الذكاء الاصطناعي.',
            ];
        }

        return [
            'ok' => true,
            'data' => $response->json(),
        ];
    }

    /**
     * بدء مهمة غير متزامنة في خدمة الذكاء الاصطناعي لمنع حجب خادم الويب.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<string, mixed>
     */
    public function startTask(
        AppUser $user,
        string $message,
        array $history = [],
        ?string $model = null,
        ?string $threadId = null,
        ?string $imageBase64 = null
    ): array {
        $baseUrl = rtrim((string) config('services.ai.url', 'http://127.0.0.1:8100'), '/');

        $payload = [
            'message' => $message,
            'history' => array_slice($history, -8),
            'thread_id' => $threadId ?: null,
            'model' => $model ?: null,
            'image_base64' => $imageBase64 ?: null,
            'user' => $this->buildUserContext($user),
        ];

        $response = Http::timeout(10)
            ->withHeaders($this->internalHeaders($user, 'POST', '/api/ai/tasks'))
            ->post("{$baseUrl}/api/ai/tasks", $payload);

        if ($response->failed()) {
            return [
                'ok' => false,
                'status' => $response->status(),
                'error' => $response->json('detail') ?? 'تعذر بدء مهمة الذكاء الاصطناعي.',
            ];
        }

        return $response->json() ?? ['ok' => false];
    }

    public function getTaskStatus(string $taskId, ?AppUser $user = null): array
    {
        $baseUrl = rtrim((string) config('services.ai.url', 'http://127.0.0.1:8100'), '/');

        $response = Http::timeout(8)
            ->withHeaders($this->internalHeaders($user, 'GET', "/api/ai/tasks/{$taskId}"))
            ->get("{$baseUrl}/api/ai/tasks/{$taskId}");

        if ($response->failed()) {
            return [
                'ok' => false,
                'status' => 'error',
                'error' => 'تعذر متابعة حالة المهمة.',
            ];
        }

        return $response->json() ?? ['ok' => false, 'status' => 'error'];
    }

    /**
     * @return array<string, string>
     */
    private function internalHeaders(?AppUser $user, string $method, string $path): array
    {
        $secret = (string) config('services.ai.secret', '');
        $timestamp = (string) time();
        $userId = $user ? (string) $user->user_id : '';

        $headers = [
            'Accept' => 'application/json',
            'X-AI-Internal-Secret' => $secret,
            'X-AI-Timestamp' => $timestamp,
        ];

        if ($userId !== '') {
            $headers['X-AI-User-Id'] = $userId;
        }

        if ($secret !== '') {
            $canonical = $timestamp.'|'.$userId.'|'.strtoupper($method).'|/'.ltrim($path, '/');
            $headers['X-AI-Signature'] = hash_hmac('sha256', $canonical, $secret);
        }

        return $headers;
    }

    /**
     * بناء سياق المستخدم الكامل المرسل إلى خدمة الذكاء الاصطناعي شاملاً النطاق والوحدة والكادر.
     *
     * @return array<string, mixed>
     */
    public function buildUserContext(AppUser $user): array
    {
        return [
            'user_id' => (string) $user->user_id,
            'username' => (string) $user->username,
            'display_name' => (string) $user->display_name,
            'is_super_admin' => $user->isSuperAdmin(),
            'is_university_scoped' => $user->isUniversityScoped(),
            'scope_level' => $user->resolveAnchoredScopeLevel(),
            'scope_unit_id' => $user->scope_unit_id ? (string) $user->scope_unit_id : null,
            'data_domain' => (string) ($user->data_domain ?? 'all'),
            'allowed_staff_types' => array_values($user->effectiveStaffTypes()),
            'permissions' => $user->isSuperAdmin() ? ['*'] : array_values($user->effectivePermissions()),
        ];
    }
}
