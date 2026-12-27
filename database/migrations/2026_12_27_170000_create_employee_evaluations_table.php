<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employee_evaluations')) {
            return;
        }

        Schema::create('employee_evaluations', function (Blueprint $table) {
            $table->uuid('evaluation_id')->primary();
            $table->uuid('employee_id');
            $table->string('academic_year', 20);
            $table->unsignedTinyInteger('semester'); // 1 = الفصل الأول, 2 = الفصل الثاني
            $table->decimal('performance_score', 5, 2); // مستوى الأداء الوظيفي %
            $table->decimal('discipline_score', 5, 2); // مستوى الانضباط %
            $table->text('notes')->nullable();
            $table->uuid('evaluated_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('employee_id')
                ->references('employee_id')
                ->on('employees')
                ->onDelete('cascade');

            $table->foreign('evaluated_by')
                ->references('user_id')
                ->on('app_users')
                ->onDelete('set null');

            $table->unique(['employee_id', 'academic_year', 'semester'], 'uq_employee_evaluations_period');
            $table->index(['employee_id', 'academic_year', 'semester'], 'idx_employee_evaluations_emp_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_evaluations');
    }
};
