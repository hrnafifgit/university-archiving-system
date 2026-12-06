<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_roles', function (Blueprint $table) {
            if (! Schema::hasColumn('app_roles', 'default_scope_level')) {
                $table->string('default_scope_level', 20)->nullable()->after('role_name');
            }
            if (! Schema::hasColumn('app_roles', 'allowed_staff_types')) {
                $table->json('allowed_staff_types')->nullable()->after('default_scope_level');
            }
        });

        Schema::table('app_users', function (Blueprint $table) {
            if (! Schema::hasColumn('app_users', 'allowed_staff_types')) {
                $table->json('allowed_staff_types')->nullable()->after('data_domain');
            }
        });

        $roleDefaults = [
            'SUPER_ADMIN' => ['system', ['all']],
            'UNIVERSITY_LEADERSHIP' => ['university', ['all']],
            'FACULTY_ADMIN' => ['faculty', ['all']],
            'COLLEGE_DATA_ENTRY' => ['faculty', ['all']],
            'HR_MANAGER' => ['university', ['administrative']],
            'ACADEMIC_AFFAIRS_MANAGER' => ['university', ['academic']],
            'ARCHIVE_OFFICER' => ['university', ['all']],
            'LEGAL_AFFAIRS' => ['university', ['all']],
            'EMPLOYEE_SELF' => ['self', []],
        ];

        foreach ($roleDefaults as $code => [$scope, $types]) {
            DB::table('app_roles')
                ->where('role_code', $code)
                ->update([
                    'default_scope_level' => $scope,
                    'allowed_staff_types' => json_encode($types, JSON_UNESCAPED_UNICODE),
                ]);
        }

        $users = DB::table('app_users')->select(['user_id', 'data_domain', 'scope_level'])->get();
        foreach ($users as $user) {
            $types = match ($user->data_domain ?? 'all') {
                'academic', 'academic_and_contractor', 'contractor', 'dispatched' => ['academic'],
                'administrative' => ['administrative'],
                'self' => [],
                default => ['all'],
            };

            if ($user->scope_level === 'self') {
                $types = [];
            }

            DB::table('app_users')
                ->where('user_id', $user->user_id)
                ->update([
                    'allowed_staff_types' => json_encode($types, JSON_UNESCAPED_UNICODE),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('app_users', function (Blueprint $table) {
            if (Schema::hasColumn('app_users', 'allowed_staff_types')) {
                $table->dropColumn('allowed_staff_types');
            }
        });

        Schema::table('app_roles', function (Blueprint $table) {
            if (Schema::hasColumn('app_roles', 'allowed_staff_types')) {
                $table->dropColumn('allowed_staff_types');
            }
            if (Schema::hasColumn('app_roles', 'default_scope_level')) {
                $table->dropColumn('default_scope_level');
            }
        });
    }
};
