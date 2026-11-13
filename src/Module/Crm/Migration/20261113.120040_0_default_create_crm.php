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
 * Модуль Crm: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateCrm extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.crm_events (
                    id integer NOT NULL,
                    provider character varying(20) NOT NULL,
                    external_id character varying(64) NOT NULL,
                    event_type character varying(24) NOT NULL,
                    status character varying(16) DEFAULT 'received'::character varying NOT NULL,
                    amount bigint,
                    currency character varying(3),
                    counterparty_name character varying(500),
                    counterparty_email character varying(255),
                    counterparty_phone character varying(32),
                    counterparty_inn character varying(32),
                    counterparty_id bigint,
                    scheduled_payment_id bigint,
                    deal_name character varying(500),
                    closes_at timestamp(0) without time zone,
                    message text,
                    raw_payload text,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_events_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_events_id_seq OWNED BY public.crm_events.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_events ALTER COLUMN id SET DEFAULT nextval('public.crm_events_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_events
                    ADD CONSTRAINT crm_events_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_events
                    ADD CONSTRAINT crm_events_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_events
                    ADD CONSTRAINT crm_events_fk_scheduled_payment FOREIGN KEY (scheduled_payment_id) REFERENCES public.scheduled_payments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX crm_events_index_counterparty_id ON public.crm_events USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_events_index_scheduled_payment_id_6acf59468b54f ON public.crm_events USING btree (scheduled_payment_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_events_index_status ON public.crm_events USING btree (status)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_events_unique_key ON public.crm_events USING btree (provider, external_id, event_type)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.crm_events CASCADE;
            SQL);
    }

}
