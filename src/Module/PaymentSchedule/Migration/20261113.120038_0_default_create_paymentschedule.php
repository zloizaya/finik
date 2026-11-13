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

namespace App\Module\PaymentSchedule\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль PaymentSchedule: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreatePaymentSchedule extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.scheduled_payments (
                    id integer NOT NULL,
                    due_date date NOT NULL,
                    amount bigint NOT NULL,
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    direction character varying(4) NOT NULL,
                    counterparty_id bigint,
                    contract_id bigint,
                    invoice_id bigint,
                    wallet_id bigint,
                    category_id bigint,
                    description character varying(255),
                    status character varying(16) DEFAULT 'planned'::character varying NOT NULL,
                    paid_amount bigint DEFAULT 0 NOT NULL,
                    recurring_rule_id bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    project_id bigint,
                    department_id bigint,
                    CONSTRAINT scheduled_payments_amount_nonnegative_check CHECK ((amount >= 0))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.scheduled_payments_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.scheduled_payments_id_seq OWNED BY public.scheduled_payments.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments ALTER COLUMN id SET DEFAULT nextval('public.scheduled_payments_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments
                    ADD CONSTRAINT scheduled_payments_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments
                    ADD CONSTRAINT scheduled_payments_fk_department FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments
                    ADD CONSTRAINT scheduled_payments_foreign_category_id FOREIGN KEY (category_id) REFERENCES public.category(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments
                    ADD CONSTRAINT scheduled_payments_foreign_contract_id FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments
                    ADD CONSTRAINT scheduled_payments_foreign_counterparty_id FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments
                    ADD CONSTRAINT scheduled_payments_foreign_invoice_id FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments
                    ADD CONSTRAINT scheduled_payments_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.scheduled_payments
                    ADD CONSTRAINT scheduled_payments_foreign_wallet_id FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_category_id_6aca62e10a66f ON public.scheduled_payments USING btree (category_id)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_contract_id_6aca62e0dc8e0 ON public.scheduled_payments USING btree (contract_id)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_counterparty_id_6aca62e0d17c9 ON public.scheduled_payments USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_department_id ON public.scheduled_payments USING btree (department_id)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_direction ON public.scheduled_payments USING btree (direction)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_due_date ON public.scheduled_payments USING btree (due_date)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_due_date_status ON public.scheduled_payments USING btree (due_date, status)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_invoice_id_6aca62e0e879d ON public.scheduled_payments USING btree (invoice_id)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_project_id ON public.scheduled_payments USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_status ON public.scheduled_payments USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX scheduled_payments_index_wallet_id ON public.scheduled_payments USING btree (wallet_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.scheduled_payments CASCADE;
            SQL);
    }

}
