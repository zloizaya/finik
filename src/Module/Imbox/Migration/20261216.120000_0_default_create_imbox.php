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

namespace App\Module\Imbox\Migration;

use Cycle\Migrations\Migration;

/**
 * Беседы, сообщения и участники imBox.
 */
class OrmDefaultCreateImboxMigration extends Migration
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
            DROP TABLE IF EXISTS public.imbox_conversation_participants CASCADE;
            DROP TABLE IF EXISTS public.imbox_messages CASCADE;
            DROP TABLE IF EXISTS public.imbox_conversations CASCADE;
            SQL);
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                CREATE TABLE public.imbox_conversations (
                    id integer NOT NULL,
                    provider character varying(16) NOT NULL DEFAULT 'amocrm',
                    channel character varying(16) NOT NULL,
                    external_conversation_id character varying(128) NOT NULL,
                    status character varying(24) NOT NULL DEFAULT 'open',
                    subject character varying(512),
                    last_message_at timestamp(0) without time zone,
                    last_message_preview text,
                    unread_count integer NOT NULL DEFAULT 0,
                    is_favorite boolean NOT NULL DEFAULT false,
                    counterparty_id bigint,
                    contact_id bigint,
                    deal_id bigint,
                    responsible_user_id bigint,
                    raw_data jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.imbox_conversations_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.imbox_conversations_id_seq OWNED BY public.imbox_conversations.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversations ALTER COLUMN id SET DEFAULT nextval('public.imbox_conversations_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversations
                    ADD CONSTRAINT imbox_conversations_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX imbox_conversations_unique_external ON public.imbox_conversations USING btree (provider, external_conversation_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversations_index_last_message_at ON public.imbox_conversations USING btree (last_message_at)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversations_index_status ON public.imbox_conversations USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversations_index_channel ON public.imbox_conversations USING btree (channel)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversations_index_favorite ON public.imbox_conversations USING btree (is_favorite)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversations_index_counterparty ON public.imbox_conversations USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversations_index_contact ON public.imbox_conversations USING btree (contact_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversations_index_deal ON public.imbox_conversations USING btree (deal_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversations_index_responsible ON public.imbox_conversations USING btree (responsible_user_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversations
                    ADD CONSTRAINT imbox_conversations_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversations
                    ADD CONSTRAINT imbox_conversations_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversations
                    ADD CONSTRAINT imbox_conversations_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversations
                    ADD CONSTRAINT imbox_conversations_fk_responsible FOREIGN KEY (responsible_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,

            <<<'SQL'
                CREATE TABLE public.imbox_messages (
                    id integer NOT NULL,
                    conversation_id integer NOT NULL,
                    external_message_id character varying(128) NOT NULL,
                    direction character varying(8) NOT NULL,
                    sender_type character varying(16) NOT NULL,
                    sender_name character varying(255),
                    sender_avatar_url text,
                    text text,
                    media_url text,
                    media_type character varying(16),
                    media_metadata jsonb,
                    delivery_status character varying(16),
                    created_at timestamp(0) without time zone NOT NULL,
                    read_at timestamp(0) without time zone,
                    raw_payload jsonb,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.imbox_messages_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.imbox_messages_id_seq OWNED BY public.imbox_messages.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_messages ALTER COLUMN id SET DEFAULT nextval('public.imbox_messages_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_messages
                    ADD CONSTRAINT imbox_messages_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX imbox_messages_unique_external ON public.imbox_messages USING btree (conversation_id, external_message_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_messages_index_conversation_created ON public.imbox_messages USING btree (conversation_id, created_at, id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_messages_index_created_at ON public.imbox_messages USING btree (created_at)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_messages
                    ADD CONSTRAINT imbox_messages_fk_conversation FOREIGN KEY (conversation_id) REFERENCES public.imbox_conversations(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,

            <<<'SQL'
                CREATE TABLE public.imbox_conversation_participants (
                    id integer NOT NULL,
                    conversation_id integer NOT NULL,
                    participant_type character varying(16) NOT NULL,
                    external_participant_id character varying(128) NOT NULL,
                    name character varying(255),
                    avatar_url text,
                    phone character varying(32),
                    email character varying(255),
                    user_id bigint,
                    contact_id bigint,
                    raw_data jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.imbox_conversation_participants_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.imbox_conversation_participants_id_seq OWNED BY public.imbox_conversation_participants.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversation_participants ALTER COLUMN id SET DEFAULT nextval('public.imbox_conversation_participants_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversation_participants
                    ADD CONSTRAINT imbox_conversation_participants_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX imbox_conversation_participants_unique_external ON public.imbox_conversation_participants USING btree (conversation_id, external_participant_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversation_participants_index_conversation ON public.imbox_conversation_participants USING btree (conversation_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversation_participants_index_user ON public.imbox_conversation_participants USING btree (user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_conversation_participants_index_contact ON public.imbox_conversation_participants USING btree (contact_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversation_participants
                    ADD CONSTRAINT imbox_conversation_participants_fk_conversation FOREIGN KEY (conversation_id) REFERENCES public.imbox_conversations(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversation_participants
                    ADD CONSTRAINT imbox_conversation_participants_fk_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_conversation_participants
                    ADD CONSTRAINT imbox_conversation_participants_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
        ];
    }
}
