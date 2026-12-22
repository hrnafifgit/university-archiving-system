<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_users')) {
            return;
        }

        $columns = array_values(array_filter(
            ['two_factor_enabled', 'two_factor_secret'],
            fn (string $col): bool => Schema::hasColumn('app_users', $col)
        ));

        if ($columns !== []) {
            Schema::table('app_users', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_users')) {
            return;
        }

        Schema::table('app_users', function (Blueprint $table): void {
            if (! Schema::hasColumn('app_users', 'two_factor_enabled')) {
                $table->boolean('two_factor_enabled')->default(false);
            }
            if (! Schema::hasColumn('app_users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable();
            }
        });
    }
};
