<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employee_decision_members', 'is_primary')) {
            Schema::table('employee_decision_members', function (Blueprint $table) {
                $table->boolean('is_primary')->default(false);
            });
        }

        if (Schema::hasColumn('employee_decisions', 'employee_id')) {
            DB::statement('
                INSERT INTO employee_decision_members (decision_id, employee_id, is_primary)
                SELECT decision_id, employee_id, true
                FROM employee_decisions
                WHERE employee_id IS NOT NULL
                ON CONFLICT (decision_id, employee_id)
                DO UPDATE SET is_primary = true
            ');

            Schema::table('employee_decisions', function (Blueprint $table) {
                $table->dropForeign(['employee_id']);
                $table->dropColumn('employee_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('employee_decisions', 'employee_id')) {
            Schema::table('employee_decisions', function (Blueprint $table) {
                $table->uuid('employee_id')->nullable();
                $table->foreign('employee_id')->references('employee_id')->on('employees')->onDelete('cascade');
            });

            DB::statement('
                UPDATE employee_decisions d
                SET employee_id = m.employee_id
                FROM (
                    SELECT DISTINCT ON (decision_id) decision_id, employee_id
                    FROM employee_decision_members
                    ORDER BY decision_id, is_primary DESC, employee_id
                ) m
                WHERE d.decision_id = m.decision_id
            ');
        }

        if (Schema::hasColumn('employee_decision_members', 'is_primary')) {
            Schema::table('employee_decision_members', function (Blueprint $table) {
                $table->dropColumn('is_primary');
            });
        }
    }
};
