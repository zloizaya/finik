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

namespace App\Module\Bizon365\Migration;

use Cycle\Migrations\Migration;

/**
 * Таблицы интеграции Bizon365: настройки, вебинары, зрители и заказы.
 */
class OrmDefaultCreateBizon365Migration extends Migration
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
            DROP TABLE IF EXISTS public.bizon365_orders CASCADE;
            DROP TABLE IF EXISTS public.bizon365_viewers CASCADE;
            DROP TABLE IF EXISTS public.bizon365_webinars CASCADE;
            DROP TABLE IF EXISTS public.bizon365_settings CASCADE;
            SQL);
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                CREATE TABLE public.bizon365_settings (
                    id integer NOT NULL,
                    project_id character varying(64) DEFAULT ''::character varying NOT NULL,
                    api_token_encrypted text,
                    is_enabled boolean DEFAULT false NOT NULL,
                    last_sync_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bizon365_settings_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bizon365_settings_id_seq OWNED BY public.bizon365_settings.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_settings ALTER COLUMN id SET DEFAULT nextval('public.bizon365_settings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_settings
                    ADD CONSTRAINT bizon365_settings_pkey PRIMARY KEY (id)
            SQL,

            <<<'SQL'
                CREATE TABLE public.bizon365_webinars (
                    id integer NOT NULL,
                    external_id character varying(128) NOT NULL,
                    type character varying(16) NOT NULL,
                    title character varying(512) DEFAULT ''::character varying NOT NULL,
                    started_at timestamp(0) without time zone,
                    synced_at timestamp(0) without time zone NOT NULL,
                    raw_report jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bizon365_webinars_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bizon365_webinars_id_seq OWNED BY public.bizon365_webinars.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_webinars ALTER COLUMN id SET DEFAULT nextval('public.bizon365_webinars_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_webinars
                    ADD CONSTRAINT bizon365_webinars_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX bizon365_webinars_unique_external ON public.bizon365_webinars USING btree (external_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bizon365_webinars_index_started ON public.bizon365_webinars USING btree (started_at)
            SQL,

            <<<'SQL'
                CREATE TABLE public.bizon365_viewers (
                    id integer NOT NULL,
                    webinar_id integer NOT NULL,
                    external_viewer_id character varying(128) NOT NULL,
                    email character varying(255),
                    username character varying(255),
                    phone character varying(32),
                    view_duration_seconds integer DEFAULT 0 NOT NULL,
                    finished boolean DEFAULT false NOT NULL,
                    utm_source character varying(255),
                    utm_medium character varying(255),
                    utm_campaign character varying(255),
                    utm_content character varying(255),
                    utm_term character varying(255),
                    counterparty_id bigint,
                    contact_id bigint,
                    raw_data jsonb,
                    synced_at timestamp(0) without time zone NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bizon365_viewers_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bizon365_viewers_id_seq OWNED BY public.bizon365_viewers.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_viewers ALTER COLUMN id SET DEFAULT nextval('public.bizon365_viewers_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_viewers
                    ADD CONSTRAINT bizon365_viewers_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX bizon365_viewers_unique_webinar_viewer ON public.bizon365_viewers USING btree (webinar_id, external_viewer_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bizon365_viewers_index_webinar ON public.bizon365_viewers USING btree (webinar_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bizon365_viewers_index_email ON public.bizon365_viewers USING btree (email)
            SQL,
            <<<'SQL'
                CREATE INDEX bizon365_viewers_index_phone ON public.bizon365_viewers USING btree (phone)
            SQL,
            <<<'SQL'
                CREATE INDEX bizon365_viewers_index_counterparty ON public.bizon365_viewers USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bizon365_viewers_index_contact ON public.bizon365_viewers USING btree (contact_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_viewers
                    ADD CONSTRAINT bizon365_viewers_fk_webinar FOREIGN KEY (webinar_id) REFERENCES public.bizon365_webinars(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_viewers
                    ADD CONSTRAINT bizon365_viewers_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_viewers
                    ADD CONSTRAINT bizon365_viewers_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,

            <<<'SQL'
                CREATE TABLE public.bizon365_orders (
                    id integer NOT NULL,
                    external_order_id character varying(128) NOT NULL,
                    amount_kopecks bigint DEFAULT 0 NOT NULL,
                    status character varying(32) DEFAULT ''::character varying NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    counterparty_id bigint,
                    raw_data jsonb,
                    synced_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.bizon365_orders_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.bizon365_orders_id_seq OWNED BY public.bizon365_orders.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_orders ALTER COLUMN id SET DEFAULT nextval('public.bizon365_orders_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_orders
                    ADD CONSTRAINT bizon365_orders_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX bizon365_orders_unique_external ON public.bizon365_orders USING btree (external_order_id)
            SQL,
            <<<'SQL'
                CREATE INDEX bizon365_orders_index_created ON public.bizon365_orders USING btree (created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX bizon365_orders_index_counterparty ON public.bizon365_orders USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.bizon365_orders
                    ADD CONSTRAINT bizon365_orders_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
        ];
    }
}
