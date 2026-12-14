<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // 1. حصرية ربط الوثيقة بكيان واحد فقط (مؤهل أو قرار أو عقد)
        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'chk_documents_exclusive_entity'
                ) THEN
                    ALTER TABLE public.documents
                        ADD CONSTRAINT chk_documents_exclusive_entity
                        CHECK (
                            (CASE WHEN qualification_id IS NOT NULL THEN 1 ELSE 0 END)
                            + (CASE WHEN decision_id IS NOT NULL THEN 1 ELSE 0 END)
                            + (CASE WHEN contract_id IS NOT NULL THEN 1 ELSE 0 END)
                            <= 1
                        );
                END IF;
            END $$;
        SQL);

        // 2. تطابق الموظف بين الوثيقة والكيان المرتبط بها (مؤهل / عقد / عضو في القرار)
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_trg_validate_document_entity_ownership()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            DECLARE
                v_owner_id UUID;
            BEGIN
                IF NEW.qualification_id IS NOT NULL THEN
                    SELECT employee_id INTO v_owner_id
                    FROM public.employee_qualifications
                    WHERE qualification_id = NEW.qualification_id;

                    IF v_owner_id IS NULL OR v_owner_id <> NEW.employee_id THEN
                        RAISE EXCEPTION 'المؤهل المرتبط بالوثيقة لا يتبع نفس الموظف.';
                    END IF;
                END IF;

                IF NEW.contract_id IS NOT NULL THEN
                    SELECT employee_id INTO v_owner_id
                    FROM public.contractor_contracts
                    WHERE contract_id = NEW.contract_id;

                    IF v_owner_id IS NULL OR v_owner_id <> NEW.employee_id THEN
                        RAISE EXCEPTION 'العقد المرتبط بالوثيقة لا يتبع نفس الموظف.';
                    END IF;
                END IF;

                IF NEW.decision_id IS NOT NULL THEN
                    IF NOT EXISTS (
                        SELECT 1
                        FROM public.employee_decision_members edm
                        WHERE edm.decision_id = NEW.decision_id
                          AND edm.employee_id = NEW.employee_id
                    ) THEN
                        RAISE EXCEPTION 'الوثيقة المرتبطة بقرار إداري يجب أن تعود لأحد الموظفين الأعضاء في هذا القرار.';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $function$;

            DROP TRIGGER IF EXISTS trg_validate_document_entity_ownership ON public.documents;
            CREATE CONSTRAINT TRIGGER trg_validate_document_entity_ownership
                AFTER INSERT OR UPDATE OF employee_id, qualification_id, decision_id, contract_id
                ON public.documents
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW
                EXECUTE FUNCTION public.fn_trg_validate_document_entity_ownership();
        SQL);

        // 3. فرادة الرقم السنوي + السنة للقرارات الإدارية + إلزامية وجود وثيقة للقرار (مؤجل لنهاية المعاملة)
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_employee_decisions_year_annual ON public.employee_decisions (decision_year, annual_number) WHERE decision_year IS NOT NULL AND annual_number IS NOT NULL');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_trg_require_document_for_decision()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            DECLARE
                v_decision_id UUID;
            BEGIN
                IF TG_TABLE_NAME = 'employee_decisions' THEN
                    v_decision_id := NEW.decision_id;
                ELSE
                    v_decision_id := OLD.decision_id;
                    IF v_decision_id IS NULL THEN
                        RETURN NULL;
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM public.employee_decisions WHERE decision_id = v_decision_id) THEN
                        RETURN NULL;
                    END IF;
                END IF;

                IF NOT EXISTS (
                    SELECT 1 FROM public.documents d WHERE d.decision_id = v_decision_id
                ) THEN
                    RAISE EXCEPTION 'لا يمكن اعتماد أو حفظ قرار إداري (%) بدون وثيقة مرفقة أو مرتبطة به.', v_decision_id;
                END IF;

                RETURN NULL;
            END;
            $function$;

            DROP TRIGGER IF EXISTS trg_require_document_for_decision ON public.employee_decisions;
            CREATE CONSTRAINT TRIGGER trg_require_document_for_decision
                AFTER INSERT ON public.employee_decisions
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW
                EXECUTE FUNCTION public.fn_trg_require_document_for_decision();

            DROP TRIGGER IF EXISTS trg_prevent_orphan_decision_on_doc_change ON public.documents;
            CREATE CONSTRAINT TRIGGER trg_prevent_orphan_decision_on_doc_change
                AFTER DELETE OR UPDATE OF decision_id ON public.documents
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW
                EXECUTE FUNCTION public.fn_trg_require_document_for_decision();
        SQL);

        // 4. إلزامية تاريخ انتهاء العقد للمتعاقد بالساعات
        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'chk_contractor_contract_end_date_required'
                ) THEN
                    ALTER TABLE public.contractor_contracts
                        ADD CONSTRAINT chk_contractor_contract_end_date_required
                        CHECK (contract_end_date IS NOT NULL);
                END IF;
            END $$;
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE public.contractor_contracts DROP CONSTRAINT IF EXISTS chk_contractor_contract_end_date_required');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_prevent_orphan_decision_on_doc_change ON public.documents');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_require_document_for_decision ON public.employee_decisions');
        DB::unprepared('DROP FUNCTION IF EXISTS public.fn_trg_require_document_for_decision()');
        DB::statement('DROP INDEX IF EXISTS public.uq_employee_decisions_year_annual');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_validate_document_entity_ownership ON public.documents');
        DB::unprepared('DROP FUNCTION IF EXISTS public.fn_trg_validate_document_entity_ownership()');
        DB::statement('ALTER TABLE public.documents DROP CONSTRAINT IF EXISTS chk_documents_exclusive_entity');
    }
};
