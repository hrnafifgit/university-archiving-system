<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('api_tokens');
    }

    public function down(): void
    {
        if (! Schema::hasTable('api_tokens')) {
            Schema::create('api_tokens', function (Blueprint $table) {
                $table->uuid('token_id')->primary();
                $table->uuid('user_id');
                $table->string('token_hash', 128)->unique();
                $table->string('token_name', 100)->default('API Token');
                $table->string('abilities', 100)->default('read');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id')
                    ->references('user_id')
                    ->on('app_users')
                    ->cascadeOnDelete();
            });
        }
    }
};
