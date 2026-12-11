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

namespace App\Module\Salebot\Migration;

use Cycle\Migrations\Migration;

/**
 * Таблицы интеграции Salebot: клиенты, сообщения, журнал webhook-событий
 * и маппинг этапов Salebot → этапы сделок Finik.
 */
class OrmDefaultCreateSalebotMigration extends Migration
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
            DROP TABLE IF EXISTS public.salebot_stage_mappings CASCADE;
            DROP TABLE IF EXISTS public.salebot_messages CASCADE;
            DROP TABLE IF EXISTS public.salebot_events CASCADE;
            DROP TABLE IF EXISTS public.salebot_clients CASCADE;
            SQL);
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                CREATE TABLE public.salebot_clients (
                    id integer NOT NULL,
                    external_client_id character varying(64) NOT NULL,
                    platform_id character varying(128),
                    client_type integer,
                    group_id character varying(128),
                    name character varying(255),
                    phone character varying(32),
                    email character varying(255),
                    counterparty_id bigint,
                    contact_id bigint,
                    deal_id bigint,
                    current_funnel_stage character varying(255),
                    last_message_at timestamp(0) without time zone,
                    raw_data jsonb,
                    synced_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.salebot_clients_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.salebot_clients_id_seq OWNED BY public.salebot_clients.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_clients ALTER COLUMN id SET DEFAULT nextval('public.salebot_clients_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_clients
                    ADD CONSTRAINT salebot_clients_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX salebot_clients_unique_external ON public.salebot_clients USING btree (external_client_id)
            SQL,
            <<<'SQL'
                CREATE INDEX salebot_clients_index_phone ON public.salebot_clients USING btree (phone)
            SQL,
            <<<'SQL'
                CREATE INDEX salebot_clients_index_email ON public.salebot_clients USING btree (email)
            SQL,
            <<<'SQL'
                CREATE INDEX salebot_clients_index_counterparty ON public.salebot_clients USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX salebot_clients_index_contact ON public.salebot_clients USING btree (contact_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_clients
                    ADD CONSTRAINT salebot_clients_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_clients
                    ADD CONSTRAINT salebot_clients_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_clients
                    ADD CONSTRAINT salebot_clients_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,

            <<<'SQL'
                CREATE TABLE public.salebot_messages (
                    id integer NOT NULL,
                    client_id integer NOT NULL,
                    direction character varying(16) NOT NULL,
                    text text,
                    attachments jsonb,
                    sent_at timestamp(0) without time zone NOT NULL,
                    external_message_id character varying(64),
                    delivered boolean,
                    error_message text,
                    dedupe_key character varying(191),
                    raw_payload jsonb,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.salebot_messages_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.salebot_messages_id_seq OWNED BY public.salebot_messages.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_messages ALTER COLUMN id SET DEFAULT nextval('public.salebot_messages_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_messages
                    ADD CONSTRAINT salebot_messages_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX salebot_messages_unique_external ON public.salebot_messages USING btree (external_message_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX salebot_messages_unique_dedupe ON public.salebot_messages USING btree (dedupe_key)
            SQL,
            <<<'SQL'
                CREATE INDEX salebot_messages_index_client_sent ON public.salebot_messages USING btree (client_id, sent_at, id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_messages
                    ADD CONSTRAINT salebot_messages_fk_client FOREIGN KEY (client_id) REFERENCES public.salebot_clients(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,

            <<<'SQL'
                CREATE TABLE public.salebot_events (
                    id integer NOT NULL,
                    event_type character varying(64) NOT NULL,
                    dedupe_key character varying(191) NOT NULL,
                    payload jsonb NOT NULL,
                    status character varying(16) DEFAULT 'received'::character varying NOT NULL,
                    last_error text,
                    processed_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.salebot_events_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.salebot_events_id_seq OWNED BY public.salebot_events.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_events ALTER COLUMN id SET DEFAULT nextval('public.salebot_events_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_events
                    ADD CONSTRAINT salebot_events_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX salebot_events_unique_dedupe ON public.salebot_events USING btree (dedupe_key)
            SQL,
            <<<'SQL'
                CREATE INDEX salebot_events_index_type_status ON public.salebot_events USING btree (event_type, status)
            SQL,

            <<<'SQL'
                CREATE TABLE public.salebot_stage_mappings (
                    id integer NOT NULL,
                    salebot_funnel_id character varying(128) DEFAULT ''::character varying NOT NULL,
                    salebot_stage_id character varying(128) DEFAULT ''::character varying NOT NULL,
                    salebot_stage_name character varying(255),
                    finik_pipeline_id bigint,
                    finik_stage_id bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.salebot_stage_mappings_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.salebot_stage_mappings_id_seq OWNED BY public.salebot_stage_mappings.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_stage_mappings ALTER COLUMN id SET DEFAULT nextval('public.salebot_stage_mappings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_stage_mappings
                    ADD CONSTRAINT salebot_stage_mappings_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX salebot_stage_mappings_unique_stage ON public.salebot_stage_mappings USING btree (salebot_funnel_id, salebot_stage_id)
            SQL,
            <<<'SQL'
                CREATE INDEX salebot_stage_mappings_index_finik_stage ON public.salebot_stage_mappings USING btree (finik_stage_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_stage_mappings
                    ADD CONSTRAINT salebot_stage_mappings_fk_pipeline FOREIGN KEY (finik_pipeline_id) REFERENCES public.deal_pipelines(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.salebot_stage_mappings
                    ADD CONSTRAINT salebot_stage_mappings_fk_stage FOREIGN KEY (finik_stage_id) REFERENCES public.deal_stages(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
        ];
    }
}
