<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure parent AI chat tables exist on fresh databases before creating FKs below
        if (! Schema::hasTable('ai_chat_sessions')) {
            Schema::create('ai_chat_sessions', function (Blueprint $table) {
                $table->uuid('session_id')->primary();
                $table->uuid('user_id');
                $table->string('title', 200)->default('محادثة جديدة');
                $table->string('model', 100)->nullable();
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id')
                    ->references('user_id')
                    ->on('app_users')
                    ->onDelete('cascade');
                $table->index(['user_id', 'last_message_at'], 'idx_ai_chat_sessions_user');
            });
        }

        if (! Schema::hasTable('ai_chat_messages')) {
            Schema::create('ai_chat_messages', function (Blueprint $table) {
                $table->uuid('message_id')->primary();
                $table->uuid('session_id');
                $table->string('role', 20);
                $table->text('content')->nullable();
                $table->jsonb('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('session_id')
                    ->references('session_id')
                    ->on('ai_chat_sessions')
                    ->onDelete('cascade');
                $table->index(['session_id', 'created_at'], 'idx_ai_chat_messages_session');
            });
        }

        // 1. ai_session_memory: short-term entity & turn context linked to user + chat session
        if (! Schema::hasTable('ai_session_memory')) {
            Schema::create('ai_session_memory', function (Blueprint $table) {
                $table->uuid('memory_id')->primary();
                $table->uuid('session_id')->unique();
                $table->uuid('user_id');
                $table->jsonb('turns')->default(DB::raw("'[]'::jsonb"));
                $table->jsonb('entities')->default(DB::raw("'{}'::jsonb"));
                $table->timestamp('updated_at')->useCurrent();

                $table->foreign('session_id')
                    ->references('session_id')
                    ->on('ai_chat_sessions')
                    ->onDelete('cascade');
                $table->foreign('user_id')
                    ->references('user_id')
                    ->on('app_users')
                    ->onDelete('cascade');
                $table->index(['user_id', 'updated_at'], 'idx_ai_session_memory_user');
            });
        }

        // 2. ai_feedback: user evaluations (up/down) and qualitative notes for continuous improvement
        if (! Schema::hasTable('ai_feedback')) {
            Schema::create('ai_feedback', function (Blueprint $table) {
                $table->uuid('feedback_id')->primary();
                $table->uuid('user_id')->nullable();
                $table->uuid('session_id')->nullable();
                $table->uuid('message_id')->nullable();
                $table->string('correlation_id', 64)->nullable()->index('idx_ai_feedback_corr');
                $table->string('rating', 8);
                $table->string('domain', 64)->default('');
                $table->string('execution_mode', 24)->default('INTERNAL');
                $table->text('question')->default('');
                $table->text('reply_excerpt')->default('');
                $table->jsonb('tools_used')->default(DB::raw("'[]'::jsonb"));
                $table->text('note')->default('');
                $table->boolean('anonymized')->default(false);
                $table->string('review_status', 24)->default('open');
                $table->timestamps();

                $table->foreign('user_id')
                    ->references('user_id')
                    ->on('app_users')
                    ->nullOnDelete();
                $table->foreign('session_id')
                    ->references('session_id')
                    ->on('ai_chat_sessions')
                    ->nullOnDelete();
                $table->foreign('message_id')
                    ->references('message_id')
                    ->on('ai_chat_messages')
                    ->nullOnDelete();
                $table->index(['rating', 'review_status'], 'idx_ai_feedback_rating_status');
                $table->index(['user_id', 'created_at'], 'idx_ai_feedback_user_created');
            });

            DB::statement("ALTER TABLE ai_feedback ADD CONSTRAINT chk_ai_feedback_rating CHECK (rating IN ('up', 'down'))");
            DB::statement("ALTER TABLE ai_feedback ADD CONSTRAINT chk_ai_feedback_review_status CHECK (review_status IN ('open', 'reviewed', 'actioned', 'dismissed'))");
        }

        // 3. ai_development_notes: engineering/improvement notes tied to evaluations, sessions, or messages
        if (! Schema::hasTable('ai_development_notes')) {
            Schema::create('ai_development_notes', function (Blueprint $table) {
                $table->uuid('note_id')->primary();
                $table->uuid('feedback_id')->nullable();
                $table->uuid('session_id')->nullable();
                $table->uuid('message_id')->nullable();
                $table->uuid('created_by_user_id')->nullable();
                $table->string('category', 40)->default('quality');
                $table->string('priority', 16)->default('medium');
                $table->string('status', 20)->default('open');
                $table->string('title', 200);
                $table->text('details')->default('');
                $table->text('resolution')->nullable();
                $table->timestamps();

                $table->foreign('feedback_id')
                    ->references('feedback_id')
                    ->on('ai_feedback')
                    ->nullOnDelete();
                $table->foreign('session_id')
                    ->references('session_id')
                    ->on('ai_chat_sessions')
                    ->nullOnDelete();
                $table->foreign('message_id')
                    ->references('message_id')
                    ->on('ai_chat_messages')
                    ->nullOnDelete();
                $table->foreign('created_by_user_id')
                    ->references('user_id')
                    ->on('app_users')
                    ->nullOnDelete();
                $table->index(['status', 'priority'], 'idx_ai_dev_notes_status_prio');
                $table->index('category', 'idx_ai_dev_notes_category');
            });

            DB::statement("ALTER TABLE ai_development_notes ADD CONSTRAINT chk_ai_dev_notes_priority CHECK (priority IN ('low', 'medium', 'high', 'critical'))");
            DB::statement("ALTER TABLE ai_development_notes ADD CONSTRAINT chk_ai_dev_notes_status CHECK (status IN ('open', 'planned', 'in_progress', 'resolved', 'wont_fix'))");
        }

        // 4. ai_tool_calls: structured execution telemetry for reliability, latency, and security audits
        if (! Schema::hasTable('ai_tool_calls')) {
            Schema::create('ai_tool_calls', function (Blueprint $table) {
                $table->uuid('tool_call_id')->primary();
                $table->uuid('session_id')->nullable();
                $table->uuid('message_id')->nullable();
                $table->uuid('user_id')->nullable();
                $table->string('correlation_id', 64)->default('')->index('idx_ai_tool_calls_corr');
                $table->string('tool_name', 100)->index('idx_ai_tool_calls_name');
                $table->string('domain', 64)->default('');
                $table->string('execution_mode', 24)->default('INTERNAL');
                $table->string('trust_tier', 16)->default('internal');
                $table->boolean('ok')->default(true);
                $table->integer('duration_ms')->default(0);
                $table->text('error_summary')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('session_id')
                    ->references('session_id')
                    ->on('ai_chat_sessions')
                    ->onDelete('cascade');
                $table->foreign('message_id')
                    ->references('message_id')
                    ->on('ai_chat_messages')
                    ->nullOnDelete();
                $table->foreign('user_id')
                    ->references('user_id')
                    ->on('app_users')
                    ->nullOnDelete();
                $table->index(['session_id', 'created_at'], 'idx_ai_tool_calls_session');
                $table->index(['ok', 'created_at'], 'idx_ai_tool_calls_ok_created');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_tool_calls');
        Schema::dropIfExists('ai_development_notes');
        Schema::dropIfExists('ai_feedback');
        Schema::dropIfExists('ai_session_memory');
    }
};
