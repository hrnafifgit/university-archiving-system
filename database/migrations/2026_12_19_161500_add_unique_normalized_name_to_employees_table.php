<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_employees_full_name_ar_norm ON public.employees (uas_normalize_ar(full_name_ar))');

            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->unique('full_name_ar', 'uq_employees_full_name_ar_norm');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS public.uq_employees_full_name_ar_norm');

            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique('uq_employees_full_name_ar_norm');
        });
    }
};
