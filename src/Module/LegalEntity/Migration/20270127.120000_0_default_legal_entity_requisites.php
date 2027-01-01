<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\LegalEntity\Migration;

use Cycle\Migrations\Migration;

/**
 * Банковские реквизиты юридического лица (множество на юрлицо, одно по
 * умолчанию) и привязка выбранных реквизитов к счетам, договорам и документам.
 */
class OrmDefaultLegalEntityRequisites extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.legal_entity_requisites (
                    id integer NOT NULL,
                    legal_entity_id bigint NOT NULL,
                    name character varying(255) NOT NULL,
                    bank_name character varying(255),
                    bank_bik character varying(9),
                    bank_account character varying(34),
                    bank_correspondent_account character varying(34),
                    is_default boolean DEFAULT false NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.legal_entity_requisites_id_seq
                    AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.legal_entity_requisites_id_seq OWNED BY public.legal_entity_requisites.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.legal_entity_requisites ALTER COLUMN id SET DEFAULT nextval('public.legal_entity_requisites_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.legal_entity_requisites
                    ADD CONSTRAINT legal_entity_requisites_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.legal_entity_requisites
                    ADD CONSTRAINT legal_entity_requisites_foreign_legal_entity_id
                    FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id)
                    ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX legal_entity_requisites_index_legal_entity_id
                    ON public.legal_entity_requisites USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_legal_entity_requisites_default
                    ON public.legal_entity_requisites USING btree (legal_entity_id)
                    WHERE is_default = true
            SQL,
            <<<'SQL'
                INSERT INTO public.legal_entity_requisites
                    (legal_entity_id, name, bank_name, bank_bik, bank_account, bank_correspondent_account, is_default, sort_order, created_at)
                SELECT
                    id, 'Основные реквизиты', bank_name, bank_bik, bank_account, bank_correspondent_account, true, 0, NOW()
                FROM public.legal_entities
                WHERE COALESCE(bank_name, '') <> ''
                   OR COALESCE(bank_bik, '') <> ''
                   OR COALESCE(bank_account, '') <> ''
                   OR COALESCE(bank_correspondent_account, '') <> ''
                ORDER BY id
            SQL,
        ];

        foreach (['invoices', 'documents', 'contracts'] as $table) {
            $statements[] = "ALTER TABLE public.{$table} ADD COLUMN IF NOT EXISTS legal_entity_requisite_id bigint";
            $statements[] = "ALTER TABLE public.{$table} ADD CONSTRAINT {$table}_foreign_legal_entity_requisite_id"
                . ' FOREIGN KEY (legal_entity_requisite_id) REFERENCES public.legal_entity_requisites(id)'
                . ' ON UPDATE CASCADE ON DELETE SET NULL';
            $statements[] = "CREATE INDEX {$table}_index_legal_entity_requisite_id"
                . " ON public.{$table} USING btree (legal_entity_requisite_id)";
        }

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'documents', 'contracts'] as $table) {
            $this->database()->execute("ALTER TABLE public.{$table} DROP CONSTRAINT IF EXISTS {$table}_foreign_legal_entity_requisite_id");
            $this->database()->execute("DROP INDEX IF EXISTS public.{$table}_index_legal_entity_requisite_id");
            $this->database()->execute("ALTER TABLE public.{$table} DROP COLUMN IF EXISTS legal_entity_requisite_id");
        }
        $this->database()->execute('DROP TABLE IF EXISTS public.legal_entity_requisites CASCADE');
        $this->database()->execute('DROP SEQUENCE IF EXISTS public.legal_entity_requisites_id_seq');
    }
}
