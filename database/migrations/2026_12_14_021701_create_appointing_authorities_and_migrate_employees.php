<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasTable('appointing_authorities')) {
            Schema::create('appointing_authorities', function (Blueprint $table) {
                $table->smallIncrements('appointing_authority_id');
                $table->string('name_ar', 220)->unique();
                $table->boolean('is_active')->default(true);
            });
        }

        if (! Schema::hasColumn('employees', 'appointing_authority_id')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->unsignedSmallInteger('appointing_authority_id')->nullable()->after('first_appointment_date');
                $table->foreign('appointing_authority_id')
                    ->references('appointing_authority_id')
                    ->on('appointing_authorities')
                    ->nullOnDelete();
                $table->index('appointing_authority_id', 'ix_employees_appointing_authority');
            });
        }

        // ترحيل القيم المميزة غير الفارغة من initial_appointing_entity قبل حذفه
        if (Schema::hasColumn('employees', 'initial_appointing_entity')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("
                    INSERT INTO appointing_authorities (name_ar, is_active)
                    SELECT DISTINCT TRIM(initial_appointing_entity), TRUE
                    FROM employees
                    WHERE initial_appointing_entity IS NOT NULL
                      AND TRIM(initial_appointing_entity) <> ''
                    ON CONFLICT (name_ar) DO NOTHING
                ");

                DB::statement('
                    UPDATE employees e
                    SET appointing_authority_id = aa.appointing_authority_id
                    FROM appointing_authorities aa
                    WHERE e.initial_appointing_entity IS NOT NULL
                      AND TRIM(e.initial_appointing_entity) = aa.name_ar
                      AND e.appointing_authority_id IS NULL
                ');
            } else {
                $distinctNames = DB::table('employees')
                    ->whereNotNull('initial_appointing_entity')
                    ->pluck('initial_appointing_entity')
                    ->map(fn ($v) => trim((string) $v))
                    ->filter(fn ($v) => $v !== '')
                    ->unique()
                    ->values();

                foreach ($distinctNames as $name) {
                    DB::table('appointing_authorities')->updateOrInsert(
                        ['name_ar' => $name],
                        ['is_active' => true]
                    );
                }

                $authorityMap = DB::table('appointing_authorities')->pluck('appointing_authority_id', 'name_ar');
                if ($authorityMap->isNotEmpty()) {
                    $rows = DB::table('employees')
                        ->whereNotNull('initial_appointing_entity')
                        ->whereNull('appointing_authority_id')
                        ->get(['employee_id', 'initial_appointing_entity']);

                    foreach ($rows as $row) {
                        $cleanName = trim((string) $row->initial_appointing_entity);
                        if ($cleanName !== '' && isset($authorityMap[$cleanName])) {
                            DB::table('employees')
                                ->where('employee_id', $row->employee_id)
                                ->update(['appointing_authority_id' => $authorityMap[$cleanName]]);
                        }
                    }
                }
            }

            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('initial_appointing_entity');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('employees', 'initial_appointing_entity')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('initial_appointing_entity', 220)->nullable()->after('first_appointment_date');
            });
        }

        if (Schema::hasColumn('employees', 'appointing_authority_id') && Schema::hasTable('appointing_authorities')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('
                    UPDATE employees e
                    SET initial_appointing_entity = aa.name_ar
                    FROM appointing_authorities aa
                    WHERE e.appointing_authority_id = aa.appointing_authority_id
                ');
            } else {
                $authorityNames = DB::table('appointing_authorities')->pluck('name_ar', 'appointing_authority_id');
                $rows = DB::table('employees')
                    ->whereNotNull('appointing_authority_id')
                    ->get(['employee_id', 'appointing_authority_id']);

                foreach ($rows as $row) {
                    if (isset($authorityNames[$row->appointing_authority_id])) {
                        DB::table('employees')
                            ->where('employee_id', $row->employee_id)
                            ->update(['initial_appointing_entity' => $authorityNames[$row->appointing_authority_id]]);
                    }
                }
            }

            Schema::table('employees', function (Blueprint $table) {
                $table->dropForeign(['appointing_authority_id']);
                $table->dropIndex('ix_employees_appointing_authority');
                $table->dropColumn('appointing_authority_id');
            });
        }

        Schema::dropIfExists('appointing_authorities');
    }
};
