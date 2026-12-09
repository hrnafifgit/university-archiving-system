<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->uuid('token_id')->primary()->default(Str::uuid());
            $table->uuid('user_id');
            $table->string('token_hash', 64)->unique(); // SHA-256 hex of raw token
            $table->string('token_name', 100)->nullable(); // human label e.g. "Desktop Client v2"
            $table->string('abilities', 500)->default('read'); // comma-separated: read,write,admin
            $table->timestamp('expires_at')->nullable(); // null = never
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')
                ->references('user_id')
                ->on('app_users')
                ->onDelete('cascade');

            $table->index('user_id');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
