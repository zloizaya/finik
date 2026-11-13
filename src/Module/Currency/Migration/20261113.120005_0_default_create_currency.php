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

namespace App\Module\Currency\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Currency: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateCurrency extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.currencies (
                    code character varying(3) NOT NULL,
                    name character varying(128) NOT NULL,
                    symbol character varying(8),
                    minor_units smallint DEFAULT 2 NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT currencies_minor_units_check CHECK (((minor_units >= 0) AND (minor_units <= 4)))
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.currency_rates (
                    id integer NOT NULL,
                    currency character varying(3) NOT NULL,
                    base_currency character varying(3) NOT NULL,
                    rate bigint NOT NULL,
                    rate_date date NOT NULL,
                    source character varying(32) DEFAULT 'manual'::character varying NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT currency_rates_rate_positive_check CHECK ((rate > 0))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.currency_rates_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.currency_rates_id_seq OWNED BY public.currency_rates.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.currency_rates ALTER COLUMN id SET DEFAULT nextval('public.currency_rates_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.currencies
                    ADD CONSTRAINT currencies_pkey PRIMARY KEY (code)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.currency_rates
                    ADD CONSTRAINT currency_rates_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.currency_rates
                    ADD CONSTRAINT currency_rates_fk_base_currency FOREIGN KEY (base_currency) REFERENCES public.currencies(code) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.currency_rates
                    ADD CONSTRAINT currency_rates_fk_currency FOREIGN KEY (currency) REFERENCES public.currencies(code) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                CREATE INDEX currency_rates_index_base_date ON public.currency_rates USING btree (base_currency, rate_date)
            SQL,
            <<<'SQL'
                CREATE INDEX currency_rates_index_currency_date ON public.currency_rates USING btree (currency, rate_date)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX currency_rates_index_pair_date ON public.currency_rates USING btree (currency, base_currency, rate_date)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.currency_rates, public.currencies CASCADE;
            SQL);
    }

}
