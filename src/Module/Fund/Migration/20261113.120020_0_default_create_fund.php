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

namespace App\Module\Fund\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Fund: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateFund extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.fund_allocations (
                    id integer NOT NULL,
                    fund_id bigint NOT NULL,
                    date timestamp(0) without time zone NOT NULL,
                    amount bigint NOT NULL,
                    description text,
                    created_by bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    CONSTRAINT fund_allocations_check_amount CHECK ((amount <> 0))
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.funds (
                    id integer NOT NULL,
                    name character varying(150) NOT NULL,
                    description text,
                    target_amount bigint,
                    wallet_id bigint,
                    legal_entity_id bigint,
                    is_active boolean DEFAULT true NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT funds_check_target_amount CHECK (((target_amount IS NULL) OR (target_amount >= 0)))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.fund_allocations_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.funds_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.fund_allocations_id_seq OWNED BY public.fund_allocations.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.funds_id_seq OWNED BY public.funds.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fund_allocations ALTER COLUMN id SET DEFAULT nextval('public.fund_allocations_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.funds ALTER COLUMN id SET DEFAULT nextval('public.funds_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fund_allocations
                    ADD CONSTRAINT fund_allocations_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.funds
                    ADD CONSTRAINT funds_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fund_allocations
                    ADD CONSTRAINT fund_allocations_fk_created_by FOREIGN KEY (created_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fund_allocations
                    ADD CONSTRAINT fund_allocations_fk_fund FOREIGN KEY (fund_id) REFERENCES public.funds(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.funds
                    ADD CONSTRAINT funds_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.funds
                    ADD CONSTRAINT funds_fk_wallet FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX fund_allocations_index_created_by_6aef1205b6579 ON public.fund_allocations USING btree (created_by)
            SQL,
            <<<'SQL'
                CREATE INDEX fund_allocations_index_fund_date ON public.fund_allocations USING btree (fund_id, date)
            SQL,
            <<<'SQL'
                CREATE INDEX fund_allocations_index_fund_id_6aef1205ad024 ON public.fund_allocations USING btree (fund_id)
            SQL,
            <<<'SQL'
                CREATE INDEX funds_index_legal_entity_id ON public.funds USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX funds_index_wallet_id ON public.funds USING btree (wallet_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX funds_unique_name_scope ON public.funds USING btree (lower((name)::text), COALESCE(legal_entity_id, (0)::bigint))
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.funds, public.fund_allocations CASCADE;
            SQL);
    }

}
