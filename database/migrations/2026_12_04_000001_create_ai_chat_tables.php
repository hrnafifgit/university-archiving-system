<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_chat_sessions', function (Blueprint $table) {
            $table->uuid('session_id')->primary();
            $table->uuid('user_id');
            $table->string('title', 255)->nullable();
            $table->string('model', 80)->default('qwen3:1.7b');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')
                ->references('user_id')
                ->on('app_users')
                ->onDelete('cascade');

            $table->index(['user_id', 'last_message_at']);
        });

        Schema::create('ai_chat_messages', function (Blueprint $table) {
            $table->uuid('message_id')->primary();
            $table->uuid('session_id');
            $table->string('role', 20); // 'user' | 'assistant'
            $table->text('content');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('session_id')
                ->references('session_id')
                ->on('ai_chat_sessions')
                ->onDelete('cascade');

            $table->index(['session_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chat_messages');
        Schema::dropIfExists('ai_chat_sessions');
    }
};
