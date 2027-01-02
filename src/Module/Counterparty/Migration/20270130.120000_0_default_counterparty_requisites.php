<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Migration;

use Cycle\Migrations\Migration;

/**
 * Банковские реквизиты контрагента (множество на контрагента, одно по
 * умолчанию), перенос legacy-полей (включая неполные) и привязка выбранных
 * реквизитов к счетам, договорам и документам.
 */
class OrmDefaultCounterpartyRequisites extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.counterparty_requisites (
                    id integer NOT NULL,
                    counterparty_id bigint NOT NULL,
                    name character varying(255) NOT NULL,
                    bank_name character varying(255),
                    bank_bik character varying(32),
                    bank_account character varying(50),
                    bank_correspondent_account character varying(32),
                    is_default boolean DEFAULT false NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.counterparty_requisites_id_seq
                    AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.counterparty_requisites_id_seq OWNED BY public.counterparty_requisites.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparty_requisites ALTER COLUMN id SET DEFAULT nextval('public.counterparty_requisites_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparty_requisites
                    ADD CONSTRAINT counterparty_requisites_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.counterparty_requisites
                    ADD CONSTRAINT counterparty_requisites_foreign_counterparty_id
                    FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id)
                    ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX counterparty_requisites_index_counterparty_id
                    ON public.counterparty_requisites USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_counterparty_requisites_default
                    ON public.counterparty_requisites USING btree (counterparty_id)
                    WHERE is_default = true
            SQL,
            <<<'SQL'
                INSERT INTO public.counterparty_requisites
                    (counterparty_id, name, bank_name, bank_bik, bank_account, bank_correspondent_account, is_default, sort_order, created_at)
                SELECT
                    id, 'Основные реквизиты', bank_name, bik, account_number, correspondent_account, true, 0, NOW()
                FROM public.counterparties
                WHERE COALESCE(bank_name, '') <> ''
                   OR COALESCE(bik, '') <> ''
                   OR COALESCE(account_number, '') <> ''
                   OR COALESCE(correspondent_account, '') <> ''
                ORDER BY id
            SQL,
        ];

        foreach (['invoices', 'documents', 'contracts'] as $table) {
            $statements[] = "ALTER TABLE public.{$table} ADD COLUMN IF NOT EXISTS counterparty_requisite_id bigint";
            $statements[] = "ALTER TABLE public.{$table} ADD CONSTRAINT {$table}_foreign_counterparty_requisite_id"
                . ' FOREIGN KEY (counterparty_requisite_id) REFERENCES public.counterparty_requisites(id)'
                . ' ON UPDATE CASCADE ON DELETE SET NULL';
            $statements[] = "CREATE INDEX {$table}_index_counterparty_requisite_id"
                . " ON public.{$table} USING btree (counterparty_requisite_id)";
        }

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'documents', 'contracts'] as $table) {
            $this->database()->execute("ALTER TABLE public.{$table} DROP CONSTRAINT IF EXISTS {$table}_foreign_counterparty_requisite_id");
            $this->database()->execute("DROP INDEX IF EXISTS public.{$table}_index_counterparty_requisite_id");
            $this->database()->execute("ALTER TABLE public.{$table} DROP COLUMN IF EXISTS counterparty_requisite_id");
        }
        $this->database()->execute('DROP TABLE IF EXISTS public.counterparty_requisites CASCADE');
        $this->database()->execute('DROP SEQUENCE IF EXISTS public.counterparty_requisites_id_seq');
    }
}
