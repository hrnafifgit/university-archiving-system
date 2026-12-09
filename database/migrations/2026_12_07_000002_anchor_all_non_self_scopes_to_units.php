<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. عمود يحدد النطاق الهرمي الذي ينتمي إليه كل نوع وحدة (university, faculty, department, unit...)
        if (! Schema::hasColumn('unit_types', 'scope_level')) {
            Schema::table('unit_types', function (Blueprint $table) {
                $table->string('scope_level', 30)->nullable()->after('is_scope_enabled');
            });
        }

        DB::table('unit_types')
            ->whereRaw("LOWER(type_code) = 'university'")
            ->update(['scope_level' => 'university', 'is_scope_enabled' => true]);

        DB::table('unit_types')
            ->whereIn(DB::raw('LOWER(type_code)'), ['faculty', 'college', 'center', 'institute', 'administration'])
            ->update(['scope_level' => 'faculty', 'is_scope_enabled' => true]);

        DB::table('unit_types')
            ->whereRaw("LOWER(type_code) = 'department'")
            ->update(['scope_level' => 'department']);

        DB::table('unit_types')
            ->whereNull('scope_level')
            ->update(['scope_level' => 'unit']);

        // 2. ربط الدور أيضاً بوحدة مرجعية افتراضية لتعميم النطاق الجغرافي بشكل ديناميكي
        if (! Schema::hasColumn('app_roles', 'default_scope_unit_id')) {
            Schema::table('app_roles', function (Blueprint $table) {
                $table->uuid('default_scope_unit_id')->nullable()->after('default_scope_level');
                $table->foreign('default_scope_unit_id')
                    ->references('organizational_unit_id')
                    ->on('organizational_units')
                    ->nullOnDelete();
            });
        }

        $rootUnitId = DB::table('organizational_units')
            ->whereNull('parent_unit_id')
            ->value('organizational_unit_id');

        if (! $rootUnitId) {
            $univTypeId = DB::table('unit_types')
                ->whereRaw("LOWER(type_code) = 'university'")
                ->value('unit_type_id');
            if ($univTypeId) {
                $rootUnitId = DB::table('organizational_units')
                    ->where('unit_type_id', $univTypeId)
                    ->value('organizational_unit_id');
            }
        }

        if ($rootUnitId) {
            DB::table('app_roles')
                ->whereIn('default_scope_level', ['system', 'university'])
                ->update([
                    'default_scope_level' => 'university',
                    'default_scope_unit_id' => $rootUnitId,
                ]);
        }

        // 3. ربط جميع المستخدمين خارج النطاق الذاتي (بمن فيهم مدير النظام وكوادر الجامعة) بوحدات حقيقية بعلاقة 1:N
        $unitScopeMap = DB::table('organizational_units as u')
            ->join('unit_types as ut', 'u.unit_type_id', '=', 'ut.unit_type_id')
            ->pluck('ut.scope_level', 'u.organizational_unit_id')
            ->all();

        $users = DB::table('app_users')->get(['user_id', 'scope_level', 'scope_unit_id']);
        foreach ($users as $user) {
            if ($user->scope_level === 'self') {
                continue;
            }

            $targetUnitId = $user->scope_unit_id;
            if ($user->scope_level === 'system' || $user->scope_level === 'university' || empty($targetUnitId)) {
                $targetUnitId = $targetUnitId ?: $rootUnitId;
            }

            if ($targetUnitId) {
                $resolvedScope = $unitScopeMap[$targetUnitId] ?? ($user->scope_level === 'system' ? 'university' : $user->scope_level);
                if ($resolvedScope === 'system') {
                    $resolvedScope = 'university';
                }

                DB::table('app_users')
                    ->where('user_id', $user->user_id)
                    ->update([
                        'scope_unit_id' => $targetUnitId,
                        'scope_level' => $resolvedScope,
                    ]);
            }
        }

        Cache::flush();
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_roles', 'default_scope_unit_id')) {
            Schema::table('app_roles', function (Blueprint $table) {
                $table->dropForeign(['default_scope_unit_id']);
                $table->dropColumn('default_scope_unit_id');
            });
        }

        if (Schema::hasColumn('unit_types', 'scope_level')) {
            Schema::table('unit_types', function (Blueprint $table) {
                $table->dropColumn('scope_level');
            });
        }
    }
};
