<?php

namespace App\Jobs;

use App\Events\Realtime\AiTaskUpdated;
use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use App\Models\AppUser;
use App\Services\AiBridgeService;
use App\Services\AuditLogService;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * بث تقدم مهام المساعد الذكي لحظياً عبر Laravel Reverb بدلاً من السحب المستمر من المتصفح.
 */
class StreamAiTaskToReverbJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(
        public readonly string $userId,
        public readonly string $taskId,
        public readonly string $sessionId,
        public readonly string $question,
    ) {}

    public function handle(AiBridgeService $aiBridge): void
    {
        if (config('broadcasting.default', 'null') !== 'reverb') {
            return;
        }

        $user = AppUser::with(['employee', 'scopeUnit'])->find($this->userId);
        if (! $user) {
            return;
        }

        $lastSignature = '';
        $deadline = microtime(true) + 210.0;

        while (microtime(true) < $deadline) {
            $res = $aiBridge->getTaskStatus($this->taskId, $user);
            $status = (string) ($res['status'] ?? '');
            $stage = (string) ($res['stage'] ?? '');
            $thinking = (string) ($res['thinking'] ?? '');
            $partial = (string) ($res['partial_reply'] ?? '');

            $signature = md5($status.'|'.$stage.'|'.strlen($thinking).'|'.strlen($partial));
            if ($signature !== $lastSignature) {
                $lastSignature = $signature;

                if ($status === 'done' && is_array($res['result'] ?? null)) {
                    $this->persistFinalAssistantMessage($user, $res['result']);
                    RealtimeDispatcher::dispatch(new AiTaskUpdated($this->userId, $this->taskId, $res));

                    return;
                }

                RealtimeDispatcher::dispatch(new AiTaskUpdated($this->userId, $this->taskId, [
                    'ok' => (bool) ($res['ok'] ?? true),
                    'status' => $status,
                    'stage' => $stage,
                    'thinking' => $thinking,
                    'partial_reply' => $partial,
                ]));

                if (in_array($status, ['error', 'cancelled'], true) || ($res['ok'] ?? true) === false) {
                    return;
                }
            }

            usleep(180_000);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistFinalAssistantMessage(AppUser $user, array $data): void
    {
        if (! Cache::add('ai_task_saved:'.$this->taskId, 1, 3600)) {
            return;
        }

        Cache::forget('ai_task_owner:'.$this->taskId);

        $chatSession = AiChatSession::where('session_id', $this->sessionId)
            ->where('user_id', $user->user_id)
            ->first();

        if ($chatSession) {
            AiChatMessage::create([
                'session_id' => $chatSession->session_id,
                'role' => 'assistant',
                'content' => (string) ($data['reply'] ?? ''),
                'metadata' => [
                    'model_used' => $data['model_used'] ?? 'qwen3:1.7b',
                    'thinking' => $data['thinking'] ?? '',
                    'tools_used' => $data['tools_used'] ?? [],
                    'attachments' => $data['attachments'] ?? [],
                    'kpis' => $data['kpis'] ?? [],
                    'timelines' => $data['timelines'] ?? [],
                    'tables' => $data['tables'] ?? [],
                    'charts' => $data['charts'] ?? [],
                    'suggestions' => $data['suggestions'] ?? [],
                    'duration_ms' => $data['duration_ms'] ?? 0,
                ],
                'created_at' => now(),
            ]);
            $chatSession->update(['last_message_at' => now()]);
        }

        AuditLogService::log('AI_QUERY', 'ai_assistant', null, null, [
            'question' => $this->question,
            'model' => $data['model_used'] ?? 'default',
            'tools_used' => array_map(fn ($t) => $t['name'] ?? '', $data['tools_used'] ?? []),
            'duration_ms' => $data['duration_ms'] ?? null,
        ], 'success', $user->user_id);
    }
}
