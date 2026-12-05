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

namespace App\Module\Uis\Migration;

use Cycle\Migrations\Migration;

/**
 * Настройки интеграции UIS и журнал звонков.
 */
class OrmDefaultCreateUisMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        foreach ($this->statements() as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.uis_call_logs CASCADE;
            DROP TABLE IF EXISTS public.uis_settings CASCADE;
            SQL);
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                CREATE TABLE public.uis_settings (
                    id integer NOT NULL,
                    access_token_encrypted text,
                    api_endpoint character varying(512) NOT NULL DEFAULT '',
                    webhook_secret text,
                    is_enabled boolean NOT NULL DEFAULT false,
                    employee_map jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.uis_settings_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.uis_settings_id_seq OWNED BY public.uis_settings.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.uis_settings ALTER COLUMN id SET DEFAULT nextval('public.uis_settings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.uis_settings
                    ADD CONSTRAINT uis_settings_pkey PRIMARY KEY (id)
            SQL,

            <<<'SQL'
                CREATE TABLE public.uis_call_logs (
                    id integer NOT NULL,
                    external_call_id character varying(128) NOT NULL,
                    direction character varying(8) NOT NULL,
                    from_number character varying(32),
                    to_number character varying(32),
                    status character varying(32) NOT NULL DEFAULT '',
                    started_at timestamp(0) without time zone,
                    ended_at timestamp(0) without time zone,
                    duration_seconds integer NOT NULL DEFAULT 0,
                    recording_url text,
                    counterparty_id bigint,
                    contact_id bigint,
                    deal_id bigint,
                    employee_user_id bigint,
                    raw_payload jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.uis_call_logs_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.uis_call_logs_id_seq OWNED BY public.uis_call_logs.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.uis_call_logs ALTER COLUMN id SET DEFAULT nextval('public.uis_call_logs_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.uis_call_logs
                    ADD CONSTRAINT uis_call_logs_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX uis_call_logs_unique_external ON public.uis_call_logs USING btree (external_call_id)
            SQL,
            <<<'SQL'
                CREATE INDEX uis_call_logs_index_started_at ON public.uis_call_logs USING btree (started_at)
            SQL,
            <<<'SQL'
                CREATE INDEX uis_call_logs_index_counterparty ON public.uis_call_logs USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX uis_call_logs_index_contact ON public.uis_call_logs USING btree (contact_id)
            SQL,
            <<<'SQL'
                CREATE INDEX uis_call_logs_index_deal ON public.uis_call_logs USING btree (deal_id)
            SQL,
            <<<'SQL'
                CREATE INDEX uis_call_logs_index_employee ON public.uis_call_logs USING btree (employee_user_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.uis_call_logs
                    ADD CONSTRAINT uis_call_logs_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.uis_call_logs
                    ADD CONSTRAINT uis_call_logs_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.uis_call_logs
                    ADD CONSTRAINT uis_call_logs_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.uis_call_logs
                    ADD CONSTRAINT uis_call_logs_fk_employee FOREIGN KEY (employee_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
        ];
    }
}
