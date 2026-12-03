<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // 1. تفعيل امتداد pg_trgm للبحث الجزئي السريع في PostgreSQL
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        // 2. دالة تطبيع عربية حتمية (IMMUTABLE) لتوحيد البحث ودعم الفهارس التعبيرية GIN
        // تُوحِّد: أ إ آ ٱ -> ا ، ة -> ه ، ى -> ي ، ٠-٩ -> 0-9 ، مع إزالة التشكيل والمدّة وتقليص الفراغات
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION uas_normalize_ar(p_text TEXT)
            RETURNS TEXT
            LANGUAGE sql
            IMMUTABLE
            STRICT
            PARALLEL SAFE
            AS $$
                SELECT TRIM(
                    REGEXP_REPLACE(
                        TRANSLATE(
                            REGEXP_REPLACE(
                                LOWER(p_text),
                                '[' || CHR(1600) || CHR(1611) || '-' || CHR(1631) || CHR(1648) || ']',
                                '',
                                'g'
                            ),
                            'أإآٱةى٠١٢٣٤٥٦٧٨٩',
                            REPEAT('ا', 4) || 'هي0123456789'
                        ),
                        '\s+',
                        ' ',
                        'g'
                    )
                );
            $$;
        SQL);

        // 3. فهارس GIN Trigram على حقول البحث الرئيسية
        DB::statement('CREATE INDEX IF NOT EXISTS idx_employees_name_norm_trgm ON employees USING GIN (uas_normalize_ar(full_name_ar) gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_employees_name_trgm ON employees USING GIN (full_name_ar gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_employees_number_trgm ON employees USING GIN (employee_number gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_employees_national_id_trgm ON employees USING GIN (national_id gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_employees_phone_trgm ON employees USING GIN (phone_number gin_trgm_ops)');

        DB::statement('CREATE INDEX IF NOT EXISTS idx_documents_title_norm_trgm ON documents USING GIN (uas_normalize_ar(document_title) gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_documents_autolink_trgm ON documents USING GIN (auto_link_number gin_trgm_ops)');

        DB::statement('CREATE INDEX IF NOT EXISTS idx_decisions_num_trgm ON employee_decisions USING GIN (decision_number gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_decisions_notes_norm_trgm ON employee_decisions USING GIN (uas_normalize_ar(notes) gin_trgm_ops)');

        DB::statement('CREATE INDEX IF NOT EXISTS idx_org_units_name_norm_trgm ON organizational_units USING GIN (uas_normalize_ar(unit_name_ar) gin_trgm_ops)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS idx_org_units_name_norm_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_decisions_notes_norm_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_decisions_num_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_documents_autolink_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_documents_title_norm_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_employees_phone_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_employees_national_id_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_employees_number_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_employees_name_trgm');
        DB::statement('DROP INDEX IF EXISTS idx_employees_name_norm_trgm');
        DB::statement('DROP FUNCTION IF EXISTS uas_normalize_ar(TEXT)');
    }
};
