<?php

namespace App\Services;

use App\Models\AppUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * عميل مبسط ومستقل للتكامل مع واجهات OCR في خدمة الذكاء الاصطناعي الخارجية عبر HTTP API موقّع.
 */
class DocumentOcrClient
{
    public function isEnabled(): bool
    {
        return (bool) config('services.ai_system.enabled', true) && $this->baseUrl() !== '';
    }

    /**
     * فحص سريع (مخزن مؤقتاً لثوانٍ) لتوافر خدمة الذكاء الاصطناعي قبل إرسال الملف.
     */
    public function isAvailable(): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        return (bool) Cache::remember('uas_ai_ocr_available', 10, function (): bool {
            $baseUrl = $this->baseUrl();
            try {
                $resp = Http::connectTimeout(1)->timeout(2)->get("{$baseUrl}/health");
                if (! $resp->successful()) {
                    return false;
                }
                $data = $resp->json();

                return is_array($data) && (($data['ok'] ?? false) === true);
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function extractStaffDocument(AppUser $user, string $fileBase64, string $scope = 'all'): array
    {
        return $this->sendOcrRequest($user, '/api/ai/ocr/extract-staff', [
            'file_base64' => $fileBase64,
            'scope' => in_array($scope, ['all', 'personal', 'qualification', 'employment'], true) ? $scope : 'all',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function extractDecisionDocument(AppUser $user, string $fileBase64): array
    {
        return $this->sendOcrRequest($user, '/api/ai/ocr/extract-decision', [
            'file_base64' => $fileBase64,
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function sendOcrRequest(AppUser $user, string $path, array $body): array
    {
        if (! $this->isEnabled()) {
            return [
                'ok' => false,
                'available' => false,
                'status' => 503,
                'error' => 'ميزة الذكاء الاصطناعي غير مفعّلة حالياً.',
            ];
        }

        if (! app()->runningUnitTests() && ! $this->isAvailable()) {
            return [
                'ok' => false,
                'available' => false,
                'status' => 503,
                'error' => 'خدمة الذكاء الاصطناعي غير متاحة حالياً.',
            ];
        }

        $baseUrl = $this->baseUrl();
        if (app()->environment('production') && ! str_starts_with(strtolower($baseUrl), 'https://')) {
            return [
                'ok' => false,
                'available' => false,
                'status' => 503,
                'error' => 'يجب ضبط عنوان خدمة الذكاء الاصطناعي ببروتوكول HTTPS في بيئة الإنتاج.',
            ];
        }
        $timeout = max(60, (int) config('services.ai_system.timeout', 180));

        $payload = array_merge([
            'user' => [
                'user_id' => (string) $user->user_id,
                'username' => (string) $user->username,
                'display_name' => (string) $user->display_name,
            ],
        ], $body);
        $jsonBody = (string) json_encode($payload, JSON_UNESCAPED_UNICODE);

        try {
            $response = Http::timeout($timeout)
                ->withHeaders($this->signedHeaders($user, 'POST', $path, $jsonBody))
                ->withBody($jsonBody, 'application/json')
                ->post("{$baseUrl}{$path}");

            if ($response->failed()) {
                Log::warning('Document OCR extract upstream error', [
                    'path' => $path,
                    'status' => $response->status(),
                    'body' => mb_substr((string) $response->body(), 0, 500),
                ]);

                return [
                    'ok' => false,
                    'status' => $response->status(),
                    'error' => $response->json('detail') ?? 'تعذر تحليل الوثيقة عبر خدمة الذكاء الاصطناعي.',
                ];
            }

            $data = $response->json();

            return is_array($data) ? $data : ['ok' => false, 'error' => 'استجابة غير صالحة من خدمة الذكاء الاصطناعي.'];
        } catch (\Throwable $e) {
            Log::warning('Document OCR extract exception', ['path' => $path, 'message' => $e->getMessage()]);

            return [
                'ok' => false,
                'status' => 502,
                'error' => 'تعذر الاتصال بخدمة الذكاء الاصطناعي المحلية.',
            ];
        }
    }

    private function baseUrl(): string
    {
        return rtrim((string) (config('services.ai_system.service_url') ?: config('services.ai_system.url', '')), '/');
    }

    /**
     * يولّد ترويسات المصادقة الموقعة بـ HMAC-SHA256 v2 (مع nonce وبصمة SHA-256 للجسم لمنع Replay والتلاعب).
     *
     * @return array<string, string>
     */
    private function signedHeaders(AppUser $user, string $method, string $path, string $rawBody = ''): array
    {
        $secret = (string) (config('services.ai.secret') ?: config('services.ai_system.sso_secret', ''));
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $userId = (string) $user->user_id;
        $bodyHash = hash('sha256', $rawBody);

        $headers = [
            'Accept' => 'application/json',
            'X-AI-Internal-Secret' => $secret,
            'X-AI-Timestamp' => $timestamp,
            'X-AI-Nonce' => $nonce,
            'X-AI-Body-Sha256' => $bodyHash,
            'X-AI-User-Id' => $userId,
        ];

        if ($secret !== '') {
            $canonical = $timestamp.'|'.$nonce.'|'.$userId.'|'.strtoupper($method).'|/'.ltrim($path, '/').'||'.$bodyHash;
            $headers['X-AI-Signature'] = hash_hmac('sha256', $canonical, $secret);
        }

        return $headers;
    }
}
