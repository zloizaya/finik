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

namespace App\Module\Categorization\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Categorization: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateCategorization extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.categorization_rules (
                    id integer NOT NULL,
                    priority integer DEFAULT 100 NOT NULL,
                    condition text NOT NULL,
                    category_id integer NOT NULL,
                    counterparty_id integer,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone NOT NULL,
                    name character varying(120),
                    description text,
                    conditions text,
                    wallet_id integer,
                    legal_entity_id integer,
                    transaction_type character varying(10),
                    min_amount bigint,
                    max_amount bigint,
                    project_id integer
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.categorization_rules_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.categorization_rules_id_seq OWNED BY public.categorization_rules.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.categorization_rules ALTER COLUMN id SET DEFAULT nextval('public.categorization_rules_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.categorization_rules
                    ADD CONSTRAINT categorization_rules_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.categorization_rules
                    ADD CONSTRAINT categorization_rules_fk_category FOREIGN KEY (category_id) REFERENCES public.category(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.categorization_rules
                    ADD CONSTRAINT categorization_rules_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.categorization_rules
                    ADD CONSTRAINT categorization_rules_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.categorization_rules
                    ADD CONSTRAINT categorization_rules_fk_project FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.categorization_rules
                    ADD CONSTRAINT categorization_rules_fk_wallet FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX categorization_rules_index_active_priority ON public.categorization_rules USING btree (is_active, priority)
            SQL,
            <<<'SQL'
                CREATE INDEX categorization_rules_index_category_id_6aca62e7f0247 ON public.categorization_rules USING btree (category_id)
            SQL,
            <<<'SQL'
                CREATE INDEX categorization_rules_index_counterparty_id_6aca62e8064c4 ON public.categorization_rules USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX categorization_rules_index_legal_entity_id_6aca62f6a1b96 ON public.categorization_rules USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX categorization_rules_index_project_id_6aca62f6b3048 ON public.categorization_rules USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX categorization_rules_index_wallet_id_6aca62f6978d7 ON public.categorization_rules USING btree (wallet_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.categorization_rules CASCADE;
            SQL);
    }

}
