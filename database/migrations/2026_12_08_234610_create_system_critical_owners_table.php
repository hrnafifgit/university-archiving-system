<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('system_critical_owners', function (Blueprint $table) {
            $table->string('owner_key', 32)->primary();
            $table->uuid('user_id')->unique();
            $table->uuid('assigned_by_user_id')->nullable();
            $table->string('reason', 500);
            $table->timestampTz('assigned_at');

            $table->foreign('user_id')
                ->references('user_id')
                ->on('app_users')
                ->restrictOnDelete();
            $table->foreign('assigned_by_user_id')
                ->references('user_id')
                ->on('app_users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_critical_owners');
    }
};
