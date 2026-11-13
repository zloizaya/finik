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

namespace App\Module\Tax\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Tax: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateTax extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.tax_calendar_rules (
                    id integer NOT NULL,
                    regime character varying(20) NOT NULL,
                    kind character varying(20) NOT NULL,
                    periodicity character varying(16) NOT NULL,
                    due_month_offset integer DEFAULT 1 NOT NULL,
                    due_day integer DEFAULT 28 NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    note character varying(255)
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.tax_obligations (
                    id integer NOT NULL,
                    tax_profile_id bigint,
                    kind character varying(20) NOT NULL,
                    period_start date NOT NULL,
                    period_end date NOT NULL,
                    due_date date NOT NULL,
                    amount bigint,
                    status character varying(16) DEFAULT 'planned'::character varying NOT NULL,
                    paid_at timestamp(0) without time zone,
                    transaction_id bigint,
                    note character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.tax_profiles (
                    id integer NOT NULL,
                    regime character varying(20) NOT NULL,
                    rate integer,
                    region character varying(20),
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    legal_entity_id bigint
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.tax_calendar_rules_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.tax_obligations_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.tax_profiles_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.tax_calendar_rules_id_seq OWNED BY public.tax_calendar_rules.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.tax_obligations_id_seq OWNED BY public.tax_obligations.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.tax_profiles_id_seq OWNED BY public.tax_profiles.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_calendar_rules ALTER COLUMN id SET DEFAULT nextval('public.tax_calendar_rules_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_obligations ALTER COLUMN id SET DEFAULT nextval('public.tax_obligations_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_profiles ALTER COLUMN id SET DEFAULT nextval('public.tax_profiles_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_calendar_rules
                    ADD CONSTRAINT tax_calendar_rules_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_obligations
                    ADD CONSTRAINT tax_obligations_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_profiles
                    ADD CONSTRAINT tax_profiles_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_obligations
                    ADD CONSTRAINT tax_obligations_fk_profile FOREIGN KEY (tax_profile_id) REFERENCES public.tax_profiles(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_obligations
                    ADD CONSTRAINT tax_obligations_fk_transaction FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.tax_profiles
                    ADD CONSTRAINT tax_profiles_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX tax_calendar_rules_index_regime_active ON public.tax_calendar_rules USING btree (regime, is_active)
            SQL,
            <<<'SQL'
                CREATE INDEX tax_obligations_index_due_status ON public.tax_obligations USING btree (due_date, status)
            SQL,
            <<<'SQL'
                CREATE INDEX tax_obligations_index_status ON public.tax_obligations USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX tax_obligations_index_tax_profile_id_6aedeabf4b398 ON public.tax_obligations USING btree (tax_profile_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tax_obligations_index_transaction_id_6aedeabf603e8 ON public.tax_obligations USING btree (transaction_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX tax_obligations_unique_period ON public.tax_obligations USING btree (COALESCE(tax_profile_id, (0)::bigint), kind, period_start, period_end, due_date)
            SQL,
            <<<'SQL'
                CREATE INDEX tax_profiles_index_legal_entity_id ON public.tax_profiles USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX tax_profiles_index_regime_is_active_6aca62ec6e656 ON public.tax_profiles USING btree (regime, is_active)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.tax_profiles, public.tax_obligations, public.tax_calendar_rules CASCADE;
            SQL);
    }

}
