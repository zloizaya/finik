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
 * Архив звонков amoCRM. Записи разговоров добавляются отдельно в
 * `crm_amocrm_files`, здесь хранятся метаданные и ссылка на запись.
 *
 * @psalm-suppress UnusedClass
 */
final class OrmDefaultCreateCrmCallsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            CREATE TABLE public.crm_calls (
                id integer NOT NULL,
                account_id character varying(64) NOT NULL,
                amo_call_id character varying(64) NOT NULL,
                entity_type character varying(32),
                entity_id bigint,
                direction character varying(16),
                phone character varying(64),
                duration integer,
                source character varying(255),
                call_result character varying(255),
                call_status character varying(64),
                responsible_user_id bigint,
                created_by bigint,
                amo_created_at timestamp(0) without time zone,
                link text,
                raw_payload jsonb NOT NULL,
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone
            )
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE SEQUENCE public.crm_calls_id_seq
                AS integer
                START WITH 1
                INCREMENT BY 1
                NO MINVALUE
                NO MAXVALUE
                CACHE 1
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER SEQUENCE public.crm_calls_id_seq OWNED BY public.crm_calls.id
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_calls ALTER COLUMN id SET DEFAULT nextval('public.crm_calls_id_seq'::regclass)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_calls ADD CONSTRAINT crm_calls_pkey PRIMARY KEY (id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE UNIQUE INDEX crm_calls_account_call_unique ON public.crm_calls (account_id, amo_call_id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE INDEX crm_calls_entity_idx ON public.crm_calls (account_id, entity_type, entity_id)
        SQL);
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.crm_calls CASCADE
        SQL);
    }
}
