<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('alerts')) {
            Schema::create('alerts', function (Blueprint $table) {
                $table->uuid('alert_id')->primary();
                $table->uuid('employee_id')->nullable();
                $table->uuid('handled_by_user_id')->nullable();
                $table->string('alert_type', 50); // retirement_35y, contract_expiring, missing_mandatory_doc, permission_expiring
                $table->string('source_key', 180)->unique();
                $table->string('title', 250);
                $table->text('summary')->nullable();
                $table->date('due_date')->nullable();
                $table->string('status', 30)->default('open'); // open, in_progress, resolved, dismissed
                $table->timestampTz('created_at')->useCurrent();
                $table->timestampTz('handled_at')->nullable();

                $table->foreign('employee_id')
                    ->references('employee_id')
                    ->on('employees')
                    ->cascadeOnDelete();
                $table->foreign('handled_by_user_id')
                    ->references('user_id')
                    ->on('app_users')
                    ->nullOnDelete();

                $table->index('alert_type', 'ix_alerts_type');
                $table->index(['status', 'due_date'], 'ix_alerts_status_due');
                $table->index('employee_id', 'ix_alerts_employee');
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE alerts ALTER COLUMN alert_id SET DEFAULT gen_random_uuid();');
                DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_status CHECK (status IN ('open', 'in_progress', 'resolved', 'dismissed'));");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
