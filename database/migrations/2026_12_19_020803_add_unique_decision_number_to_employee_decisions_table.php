<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_decisions', function (Blueprint $table) {
            $table->unique('decision_number', 'uq_employee_decisions_number');
        });
    }

    public function down(): void
    {
        Schema::table('employee_decisions', function (Blueprint $table) {
            $table->dropUnique('uq_employee_decisions_number');
        });
    }
};
