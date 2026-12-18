<?php

namespace App\Services;

use App\Models\AppUser;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * عميل مستقل لقراءة الوثائق عبر نموذج OCR المحلي (OvisOCR3) بدون ربطه بنظام المساعد الذكي المركزي أو صلاحياته.
 */
class DocumentOcrClient
{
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
        $baseUrl = rtrim((string) config('services.ai.url', 'http://127.0.0.1:8100'), '/');
        $timeout = max(60, (int) config('services.ai.timeout', 180));

        $payload = array_merge([
            'user' => [
                'user_id' => (string) $user->user_id,
                'username' => (string) $user->username,
                'display_name' => (string) $user->display_name,
            ],
        ], $body);

        try {
            $response = Http::timeout($timeout)
                ->withHeaders($this->signedHeaders($user, 'POST', $path))
                ->post("{$baseUrl}{$path}", $payload);

            if ($response->failed()) {
                Log::warning('Document OCR extract upstream error', [
                    'path' => $path,
                    'status' => $response->status(),
                    'body' => mb_substr((string) $response->body(), 0, 500),
                ]);

                return [
                    'ok' => false,
                    'status' => $response->status(),
                    'error' => $response->json('detail') ?? 'تعذر تحليل الوثيقة عبر نموذج OCR.',
                ];
            }

            $data = $response->json();

            return is_array($data) ? $data : ['ok' => false, 'error' => 'استجابة غير صالحة من خدمة OCR.'];
        } catch (\Throwable $e) {
            Log::warning('Document OCR extract exception', ['path' => $path, 'message' => $e->getMessage()]);

            return [
                'ok' => false,
                'status' => 502,
                'error' => 'تعذر الاتصال بخدمة قراءة الوثائق (OCR) المحلية.',
            ];
        }
    }

    /**
     * @return array<string, string>
     */
    private function signedHeaders(AppUser $user, string $method, string $path): array
    {
        $secret = (string) config('services.ai.secret', '');
        $timestamp = (string) time();
        $userId = (string) $user->user_id;

        $headers = [
            'Accept' => 'application/json',
            'X-AI-Internal-Secret' => $secret,
            'X-AI-Timestamp' => $timestamp,
            'X-AI-User-Id' => $userId,
        ];

        if ($secret !== '') {
            $canonical = $timestamp.'|'.$userId.'|'.strtoupper($method).'|/'.ltrim($path, '/');
            $headers['X-AI-Signature'] = hash_hmac('sha256', $canonical, $secret);
        }

        return $headers;
    }
}
