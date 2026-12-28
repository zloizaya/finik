<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateWazzupMigration extends Migration
{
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
            DROP TABLE IF EXISTS public.wazzup_message_map CASCADE;
            DROP TABLE IF EXISTS public.wazzup_channels CASCADE;
            SQL);
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                CREATE TABLE public.wazzup_channels (
                    id integer NOT NULL,
                    channel_id character varying(64) NOT NULL,
                    transport character varying(32) NOT NULL DEFAULT '',
                    name character varying(255),
                    status character varying(32) NOT NULL DEFAULT 'unknown',
                    reason text,
                    raw_payload jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.wazzup_channels_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.wazzup_channels_id_seq OWNED BY public.wazzup_channels.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.wazzup_channels ALTER COLUMN id SET DEFAULT nextval('public.wazzup_channels_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.wazzup_channels ADD CONSTRAINT wazzup_channels_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX wazzup_channels_unique_channel_id ON public.wazzup_channels USING btree (channel_id)
            SQL,
            <<<'SQL'
                CREATE TABLE public.wazzup_message_map (
                    id integer NOT NULL,
                    wazzup_message_id character varying(64),
                    imbox_message_id integer,
                    chat_id character varying(128) NOT NULL,
                    chat_type character varying(32) NOT NULL,
                    channel_id character varying(64),
                    crm_message_id character varying(128),
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.wazzup_message_map_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.wazzup_message_map_id_seq OWNED BY public.wazzup_message_map.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.wazzup_message_map ALTER COLUMN id SET DEFAULT nextval('public.wazzup_message_map_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.wazzup_message_map ADD CONSTRAINT wazzup_message_map_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX wazzup_message_map_unique_wazzup ON public.wazzup_message_map USING btree (wazzup_message_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX wazzup_message_map_unique_crm ON public.wazzup_message_map USING btree (crm_message_id)
            SQL,
            <<<'SQL'
                CREATE INDEX wazzup_message_map_index_imbox ON public.wazzup_message_map USING btree (imbox_message_id)
            SQL,
            <<<'SQL'
                CREATE INDEX wazzup_message_map_index_chat ON public.wazzup_message_map USING btree (chat_type, chat_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.wazzup_message_map
                    ADD CONSTRAINT wazzup_message_map_fk_imbox FOREIGN KEY (imbox_message_id) REFERENCES public.imbox_messages(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
        ];
    }
}
