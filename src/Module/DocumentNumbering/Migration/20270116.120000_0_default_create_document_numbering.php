<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateDocumentNumbering extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.document_numbering_settings (
                    id integer NOT NULL,
                    document_type character varying(64) NOT NULL,
                    enabled boolean DEFAULT false NOT NULL,
                    template character varying(128) NOT NULL,
                    prefix character varying(32) DEFAULT ''::character varying NOT NULL,
                    padding integer DEFAULT 4 NOT NULL,
                    start_number integer DEFAULT 1 NOT NULL,
                    reset_period character varying(16) DEFAULT 'yearly'::character varying NOT NULL,
                    separator character varying(4) DEFAULT '-'::character varying NOT NULL,
                    updated_by character varying(64),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.document_numbering_counters (
                    id integer NOT NULL,
                    document_type character varying(64) NOT NULL,
                    period_key character varying(32) NOT NULL,
                    last_number integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.document_numbering_settings_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.document_numbering_counters_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.document_numbering_settings_id_seq OWNED BY public.document_numbering_settings.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.document_numbering_counters_id_seq OWNED BY public.document_numbering_counters.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.document_numbering_settings ALTER COLUMN id SET DEFAULT nextval('public.document_numbering_settings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.document_numbering_counters ALTER COLUMN id SET DEFAULT nextval('public.document_numbering_counters_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.document_numbering_settings ADD CONSTRAINT document_numbering_settings_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.document_numbering_counters ADD CONSTRAINT document_numbering_counters_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX document_numbering_settings_document_type_uq ON public.document_numbering_settings (document_type)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX document_numbering_counters_document_type_period_uq ON public.document_numbering_counters (document_type, period_key)
            SQL,
        ];
        foreach ($statements as $sql) {
            $this->database()->execute($sql);
        }
    }

    public function down(): void
    {
        foreach ([
            'DROP TABLE IF EXISTS public.document_numbering_counters',
            'DROP TABLE IF EXISTS public.document_numbering_settings',
            'DROP SEQUENCE IF EXISTS public.document_numbering_counters_id_seq',
            'DROP SEQUENCE IF EXISTS public.document_numbering_settings_id_seq',
        ] as $sql) {
            $this->database()->execute($sql);
        }
    }
}
