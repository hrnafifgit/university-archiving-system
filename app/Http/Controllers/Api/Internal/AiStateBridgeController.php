<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use App\Models\AiDevelopmentNote;
use App\Models\AiFeedback;
use App\Models\AiSessionMemory;
use App\Models\AiToolCall;
use App\Models\AppUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * جسر داخلي موحّد لحالة المساعد الذكي في PostgreSQL (uas_db).
 * يعيد استخدام ai_chat_sessions و ai_chat_messages، ويُدير الكيانات الجديدة:
 * ai_session_memory, ai_feedback, ai_development_notes, ai_tool_calls.
 */
class AiStateBridgeController extends Controller
{
    private function aiUser(Request $request): AppUser
    {
        /** @var AppUser $user */
        $user = $request->attributes->get('ai_user');

        return $user;
    }

    // ── Sessions ─────────────────────────────────────────────────────────────

    public function listSessions(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $limit = max(1, min(100, (int) $request->query('limit', 50)));

        $sessions = AiChatSession::query()
            ->where('user_id', $user->user_id)
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get(['session_id', 'title', 'model', 'last_message_at', 'created_at', 'updated_at'])
            ->map(fn (AiChatSession $s) => [
                'session_id' => (string) $s->session_id,
                'title' => (string) ($s->title ?? 'محادثة جديدة'),
                'model' => (string) ($s->model ?? 'mandub-2'),
                'last_message_at' => $s->last_message_at?->toIso8601String(),
                'created_at' => $s->created_at?->toIso8601String(),
                'updated_at' => $s->updated_at?->toIso8601String(),
            ]);

        return response()->json(['ok' => true, 'sessions' => $sessions]);
    }

    public function ensureSession(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $validated = $request->validate([
            'session_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:200'],
            'model' => ['nullable', 'string', 'max:80'],
        ]);

        $sessionId = $validated['session_id'] ?? (string) Str::uuid();
        $title = mb_substr(trim((string) ($validated['title'] ?? 'محادثة جديدة')), 0, 120) ?: 'محادثة جديدة';
        $model = mb_substr(trim((string) ($validated['model'] ?? 'mandub-2')), 0, 80) ?: 'mandub-2';

        $existing = AiChatSession::query()->where('session_id', $sessionId)->first();
        if ($existing) {
            if ((string) $existing->user_id !== (string) $user->user_id) {
                return response()->json(['ok' => false, 'message' => 'الجلسة غير تابعة لهذا المستخدم.'], 403);
            }
            $existing->updated_at = now();
            $existing->save();

            return response()->json(['ok' => true, 'session_id' => (string) $existing->session_id, 'created' => false]);
        }

        $session = AiChatSession::query()->create([
            'session_id' => $sessionId,
            'user_id' => $user->user_id,
            'title' => $title,
            'model' => $model,
            'last_message_at' => now(),
        ]);

        return response()->json(['ok' => true, 'session_id' => (string) $session->session_id, 'created' => true], 201);
    }

    public function showSession(Request $request, string $sessionId): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! Str::isUuid($sessionId)) {
            return response()->json(['ok' => false, 'message' => 'معرّف جلسة غير صالح.'], 422);
        }

        $session = AiChatSession::query()
            ->where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->first();
        if (! $session) {
            return response()->json(['ok' => false, 'message' => 'المحادثة غير موجودة.'], 404);
        }

        $messages = $session->messages()->get()->map(fn (AiChatMessage $m) => [
            'message_id' => (string) $m->message_id,
            'role' => (string) $m->role,
            'content' => (string) ($m->content ?? ''),
            'metadata' => is_array($m->metadata) ? $m->metadata : [],
            'created_at' => $m->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'ok' => true,
            'session' => [
                'session_id' => (string) $session->session_id,
                'title' => (string) ($session->title ?? 'محادثة جديدة'),
                'model' => (string) ($session->model ?? 'mandub-2'),
                'created_at' => $session->created_at?->toIso8601String(),
                'updated_at' => $session->updated_at?->toIso8601String(),
                'messages' => $messages,
            ],
        ]);
    }

    public function renameSession(Request $request, string $sessionId): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! Str::isUuid($sessionId)) {
            return response()->json(['ok' => false, 'message' => 'معرّف جلسة غير صالح.'], 422);
        }
        $validated = $request->validate(['title' => ['required', 'string', 'max:200']]);
        $updated = AiChatSession::query()
            ->where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->update(['title' => mb_substr(trim($validated['title']), 0, 120), 'updated_at' => now()]);

        if (! $updated) {
            return response()->json(['ok' => false, 'message' => 'المحادثة غير موجودة.'], 404);
        }

        return response()->json(['ok' => true]);
    }

    public function deleteSession(Request $request, string $sessionId): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! Str::isUuid($sessionId)) {
            return response()->json(['ok' => false, 'message' => 'معرّف جلسة غير صالح.'], 422);
        }
        $deleted = AiChatSession::query()
            ->where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->delete();

        if (! $deleted) {
            return response()->json(['ok' => false, 'message' => 'المحادثة غير موجودة.'], 404);
        }

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }

    public function appendMessage(Request $request, string $sessionId): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! Str::isUuid($sessionId)) {
            return response()->json(['ok' => false, 'message' => 'معرّف جلسة غير صالح.'], 422);
        }
        $validated = $request->validate([
            'role' => ['required', 'in:user,assistant'],
            'content' => ['required', 'string', 'max:32000'],
            'metadata' => ['nullable', 'array', 'max:50'],
            'message_id' => ['nullable', 'uuid'],
        ]);

        $session = AiChatSession::query()
            ->where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->first();
        if (! $session) {
            return response()->json(['ok' => false, 'message' => 'المحادثة غير موجودة.'], 404);
        }

        $msg = AiChatMessage::query()->create([
            'message_id' => $validated['message_id'] ?? (string) Str::uuid(),
            'session_id' => $session->session_id,
            'role' => $validated['role'],
            'content' => $validated['content'],
            'metadata' => $validated['metadata'] ?? [],
            'created_at' => now(),
        ]);

        $session->last_message_at = now();
        $session->updated_at = now();
        $session->save();

        return response()->json(['ok' => true, 'message_id' => (string) $msg->message_id], 201);
    }

    // ── Session Memory ───────────────────────────────────────────────────────

    public function getMemory(Request $request, string $sessionId): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! Str::isUuid($sessionId)) {
            return response()->json(['ok' => false, 'message' => 'معرّف جلسة غير صالح.'], 422);
        }
        $mem = AiSessionMemory::query()
            ->where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->first();

        return response()->json([
            'ok' => true,
            'turns' => $mem ? ($mem->turns ?? []) : [],
            'entities' => $mem ? ($mem->entities ?? []) : [],
        ]);
    }

    public function putMemory(Request $request, string $sessionId): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! Str::isUuid($sessionId)) {
            return response()->json(['ok' => false, 'message' => 'معرّف جلسة غير صالح.'], 422);
        }
        $validated = $request->validate([
            'turns' => ['required', 'array', 'max:100'],
            'entities' => ['required', 'array', 'max:100'],
        ]);

        $session = AiChatSession::query()
            ->where('session_id', $sessionId)
            ->where('user_id', $user->user_id)
            ->first();
        if (! $session) {
            return response()->json(['ok' => false, 'message' => 'المحادثة غير موجودة.'], 404);
        }

        $mem = AiSessionMemory::query()->where('session_id', $sessionId)->first();
        if ($mem) {
            $mem->turns = $validated['turns'];
            $mem->entities = $validated['entities'];
            $mem->updated_at = now();
            $mem->save();
        } else {
            $mem = AiSessionMemory::query()->create([
                'memory_id' => (string) Str::uuid(),
                'session_id' => $session->session_id,
                'user_id' => $user->user_id,
                'turns' => $validated['turns'],
                'entities' => $validated['entities'],
                'updated_at' => now(),
            ]);
        }

        return response()->json(['ok' => true, 'memory_id' => (string) $mem->memory_id]);
    }

    // ── Feedback & Evaluations ───────────────────────────────────────────────

    public function storeFeedback(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $validated = $request->validate([
            'rating' => ['required', 'in:up,down'],
            'correlation_id' => ['nullable', 'string', 'max:64'],
            'session_id' => ['nullable', 'uuid'],
            'message_id' => ['nullable', 'uuid'],
            'domain' => ['nullable', 'string', 'max:64'],
            'execution_mode' => ['nullable', 'string', 'max:24'],
            'question' => ['nullable', 'string', 'max:4000'],
            'reply_excerpt' => ['nullable', 'string', 'max:8000'],
            'tools_used' => ['nullable', 'array'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $sessionId = $validated['session_id'] ?? null;
        if ($sessionId && ! AiChatSession::query()->where('session_id', $sessionId)->where('user_id', $user->user_id)->exists()) {
            return response()->json(['ok' => false, 'message' => 'الجلسة غير تابعة لهذا المستخدم.'], 403);
        }
        $messageId = $validated['message_id'] ?? null;
        if ($messageId && ! AiChatMessage::query()
            ->where('message_id', $messageId)
            ->whereHas('session', fn ($sq) => $sq->where('user_id', $user->user_id))
            ->exists()) {
            return response()->json(['ok' => false, 'message' => 'الرسالة غير تابعة لهذا المستخدم.'], 403);
        }

        $fb = AiFeedback::query()->create([
            'feedback_id' => (string) Str::uuid(),
            'user_id' => $user->user_id,
            'session_id' => $sessionId,
            'message_id' => $messageId,
            'correlation_id' => $validated['correlation_id'] ?? null,
            'rating' => $validated['rating'],
            'domain' => mb_substr((string) ($validated['domain'] ?? ''), 0, 64),
            'execution_mode' => mb_substr((string) ($validated['execution_mode'] ?? 'INTERNAL'), 0, 24),
            'question' => (string) ($validated['question'] ?? ''),
            'reply_excerpt' => (string) ($validated['reply_excerpt'] ?? ''),
            'tools_used' => $validated['tools_used'] ?? [],
            'note' => (string) ($validated['note'] ?? ''),
            'review_status' => 'open',
        ]);

        return response()->json([
            'ok' => true,
            'feedback_id' => (string) $fb->feedback_id,
            'rating' => (string) $fb->rating,
        ], 201);
    }

    public function feedbackSummary(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $limit = max(1, min(100, (int) $request->query('limit_flagged', 20)));
        $baseQuery = AiFeedback::query();
        if (! $user->isSuperAdmin()) {
            $baseQuery->where('user_id', $user->user_id);
        }
        $up = (clone $baseQuery)->where('rating', 'up')->count();
        $down = (clone $baseQuery)->where('rating', 'down')->count();
        $total = $up + $down;

        $flagged = (clone $baseQuery)
            ->where('rating', 'down')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['feedback_id', 'correlation_id', 'session_id', 'domain', 'question', 'note', 'review_status', 'created_at']);

        return response()->json([
            'ok' => true,
            'total_feedback' => $total,
            'thumbs_up' => $up,
            'thumbs_down' => $down,
            'satisfaction_rate_pct' => $total > 0 ? round(($up / $total) * 100.0, 1) : 100.0,
            'flagged_for_benchmark' => $flagged,
        ]);
    }

    // ── Development / Improvement Notes ──────────────────────────────────────

    public function listDevNotes(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $status = $request->query('status');
        $query = AiDevelopmentNote::query()->orderByDesc('created_at')->limit(100);
        if (! $user->isSuperAdmin()) {
            $query->where('created_by_user_id', $user->user_id);
        }
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        return response()->json(['ok' => true, 'notes' => $query->get()]);
    }

    public function storeDevNote(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'details' => ['nullable', 'string', 'max:4000'],
            'category' => ['nullable', 'string', 'max:40'],
            'priority' => ['nullable', 'in:low,medium,high,critical'],
            'status' => ['nullable', 'in:open,planned,in_progress,resolved,wont_fix'],
            'feedback_id' => ['nullable', 'uuid'],
            'session_id' => ['nullable', 'uuid'],
            'message_id' => ['nullable', 'uuid'],
        ]);

        if (! empty($validated['feedback_id']) && ! $user->isSuperAdmin() && ! AiFeedback::query()
            ->where('feedback_id', $validated['feedback_id'])
            ->where('user_id', $user->user_id)
            ->exists()) {
            return response()->json(['ok' => false, 'message' => 'التقييم المرجعي غير تابع لهذا المستخدم.'], 403);
        }
        if (! empty($validated['session_id']) && ! $user->isSuperAdmin() && ! AiChatSession::query()
            ->where('session_id', $validated['session_id'])
            ->where('user_id', $user->user_id)
            ->exists()) {
            return response()->json(['ok' => false, 'message' => 'الجلسة غير تابعة لهذا المستخدم.'], 403);
        }
        if (! empty($validated['message_id']) && ! $user->isSuperAdmin() && ! AiChatMessage::query()
            ->where('message_id', $validated['message_id'])
            ->whereHas('session', fn ($sq) => $sq->where('user_id', $user->user_id))
            ->exists()) {
            return response()->json(['ok' => false, 'message' => 'الرسالة غير تابعة لهذا المستخدم.'], 403);
        }

        $note = AiDevelopmentNote::query()->create([
            'note_id' => (string) Str::uuid(),
            'feedback_id' => $validated['feedback_id'] ?? null,
            'session_id' => $validated['session_id'] ?? null,
            'message_id' => $validated['message_id'] ?? null,
            'created_by_user_id' => $user->user_id,
            'category' => $validated['category'] ?? 'quality',
            'priority' => $validated['priority'] ?? 'medium',
            'status' => $validated['status'] ?? 'open',
            'title' => $validated['title'],
            'details' => (string) ($validated['details'] ?? ''),
        ]);

        return response()->json(['ok' => true, 'note' => $note], 201);
    }

    // ── Tool Call Telemetry ──────────────────────────────────────────────────

    public function storeToolCalls(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $validated = $request->validate([
            'session_id' => ['nullable', 'uuid'],
            'message_id' => ['nullable', 'uuid'],
            'correlation_id' => ['nullable', 'string', 'max:64'],
            'calls' => ['required', 'array', 'max:50'],
            'calls.*.tool_name' => ['required', 'string', 'max:100'],
            'calls.*.domain' => ['nullable', 'string', 'max:64'],
            'calls.*.execution_mode' => ['nullable', 'string', 'max:24'],
            'calls.*.trust_tier' => ['nullable', 'string', 'max:16'],
            'calls.*.ok' => ['nullable', 'boolean'],
            'calls.*.duration_ms' => ['nullable', 'integer', 'min:0'],
            'calls.*.error_summary' => ['nullable', 'string', 'max:1000'],
        ]);

        $sessionId = $validated['session_id'] ?? null;
        if ($sessionId && ! AiChatSession::query()->where('session_id', $sessionId)->where('user_id', $user->user_id)->exists()) {
            return response()->json(['ok' => false, 'message' => 'الجلسة غير تابعة لهذا المستخدم.'], 403);
        }
        $messageId = $validated['message_id'] ?? null;
        if ($messageId && ! AiChatMessage::query()
            ->where('message_id', $messageId)
            ->whereHas('session', fn ($sq) => $sq->where('user_id', $user->user_id))
            ->exists()) {
            return response()->json(['ok' => false, 'message' => 'الرسالة غير تابعة لهذا المستخدم.'], 403);
        }

        $count = 0;
        foreach ($validated['calls'] as $call) {
            AiToolCall::query()->create([
                'tool_call_id' => (string) Str::uuid(),
                'session_id' => $sessionId,
                'message_id' => $messageId,
                'user_id' => $user->user_id,
                'correlation_id' => (string) ($validated['correlation_id'] ?? ''),
                'tool_name' => (string) $call['tool_name'],
                'domain' => (string) ($call['domain'] ?? ''),
                'execution_mode' => (string) ($call['execution_mode'] ?? 'INTERNAL'),
                'trust_tier' => (string) ($call['trust_tier'] ?? 'internal'),
                'ok' => (bool) ($call['ok'] ?? true),
                'duration_ms' => (int) ($call['duration_ms'] ?? 0),
                'error_summary' => isset($call['error_summary']) ? (string) $call['error_summary'] : null,
                'created_at' => now(),
            ]);
            $count++;
        }

        return response()->json(['ok' => true, 'recorded' => $count], 201);
    }
}
