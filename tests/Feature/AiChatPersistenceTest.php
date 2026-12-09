<?php

namespace Tests\Feature;

use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use App\Models\AppUser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AiChatPersistenceTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $username): AppUser
    {
        return AppUser::create([
            'username' => $username,
            'password_hash' => Hash::make('secret123'),
            'is_active' => true,
            'scope_level' => 'system',
        ]);
    }

    public function test_user_can_create_list_show_update_and_delete_ai_chat_sessions(): void
    {
        $user = $this->createUser('ai_tester_1');

        $createRes = $this->withSession(['logged_user_id' => $user->user_id])
            ->postJson('/ai-assistant/sessions', ['title' => 'جلسة اختبار']);

        $createRes->assertStatus(201)->assertJsonPath('ok', true);
        $sessionId = $createRes->json('session.session_id');

        AiChatMessage::create([
            'session_id' => $sessionId,
            'role' => 'user',
            'content' => 'مرحبا',
            'created_at' => now(),
        ]);

        $listRes = $this->withSession(['logged_user_id' => $user->user_id])
            ->getJson('/ai-assistant/sessions');
        $listRes->assertOk()->assertJsonFragment(['session_id' => $sessionId]);

        $showRes = $this->withSession(['logged_user_id' => $user->user_id])
            ->getJson("/ai-assistant/sessions/{$sessionId}");
        $showRes->assertOk()
            ->assertJsonPath('session.session_id', $sessionId)
            ->assertJsonCount(1, 'session.messages');

        $updateRes = $this->withSession(['logged_user_id' => $user->user_id])
            ->patchJson("/ai-assistant/sessions/{$sessionId}", ['title' => 'عنوان محدث']);
        $updateRes->assertOk()->assertJsonPath('session.title', 'عنوان محدث');

        $deleteRes = $this->withSession(['logged_user_id' => $user->user_id])
            ->deleteJson("/ai-assistant/sessions/{$sessionId}");
        $deleteRes->assertOk();

        $this->assertDatabaseMissing('ai_chat_sessions', ['session_id' => $sessionId]);
        $this->assertDatabaseMissing('ai_chat_messages', ['session_id' => $sessionId]);
    }

    public function test_user_cannot_access_another_users_ai_chat_session(): void
    {
        $owner = $this->createUser('ai_owner');
        $other = $this->createUser('ai_other');

        $session = AiChatSession::create([
            'user_id' => $owner->user_id,
            'title' => 'جلسة خاصة',
            'model' => 'qwen3:1.7b',
            'last_message_at' => now(),
        ]);

        $this->withSession(['logged_user_id' => $other->user_id])
            ->getJson("/ai-assistant/sessions/{$session->session_id}")
            ->assertStatus(404);

        $this->withSession(['logged_user_id' => $other->user_id])
            ->deleteJson("/ai-assistant/sessions/{$session->session_id}")
            ->assertStatus(404);
    }
}
