<?php

use App\Services\EncryptionAtRestService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_employees_nat_id');
            DB::statement('DROP INDEX IF EXISTS ix_employees_phone');
            DB::statement('DROP INDEX IF EXISTS idx_employees_national_id_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_employees_phone_trgm');
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->text('national_id')->nullable()->change();
            $table->text('phone_number')->nullable()->change();
            $table->string('national_id_hash', 64)->nullable()->after('national_id');
            $table->string('phone_number_hash', 64)->nullable()->after('phone_number');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX uq_employees_nat_id_hash ON employees(national_id_hash) WHERE national_id_hash IS NOT NULL;');
            DB::statement('CREATE INDEX ix_employees_phone_hash ON employees(phone_number_hash);');
        }

        // تشفير السجلات الحالية وتوليد الفهارس العمياء (Blind Indexes)
        DB::table('employees')
            ->select('employee_id', 'national_id', 'phone_number')
            ->orderBy('employee_id')
            ->chunk(200, function ($rows) {
                foreach ($rows as $row) {
                    $updates = [];
                    if ($row->national_id !== null && trim((string) $row->national_id) !== '') {
                        $plainNat = EncryptionAtRestService::decryptString((string) $row->national_id, 'pii');
                        $updates['national_id'] = EncryptionAtRestService::encryptString($plainNat, 'pii');
                        $updates['national_id_hash'] = EncryptionAtRestService::blindIndex($plainNat, 'pii');
                    }
                    if ($row->phone_number !== null && trim((string) $row->phone_number) !== '') {
                        $plainPhone = EncryptionAtRestService::decryptString((string) $row->phone_number, 'pii');
                        $updates['phone_number'] = EncryptionAtRestService::encryptString($plainPhone, 'pii');
                        $updates['phone_number_hash'] = EncryptionAtRestService::blindIndex($plainPhone, 'pii');
                    }
                    if (! empty($updates)) {
                        DB::table('employees')->where('employee_id', $row->employee_id)->update($updates);
                    }
                }
            });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_employees_nat_id_hash');
            DB::statement('DROP INDEX IF EXISTS ix_employees_phone_hash');
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['national_id_hash', 'phone_number_hash']);
        });
    }
};
