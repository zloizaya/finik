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

namespace App\Module\Notification\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Notification: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateNotification extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.notification_reads (
                    id integer NOT NULL,
                    notification_id integer NOT NULL,
                    user_id integer NOT NULL,
                    read_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.notification_rules (
                    id integer NOT NULL,
                    name character varying(128) NOT NULL,
                    event character varying(64) NOT NULL,
                    conditions text,
                    channel character varying(32) DEFAULT 'in_app'::character varying NOT NULL,
                    recipients text,
                    subject character varying(255),
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.notifications (
                    id integer NOT NULL,
                    user_id integer,
                    channel character varying(32) DEFAULT 'in_app'::character varying NOT NULL,
                    event character varying(64),
                    subject character varying(255) NOT NULL,
                    body text NOT NULL,
                    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
                    recipient character varying(255),
                    dedupe_key character varying(255),
                    payload text,
                    error text,
                    sent_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.notification_reads_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.notification_rules_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.notifications_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.notification_reads_id_seq OWNED BY public.notification_reads.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.notification_rules_id_seq OWNED BY public.notification_rules.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.notifications_id_seq OWNED BY public.notifications.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.notification_reads ALTER COLUMN id SET DEFAULT nextval('public.notification_reads_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.notification_rules ALTER COLUMN id SET DEFAULT nextval('public.notification_rules_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.notifications ALTER COLUMN id SET DEFAULT nextval('public.notifications_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.notification_reads
                    ADD CONSTRAINT notification_reads_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.notification_rules
                    ADD CONSTRAINT notification_rules_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.notifications
                    ADD CONSTRAINT notifications_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.notification_reads
                    ADD CONSTRAINT notification_reads_fk_notification FOREIGN KEY (notification_id) REFERENCES public.notifications(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.notifications
                    ADD CONSTRAINT notifications_fk_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX notification_reads_index_notification_id_6aca62ee46961 ON public.notification_reads USING btree (notification_id)
            SQL,
            <<<'SQL'
                CREATE INDEX notification_reads_index_user_read ON public.notification_reads USING btree (user_id, read_at)
            SQL,
            <<<'SQL'
                CREATE INDEX notification_rules_index_event_active ON public.notification_rules USING btree (event, is_active)
            SQL,
            <<<'SQL'
                CREATE INDEX notifications_index_dedupe ON public.notifications USING btree (dedupe_key, created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX notifications_index_status_channel ON public.notifications USING btree (status, channel)
            SQL,
            <<<'SQL'
                CREATE INDEX notifications_index_user_created ON public.notifications USING btree (user_id, created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX notifications_index_user_id_6aca62e769ccf ON public.notifications USING btree (user_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_notification_reads_notification_user ON public.notification_reads USING btree (notification_id, user_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.notifications, public.notification_rules, public.notification_reads CASCADE;
            SQL);
    }

}
