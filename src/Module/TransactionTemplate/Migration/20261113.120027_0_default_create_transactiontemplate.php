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

namespace App\Module\TransactionTemplate\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль TransactionTemplate: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateTransactionTemplate extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.transaction_templates (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    type character varying(16) NOT NULL,
                    wallet_id bigint,
                    to_wallet_id bigint,
                    category_id bigint,
                    counterparty_id bigint,
                    project_id bigint,
                    amount bigint,
                    description text,
                    vat_rate integer,
                    vat_included boolean DEFAULT true NOT NULL,
                    created_by bigint NOT NULL,
                    legal_entity_id bigint,
                    is_shared boolean DEFAULT false NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    CONSTRAINT transaction_templates_check_amount CHECK (((amount IS NULL) OR (amount > 0))),
                    CONSTRAINT transaction_templates_check_non_transfer CHECK ((((type)::text = 'transfer'::text) OR (to_wallet_id IS NULL))),
                    CONSTRAINT transaction_templates_check_transfer CHECK ((((type)::text <> 'transfer'::text) OR ((wallet_id IS NOT NULL) AND (to_wallet_id IS NOT NULL) AND (wallet_id <> to_wallet_id)))),
                    CONSTRAINT transaction_templates_check_type CHECK (type IN ('income', 'expense', 'transfer'))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.transaction_templates_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.transaction_templates_id_seq OWNED BY public.transaction_templates.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates ALTER COLUMN id SET DEFAULT nextval('public.transaction_templates_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates
                    ADD CONSTRAINT transaction_templates_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates
                    ADD CONSTRAINT transaction_templates_fk_category FOREIGN KEY (category_id) REFERENCES public.category(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates
                    ADD CONSTRAINT transaction_templates_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates
                    ADD CONSTRAINT transaction_templates_fk_created_by FOREIGN KEY (created_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates
                    ADD CONSTRAINT transaction_templates_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates
                    ADD CONSTRAINT transaction_templates_fk_project FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates
                    ADD CONSTRAINT transaction_templates_fk_to_wallet FOREIGN KEY (to_wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transaction_templates
                    ADD CONSTRAINT transaction_templates_fk_wallet FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX transaction_templates_index_category_id_6aeee34bd8314 ON public.transaction_templates USING btree (category_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transaction_templates_index_counterparty_id_6aeee34becd0c ON public.transaction_templates USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transaction_templates_index_created_by ON public.transaction_templates USING btree (created_by)
            SQL,
            <<<'SQL'
                CREATE INDEX transaction_templates_index_legal_entity_id ON public.transaction_templates USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transaction_templates_index_project_id_6aeee34c0da04 ON public.transaction_templates USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transaction_templates_index_to_wallet_id_6aeee34bc3f9d ON public.transaction_templates USING btree (to_wallet_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transaction_templates_index_wallet_id_6aeee34bc3f77 ON public.transaction_templates USING btree (wallet_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX transaction_templates_unique_name ON public.transaction_templates USING btree (created_by, COALESCE(legal_entity_id, (0)::bigint), lower((name)::text))
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.transaction_templates CASCADE;
            SQL);
    }

}
