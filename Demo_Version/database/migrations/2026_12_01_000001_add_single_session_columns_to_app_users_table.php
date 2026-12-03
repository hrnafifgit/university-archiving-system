<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_users', function (Blueprint $table) {
            $table->string('active_session_id', 255)->nullable()->after('last_login_at')->index();
            $table->string('last_login_ip', 45)->nullable()->after('active_session_id');
            $table->string('last_user_agent', 512)->nullable()->after('last_login_ip');
        });
    }

    public function down(): void
    {
        Schema::table('app_users', function (Blueprint $table) {
            $table->dropIndex(['active_session_id']);
            $table->dropColumn(['active_session_id', 'last_login_ip', 'last_user_agent']);
        });
    }
};
