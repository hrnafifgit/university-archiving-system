<?php

namespace App\Http\Controllers;

use App\Events\Realtime\AiTaskUpdated;
use App\Jobs\StreamAiTaskToReverbJob;
use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use App\Models\AppUser;
use App\Models\DocumentVersion;
use App\Rules\ValidFileSignature;
use App\Services\AiBridgeService;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * وحدة تحكم واجهة المساعد الذكي داخل النظام (متصلة بخدمة FastAPI + Ollama).
 */
class AiAssistantController extends Controller
{
    public function __construct(protected AiBridgeService $aiBridge) {}

    public function index()
    {
        return view('ai.chat');
    }

    public function downloadReport(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            abort(401, 'انتهت الجلسة.');
        }

        if (! $user->hasPermission('reports.export')) {
            abort(403, 'ليس لديك صلاحية تصدير التقارير.');
        }

        return app(ReportController::class)->export($request);
    }

    public function downloadLegalSource(Request $request, string $fileName): StreamedResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            abort(401, 'انتهت الجلسة.');
        }

        $safeName = basename(str_replace(['\\', '/'], '', urldecode($fileName)));
        if ($safeName === '' || ! str_ends_with(strtolower($safeName), '.pdf')) {
            abort(404, 'ملف التشريع غير موجود.');
        }

        $ragDir = realpath(base_path('../AI/RAG'));
        $target = $ragDir ? realpath($ragDir.DIRECTORY_SEPARATOR.$safeName) : false;
        if (! $ragDir || ! $target || ! str_starts_with($target, $ragDir.DIRECTORY_SEPARATOR) || ! is_file($target)) {
            abort(404, 'ملف التشريع غير موجود.');
        }

        return response()->streamDownload(
            static function () use ($target): void {
                readfile($target);
            },
            $safeName,
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=3600',
            ]
        );
    }

    public function downloadAttachment(Request $request, string $versionId): StreamedResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            abort(401, 'انتهت الجلسة.');
        }

        $version = DocumentVersion::with('document.employee')->findOrFail($versionId);
        $document = $version->document;
        if (! $document || ! $document->employee_id) {
            abort(404);
        }

        if ($document->employee && ! $user->canAccessEmployee($document->employee)) {
            abort(403, 'غير مصرح لك بالوصول إلى وثيقة خارج نطاق صلاحيتك.');
        }

        $isOwnDocument = ! empty($user->employee_id) && (string) $user->employee_id === (string) $document->employee_id;
        if (! $isOwnDocument && ! $user->hasPermission('archive.view')) {
            abort(403, 'لا تملك صلاحية عرض أو تحميل وثائق الأرشيف.');
        }

        if ($document->is_confidential && ! $user->canViewConfidentialDocuments() && ! $isOwnDocument) {
            abort(403, 'غير مصرح لك بالاطلاع على الوثائق السرية.');
        }

        $path = DocumentStorageService::resolvePhysicalPath($version);
        if (! $path || ! is_file($path)) {
            abort(404, 'ملف الوثيقة غير موجود في الأرشيف.');
        }

        $bytes = EncryptionAtRestService::decryptFileContents(
            $path,
            'document',
            $version->checksum_sha256
        );
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($mimeType !== 'application/pdf') {
            abort(415, 'الملف المطلوب ليس بصيغة PDF.');
        }

        $fileName = basename(str_replace('\\', '/', (string) ($version->original_file_name ?: 'document.pdf')));
        $fileName = preg_replace('/[\r\n\x00"]/', '_', $fileName) ?: 'document.pdf';
        AuditLogService::log('AI_DOCUMENT_DOWNLOAD', 'documents', $version->document_id, null, [
            'version_number' => $version->version_number,
            'file_name' => $fileName,
            'user_id' => $user->user_id,
        ]);

        return response()->streamDownload(
            static function () use ($bytes): void {
                echo $bytes;
            },
            $fileName,
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'Pragma' => 'no-cache',
            ]
        );
    }

    public function status(): JsonResponse
    {
        return response()->json($this->aiBridge->health());
    }

    public function cancel(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false], 401);
        }

        $cancelled = $this->aiBridge->cancel($user);

        return response()->json(['ok' => true, 'cancelled' => $cancelled]);
    }

    public function feedback(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $validated = $request->validate([
            'rating' => ['required', 'in:up,down'],
            'correlation_id' => ['nullable', 'string', 'max:64'],
            'domain' => ['nullable', 'string', 'max:64'],
            'question' => ['nullable', 'string', 'max:2000'],
            'reply_excerpt' => ['nullable', 'string', 'max:4000'],
            'tools_used' => ['nullable', 'array', 'max:20'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $res = $this->aiBridge->submitFeedback($user, $validated);
        AuditLogService::log('AI_FEEDBACK', 'ai_assistant', null, null, [
            'rating' => $validated['rating'],
            'domain' => $validated['domain'] ?? '',
            'correlation_id' => $validated['correlation_id'] ?? '',
        ]);

        return response()->json(['ok' => true, 'forwarded' => (bool) ($res['ok'] ?? false)]);
    }

    public function chat(Request $request): JsonResponse
    {
        if (! app()->runningUnitTests()) {
            @set_time_limit(300);
        }

        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:4000'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
            'session_id' => ['nullable', 'uuid'],
            'thread_id' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'in:qwen3:1.7b'],
        ]);

        $model = $validated['model'] ?? 'qwen3:1.7b';
        $chatSession = $this->resolveOrCreateSession(
            $user,
            $validated['session_id'] ?? ($validated['thread_id'] ?? null),
            $model,
            $validated['message']
        );

        $this->saveMessage($chatSession, 'user', $validated['message']);

        $result = $this->aiBridge->chat(
            $user,
            $validated['message'],
            $validated['history'] ?? [],
            $model,
            $chatSession->session_id
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'session_id' => $chatSession->session_id,
                'error' => $result['error'] ?? 'تعذر الحصول على رد من المساعد الذكي.',
            ], (int) ($result['status'] ?? 502));
        }

        $data = $result['data'] ?? [];
        $replyText = (string) ($data['reply'] ?? '');

        $this->saveMessage($chatSession, 'assistant', $replyText, [
            'model_used' => $data['model_used'] ?? $model,
            'domain' => $data['domain'] ?? 'general',
            'confidence' => $data['confidence'] ?? null,
            'verification_status' => $data['verification_status'] ?? null,
            'citations' => $data['citations'] ?? [],
            'correlation_id' => $data['correlation_id'] ?? '',
            'tools_used' => $data['tools_used'] ?? [],
            'attachments' => $data['attachments'] ?? [],
            'kpis' => $data['kpis'] ?? [],
            'timelines' => $data['timelines'] ?? [],
            'tables' => $data['tables'] ?? [],
            'charts' => $data['charts'] ?? [],
            'suggestions' => $data['suggestions'] ?? [],
            'duration_ms' => $data['duration_ms'] ?? 0,
        ]);

        AuditLogService::log(
            'AI_QUERY',
            'ai_assistant',
            null,
            null,
            [
                'question' => mb_substr($validated['message'], 0, 500),
                'model' => $data['model_used'] ?? ($validated['model'] ?? 'default'),
                'tools_used' => array_map(fn ($t) => $t['name'] ?? '', $data['tools_used'] ?? []),
                'duration_ms' => $data['duration_ms'] ?? null,
            ]
        );

        return response()->json([
            'ok' => true,
            'session_id' => $chatSession->session_id,
            'reply' => $replyText,
            'model_used' => $data['model_used'] ?? '',
            'domain' => $data['domain'] ?? 'general',
            'confidence' => $data['confidence'] ?? null,
            'verification_status' => $data['verification_status'] ?? null,
            'citations' => $data['citations'] ?? [],
            'correlation_id' => $data['correlation_id'] ?? '',
            'tools_used' => $data['tools_used'] ?? [],
            'attachments' => $data['attachments'] ?? [],
            'kpis' => $data['kpis'] ?? [],
            'timelines' => $data['timelines'] ?? [],
            'tables' => $data['tables'] ?? [],
            'charts' => $data['charts'] ?? [],
            'suggestions' => $data['suggestions'] ?? [],
            'duration_ms' => $data['duration_ms'] ?? 0,
        ]);
    }

    public function startTask(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $validated = $request->validate([
            'message' => ['required_without:image', 'nullable', 'string', 'max:4000'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
            'session_id' => ['nullable', 'uuid'],
            'thread_id' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'in:qwen3:1.7b'],
            'is_retry' => ['nullable', 'boolean'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:20480', new ValidFileSignature(['jpg', 'jpeg', 'png', 'webp', 'pdf'])],
        ]);

        $imageBase64 = null;
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            if ($file && $file->isValid()) {
                $imageBase64 = base64_encode((string) file_get_contents($file->getRealPath()));
            }
        }

        $messageText = trim((string) ($validated['message'] ?? ''));
        if ($messageText === '' && $imageBase64 !== null) {
            $messageText = 'استخرج البيانات الرسمية من صورة هذه الوثيقة بدقة.';
        }

        $model = $validated['model'] ?? 'qwen3:1.7b';
        $requestedSid = $validated['session_id'] ?? ($validated['thread_id'] ?? null);
        $chatSession = ($requestedSid && Str::isUuid((string) $requestedSid))
            ? AiChatSession::where('session_id', $requestedSid)->where('user_id', $user->user_id)->first()
            : null;
        $wasExistingSession = $chatSession !== null;
        $targetThreadId = $wasExistingSession ? $chatSession->session_id : (string) Str::uuid();

        $started = $this->aiBridge->startTask(
            $user,
            $messageText,
            $validated['history'] ?? [],
            $model,
            $targetThreadId,
            $imageBase64
        );

        if (! ($started['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'session_id' => $wasExistingSession ? $chatSession->session_id : null,
                'error' => $started['error'] ?? 'تعذر بدء الطلب.',
            ], (int) ($started['status'] ?? 502));
        }

        if (! $wasExistingSession) {
            $chatSession = AiChatSession::create([
                'session_id' => $targetThreadId,
                'user_id' => $user->user_id,
                'title' => mb_substr(trim($messageText), 0, 80) ?: 'محادثة جديدة',
                'model' => $model,
                'last_message_at' => now(),
            ]);
        }

        $attachmentMetadata = null;
        if ($request->hasFile('image')) {
            $attachment = $request->file('image');
            $attachmentMetadata = [
                'has_attachment' => true,
                'attachment_type' => $attachment?->getClientMimeType(),
                'attachment_name' => $attachment?->getClientOriginalName(),
            ];
        }
        $lastUserMsg = $chatSession->messages()->latest('created_at')->first();
        $isDuplicateRetry = (bool) ($validated['is_retry'] ?? false)
            || ($lastUserMsg && $lastUserMsg->role === 'user' && trim((string) $lastUserMsg->content) === $messageText);
        if (! $isDuplicateRetry) {
            $this->saveMessage($chatSession, 'user', $messageText, $attachmentMetadata);
        }

        $taskOwnerKey = 'ai_task_owner_'.$started['task_id'];
        session()->put($taskOwnerKey, (string) $user->user_id);
        Cache::put('ai_task_owner:'.$started['task_id'], (string) $user->user_id, now()->addHours(6));
        session()->put('ai_task_question_'.$started['task_id'], mb_substr($messageText, 0, 500));
        session()->put('ai_task_session_'.$started['task_id'], $chatSession->session_id);
        $started['session_id'] = $chatSession->session_id;

        if (config('broadcasting.default', 'null') === 'reverb') {
            RealtimeDispatcher::dispatch(new AiTaskUpdated((string) $user->user_id, (string) $started['task_id'], [
                'ok' => true,
                'status' => 'running',
                'stage' => $started['stage'] ?? 'جارٍ بدء المعالجة...',
                'thinking' => '',
                'partial_reply' => '',
            ]));
            StreamAiTaskToReverbJob::dispatch(
                (string) $user->user_id,
                (string) $started['task_id'],
                (string) $chatSession->session_id,
                mb_substr($messageText, 0, 500)
            );
        }

        return response()->json($started);
    }

    public function taskStatus(Request $request, string $taskId): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $ownerId = Cache::get('ai_task_owner:'.$taskId) ?? session('ai_task_owner_'.$taskId);
        if (! $ownerId || ! hash_equals((string) $ownerId, (string) $user->user_id)) {
            return response()->json([
                'ok' => false,
                'error' => 'غير مصرح لك بالوصول إلى نتيجة هذه المهمة.',
            ], 403);
        }

        $res = $this->aiBridge->getTaskStatus($taskId, $user);
        if (($res['status'] ?? '') === 'done' && is_array($res['result'] ?? null)) {
            $alreadySaved = ! Cache::add('ai_task_saved:'.$taskId, 1, 3600);
            Cache::forget('ai_task_owner:'.$taskId);
            session()->forget('ai_task_owner_'.$taskId);
            $data = $res['result'];
            $question = session()->pull('ai_task_question_'.$taskId, '');
            $sessionId = session()->pull('ai_task_session_'.$taskId);
            if (! $alreadySaved && $sessionId) {
                $chatSession = AiChatSession::where('session_id', $sessionId)
                    ->where('user_id', $user->user_id)
                    ->first();
                if ($chatSession) {
                    $this->saveMessage($chatSession, 'assistant', (string) ($data['reply'] ?? ''), [
                        'model_used' => $data['model_used'] ?? 'qwen3:1.7b',
                        'domain' => $data['domain'] ?? 'general',
                        'confidence' => $data['confidence'] ?? null,
                        'verification_status' => $data['verification_status'] ?? null,
                        'citations' => $data['citations'] ?? [],
                        'images' => $data['images'] ?? [],
                        'correlation_id' => $data['correlation_id'] ?? '',
                        'thinking' => $data['thinking'] ?? '',
                        'tools_used' => $data['tools_used'] ?? [],
                        'attachments' => $data['attachments'] ?? [],
                        'kpis' => $data['kpis'] ?? [],
                        'timelines' => $data['timelines'] ?? [],
                        'tables' => $data['tables'] ?? [],
                        'charts' => $data['charts'] ?? [],
                        'suggestions' => $data['suggestions'] ?? [],
                        'duration_ms' => $data['duration_ms'] ?? 0,
                    ]);
                }
            }
            if (! $alreadySaved) {
                AuditLogService::log('AI_QUERY', 'ai_assistant', null, null, [
                    'question' => $question,
                    'model' => $data['model_used'] ?? 'default',
                    'tools_used' => array_map(fn ($t) => $t['name'] ?? '', $data['tools_used'] ?? []),
                    'duration_ms' => $data['duration_ms'] ?? null,
                ]);
            }
        }

        return response()->json($res);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $sessions = $user->aiChatSessions()
            ->select(['session_id', 'title', 'model', 'last_message_at', 'created_at', 'updated_at'])
            ->limit(50)
            ->get();

        return response()->json(['ok' => true, 'sessions' => $sessions]);
    }

    public function createSession(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'in:qwen3:1.7b,qwen3.5:9b'],
        ]);

        $session = AiChatSession::create([
            'user_id' => $user->user_id,
            'title' => $validated['title'] ?? 'محادثة جديدة',
            'model' => $validated['model'] ?? 'qwen3:1.7b',
            'last_message_at' => now(),
        ]);

        return response()->json(['ok' => true, 'session' => $session], 201);
    }

    public function showSession(Request $request, string $sessionId): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $session = AiChatSession::where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->with('messages')
            ->first();

        if (! $session) {
            return response()->json(['ok' => false, 'error' => 'الجلسة غير موجودة.'], 404);
        }

        return response()->json(['ok' => true, 'session' => $session]);
    }

    public function updateSession(Request $request, string $sessionId): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:255'],
        ]);

        $session = AiChatSession::where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->first();

        if (! $session) {
            return response()->json(['ok' => false, 'error' => 'الجلسة غير موجودة.'], 404);
        }

        $session->update(['title' => $validated['title']]);

        return response()->json(['ok' => true, 'session' => $session]);
    }

    public function deleteSession(Request $request, string $sessionId): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }

        $deleted = AiChatSession::where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->delete();

        if (! $deleted) {
            return response()->json(['ok' => false, 'error' => 'الجلسة غير موجودة.'], 404);
        }

        return response()->json(['ok' => true]);
    }

    private function resolveOrCreateSession(AppUser $user, ?string $sessionId, string $model, string $firstMessage): AiChatSession
    {
        if ($sessionId && Str::isUuid($sessionId)) {
            $existing = AiChatSession::where('session_id', $sessionId)
                ->where('user_id', $user->user_id)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        return AiChatSession::create([
            'user_id' => $user->user_id,
            'title' => mb_substr(trim($firstMessage), 0, 80) ?: 'محادثة جديدة',
            'model' => $model,
            'last_message_at' => now(),
        ]);
    }

    private function saveMessage(AiChatSession $session, string $role, string $content, ?array $metadata = null): AiChatMessage
    {
        $message = AiChatMessage::create([
            'session_id' => $session->session_id,
            'role' => $role,
            'content' => $content,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);

        $updates = ['last_message_at' => now()];
        if ($role === 'user' && ($session->title === null || $session->title === '' || $session->title === 'محادثة جديدة')) {
            $updates['title'] = mb_substr(trim($content), 0, 80) ?: 'محادثة جديدة';
        }
        $session->update($updates);

        return $message;
    }
}
