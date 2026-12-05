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
 * Архив истории amoCRM. Не пересекается с `crm_events`: там финансовые
 * события, здесь — аудит изменений сущностей amoCRM.
 *
 * @psalm-suppress UnusedClass
 */
final class OrmDefaultCreateCrmAmoEventsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            CREATE TABLE public.crm_amocrm_events (
                id integer NOT NULL,
                account_id character varying(64) NOT NULL,
                amo_event_id character varying(64) NOT NULL,
                type character varying(64) NOT NULL,
                entity_type character varying(32),
                entity_id bigint,
                created_by bigint,
                amo_created_at timestamp(0) without time zone,
                value_before jsonb,
                value_after jsonb,
                raw_payload jsonb NOT NULL,
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone
            )
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE SEQUENCE public.crm_amocrm_events_id_seq
                AS integer
                START WITH 1
                INCREMENT BY 1
                NO MINVALUE
                NO MAXVALUE
                CACHE 1
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER SEQUENCE public.crm_amocrm_events_id_seq OWNED BY public.crm_amocrm_events.id
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_amocrm_events ALTER COLUMN id SET DEFAULT nextval('public.crm_amocrm_events_id_seq'::regclass)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_amocrm_events ADD CONSTRAINT crm_amocrm_events_pkey PRIMARY KEY (id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE UNIQUE INDEX crm_amocrm_events_account_event_unique ON public.crm_amocrm_events (account_id, amo_event_id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE INDEX crm_amocrm_events_entity_idx ON public.crm_amocrm_events (account_id, entity_type, entity_id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE INDEX crm_amocrm_events_created_idx ON public.crm_amocrm_events (account_id, amo_created_at)
        SQL);
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.crm_amocrm_events CASCADE
        SQL);
    }
}
