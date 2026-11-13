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

namespace App\Module\Approval\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Approval: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateApproval extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.approval_requests (
                    id integer NOT NULL,
                    entity_type character varying(50) NOT NULL,
                    entity_id integer NOT NULL,
                    requested_by integer,
                    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
                    approver_id integer,
                    comment text,
                    created_at timestamp(0) without time zone NOT NULL,
                    decided_at timestamp(0) without time zone,
                    rule_id integer
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.approval_rules (
                    id integer NOT NULL,
                    entity_type character varying(50) NOT NULL,
                    threshold_amount integer NOT NULL,
                    role character varying(50) NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.approval_requests_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.approval_rules_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.approval_requests_id_seq OWNED BY public.approval_requests.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.approval_rules_id_seq OWNED BY public.approval_rules.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_requests ALTER COLUMN id SET DEFAULT nextval('public.approval_requests_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_rules ALTER COLUMN id SET DEFAULT nextval('public.approval_rules_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_requests
                    ADD CONSTRAINT approval_requests_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_rules
                    ADD CONSTRAINT approval_rules_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_requests
                    ADD CONSTRAINT fk_approval_request_rule FOREIGN KEY (rule_id) REFERENCES public.approval_rules(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX approval_requests_index_rule_id_6acb8c0cc1156 ON public.approval_requests USING btree (rule_id)
            SQL,
            <<<'SQL'
                CREATE INDEX approval_requests_index_status_entity_type_6aca62ed58a4e ON public.approval_requests USING btree (status, entity_type)
            SQL,
            <<<'SQL'
                CREATE INDEX approval_rules_index_entity_type_is_active_6aca62ecdf32b ON public.approval_rules USING btree (entity_type, is_active)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.approval_rules, public.approval_requests CASCADE;
            SQL);
    }

}
