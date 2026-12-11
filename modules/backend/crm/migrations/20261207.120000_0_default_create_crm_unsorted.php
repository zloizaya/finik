<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Crm\Migration;

use Cycle\Migrations\Migration;

/**
 * Архив неразобранного и связь с созданной сделкой Finik.
 *
 * @psalm-suppress UnusedClass
 */
final class OrmDefaultCreateCrmUnsortedMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            CREATE TABLE public.crm_unsorted (
                id integer NOT NULL,
                account_id character varying(64) NOT NULL,
                amo_unsorted_id character varying(64) NOT NULL,
                uid character varying(64),
                source_id character varying(64),
                source_type character varying(32),
                source_name character varying(255),
                category character varying(64),
                amo_pipeline_id bigint,
                title character varying(255),
                deal_id integer,
                amo_created_at timestamp(0) without time zone,
                amo_updated_at timestamp(0) without time zone,
                raw_payload jsonb NOT NULL,
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone
            )
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE SEQUENCE public.crm_unsorted_id_seq
                AS integer
                START WITH 1
                INCREMENT BY 1
                NO MINVALUE
                NO MAXVALUE
                CACHE 1
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER SEQUENCE public.crm_unsorted_id_seq OWNED BY public.crm_unsorted.id
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_unsorted ALTER COLUMN id SET DEFAULT nextval('public.crm_unsorted_id_seq'::regclass)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_unsorted ADD CONSTRAINT crm_unsorted_pkey PRIMARY KEY (id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE UNIQUE INDEX crm_unsorted_account_unsorted_unique ON public.crm_unsorted (account_id, amo_unsorted_id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE INDEX crm_unsorted_deal_idx ON public.crm_unsorted (deal_id)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_unsorted
                ADD CONSTRAINT crm_unsorted_deal_fk FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON DELETE SET NULL
        SQL);
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.crm_unsorted CASCADE
        SQL);
    }
}
