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

namespace App\Module\Transaction\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Transaction: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateTransaction extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.transactions (
                    created_at timestamp(0) without time zone DEFAULT now() NOT NULL,
                    updated_at timestamp(0) without time zone,
                    id integer NOT NULL,
                    type character varying(16) NOT NULL,
                    amount bigint NOT NULL,
                    date timestamp(0) without time zone NOT NULL,
                    description character varying(255),
                    vat_rate integer,
                    transfer_group_id bigint,
                    wallet_id integer NOT NULL,
                    category_id integer,
                    counterparty_id bigint,
                    deleted_at timestamp(0) without time zone,
                    to_amount bigint,
                    to_currency character varying(3),
                    rate bigint,
                    vat_included boolean DEFAULT true NOT NULL,
                    vat_amount bigint,
                    project_id bigint,
                    legal_entity_id bigint,
                    article_id bigint,
                    product_id bigint,
                    employee_id bigint,
                    department_id bigint,
                    source_type character varying(16),
                    created_by_user_id bigint,
                    bank_connection_id bigint,
                    CONSTRAINT transactions_amount_sign_check CHECK (((((type)::text = 'income'::text) AND (amount > 0)) OR (((type)::text = 'expense'::text) AND (amount > 0)) OR (((type)::text = 'transfer'::text) AND (amount <> 0))))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.transactions_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.transactions_id_seq OWNED BY public.transactions.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions ALTER COLUMN id SET DEFAULT nextval('public.transactions_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_fk_article FOREIGN KEY (article_id) REFERENCES public.articles(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_fk_department FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_foreign_category_id_6ab1338c75d21 FOREIGN KEY (category_id) REFERENCES public.category(id) ON UPDATE SET NULL ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_foreign_counterparty_id FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE SET NULL ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_foreign_wallet_id_6ab1338c75380 FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_article_id ON public.transactions USING btree (article_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_bank_connection_id ON public.transactions USING btree (bank_connection_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_category_date ON public.transactions USING btree (category_id, date)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_category_id_6ab1338c75c11 ON public.transactions USING btree (category_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_counterparty_date ON public.transactions USING btree (counterparty_id, date)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_counterparty_id ON public.transactions USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_created_by_user_id ON public.transactions USING btree (created_by_user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_date_type ON public.transactions USING btree (date, type)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_department_id ON public.transactions USING btree (department_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_employee_id ON public.transactions USING btree (employee_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_legal_entity_id_date ON public.transactions USING btree (legal_entity_id, date)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_product_id ON public.transactions USING btree (product_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_project_id ON public.transactions USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_transfer_group ON public.transactions USING btree (transfer_group_id)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_wallet_date ON public.transactions USING btree (wallet_id, date)
            SQL,
            <<<'SQL'
                CREATE INDEX transactions_index_wallet_id_6ab1338c752ae ON public.transactions USING btree (wallet_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.transactions CASCADE;
            SQL);
    }

}
