<?php

namespace App\Http\Controllers;

use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use App\Models\AppUser;
use App\Rules\ValidFileSignature;
use App\Services\AiBridgeService;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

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

    public function chat(Request $request): JsonResponse
    {
        @set_time_limit(300);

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
            'model' => ['nullable', 'string', 'in:qwen3:1.7b,qwen3.5:9b'],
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
            'tools_used' => $data['tools_used'] ?? [],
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
            'tools_used' => $data['tools_used'] ?? [],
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
            'model' => ['nullable', 'string', 'in:qwen3:1.7b,qwen3.5:9b'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', new ValidFileSignature(['jpg', 'jpeg', 'png', 'webp'])],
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
        $chatSession = $this->resolveOrCreateSession(
            $user,
            $validated['session_id'] ?? ($validated['thread_id'] ?? null),
            $model,
            $messageText
        );

        $this->saveMessage($chatSession, 'user', $messageText, $imageBase64 !== null ? ['has_image' => true] : null);

        $started = $this->aiBridge->startTask(
            $user,
            $messageText,
            $validated['history'] ?? [],
            $model,
            $chatSession->session_id,
            $imageBase64
        );

        if (! ($started['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'session_id' => $chatSession->session_id,
                'error' => $started['error'] ?? 'تعذر بدء الطلب.',
            ], (int) ($started['status'] ?? 502));
        }

        $taskOwnerKey = 'ai_task_owner_'.$started['task_id'];
        session()->put($taskOwnerKey, (string) $user->user_id);
        Cache::put('ai_task_owner:'.$started['task_id'], (string) $user->user_id, now()->addHours(6));
        session()->put('ai_task_question_'.$started['task_id'], mb_substr($messageText, 0, 500));
        session()->put('ai_task_session_'.$started['task_id'], $chatSession->session_id);
        $started['session_id'] = $chatSession->session_id;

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
            Cache::forget('ai_task_owner:'.$taskId);
            session()->forget('ai_task_owner_'.$taskId);
            $data = $res['result'];
            $question = session()->pull('ai_task_question_'.$taskId, '');
            $sessionId = session()->pull('ai_task_session_'.$taskId);
            if ($sessionId) {
                $chatSession = AiChatSession::where('session_id', $sessionId)
                    ->where('user_id', $user->user_id)
                    ->first();
                if ($chatSession) {
                    $this->saveMessage($chatSession, 'assistant', (string) ($data['reply'] ?? ''), [
                        'model_used' => $data['model_used'] ?? 'qwen3:1.7b',
                        'thinking' => $data['thinking'] ?? '',
                        'tools_used' => $data['tools_used'] ?? [],
                        'kpis' => $data['kpis'] ?? [],
                        'timelines' => $data['timelines'] ?? [],
                        'tables' => $data['tables'] ?? [],
                        'charts' => $data['charts'] ?? [],
                        'suggestions' => $data['suggestions'] ?? [],
                        'duration_ms' => $data['duration_ms'] ?? 0,
                    ]);
                }
            }
            AuditLogService::log('AI_QUERY', 'ai_assistant', null, null, [
                'question' => $question,
                'model' => $data['model_used'] ?? 'default',
                'tools_used' => array_map(fn ($t) => $t['name'] ?? '', $data['tools_used'] ?? []),
                'duration_ms' => $data['duration_ms'] ?? null,
            ]);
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
