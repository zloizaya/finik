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

namespace App\Module\Contract\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Contract: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateContract extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.contracts (
                    id integer NOT NULL,
                    number character varying(255) DEFAULT ''::character varying NOT NULL,
                    counterparty_id bigint NOT NULL,
                    signed_at date NOT NULL,
                    valid_from date NOT NULL,
                    valid_to date,
                    amount bigint,
                    currency character varying(255) DEFAULT 'RUB'::character varying NOT NULL,
                    subject text DEFAULT ''::text NOT NULL,
                    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
                    description text,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    project_id bigint,
                    legal_entity_id bigint,
                    department_id bigint
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.contracts_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.contracts_id_seq OWNED BY public.contracts.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contracts ALTER COLUMN id SET DEFAULT nextval('public.contracts_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contracts
                    ADD CONSTRAINT contracts_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contracts
                    ADD CONSTRAINT contracts_fk_department FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contracts
                    ADD CONSTRAINT contracts_foreign_counterparty_id FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contracts
                    ADD CONSTRAINT contracts_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.contracts
                    ADD CONSTRAINT contracts_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX contracts_index_counterparty_id ON public.contracts USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX contracts_index_counterparty_number ON public.contracts USING btree (counterparty_id, number)
            SQL,
            <<<'SQL'
                CREATE INDEX contracts_index_department_id ON public.contracts USING btree (department_id)
            SQL,
            <<<'SQL'
                CREATE INDEX contracts_index_legal_entity_id ON public.contracts USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX contracts_index_project_id ON public.contracts USING btree (project_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.contracts CASCADE;
            SQL);
    }

}
