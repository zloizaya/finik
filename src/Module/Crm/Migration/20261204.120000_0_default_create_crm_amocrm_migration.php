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
 * Foundation for the one-time read-only amoCRM migration.
 *
 * Creates connection storage, import runs, raw extract metadata, entity
 * mappings and the mapping tables for pipelines, statuses, fields and users.
 */
class OrmDefaultCreateCrmAmocrmMigration extends Migration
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
            DROP TABLE IF EXISTS public.crm_user_mappings CASCADE;
            DROP TABLE IF EXISTS public.crm_status_mappings CASCADE;
            DROP TABLE IF EXISTS public.crm_pipeline_mappings CASCADE;
            DROP TABLE IF EXISTS public.crm_field_mappings CASCADE;
            DROP TABLE IF EXISTS public.crm_entity_mappings CASCADE;
            DROP TABLE IF EXISTS public.crm_amocrm_raw_entities CASCADE;
            DROP TABLE IF EXISTS public.crm_amocrm_import_runs CASCADE;
            DROP TABLE IF EXISTS public.crm_amocrm_credentials CASCADE;
            SQL);
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                CREATE TABLE public.crm_amocrm_credentials (
                    id integer NOT NULL,
                    account_id character varying(64),
                    subdomain character varying(255) NOT NULL,
                    token_encrypted text NOT NULL,
                    token_mask character varying(32) NOT NULL,
                    status character varying(16) DEFAULT 'connected'::character varying NOT NULL,
                    last_checked_at timestamp(0) without time zone,
                    last_error text,
                    created_by bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_amocrm_credentials_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_amocrm_credentials_id_seq OWNED BY public.crm_amocrm_credentials.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_amocrm_credentials ALTER COLUMN id SET DEFAULT nextval('public.crm_amocrm_credentials_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_amocrm_credentials
                    ADD CONSTRAINT crm_amocrm_credentials_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_amocrm_credentials_unique_subdomain ON public.crm_amocrm_credentials USING btree (subdomain)
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_amocrm_import_runs (
                    id integer NOT NULL,
                    phase character varying(16) NOT NULL,
                    entity_type character varying(32) NOT NULL,
                    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
                    cursor character varying(255),
                    extracted_count integer DEFAULT 0 NOT NULL,
                    loaded_count integer DEFAULT 0 NOT NULL,
                    skipped_count integer DEFAULT 0 NOT NULL,
                    failed_count integer DEFAULT 0 NOT NULL,
                    options jsonb,
                    last_error text,
                    started_at timestamp(0) without time zone,
                    finished_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_amocrm_import_runs_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_amocrm_import_runs_id_seq OWNED BY public.crm_amocrm_import_runs.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_amocrm_import_runs ALTER COLUMN id SET DEFAULT nextval('public.crm_amocrm_import_runs_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_amocrm_import_runs
                    ADD CONSTRAINT crm_amocrm_import_runs_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_amocrm_import_runs_index_entity_type ON public.crm_amocrm_import_runs USING btree (entity_type, phase)
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_amocrm_raw_entities (
                    id integer NOT NULL,
                    account_id character varying(64) NOT NULL,
                    entity_type character varying(32) NOT NULL,
                    amo_id character varying(64) NOT NULL,
                    storage_path character varying(1024) NOT NULL,
                    payload_hash character(64) NOT NULL,
                    amo_updated_at timestamp(0) without time zone,
                    extracted_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_amocrm_raw_entities_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_amocrm_raw_entities_id_seq OWNED BY public.crm_amocrm_raw_entities.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_amocrm_raw_entities ALTER COLUMN id SET DEFAULT nextval('public.crm_amocrm_raw_entities_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_amocrm_raw_entities
                    ADD CONSTRAINT crm_amocrm_raw_entities_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_amocrm_raw_entities_unique ON public.crm_amocrm_raw_entities USING btree (account_id, entity_type, amo_id)
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_entity_mappings (
                    id integer NOT NULL,
                    provider character varying(20) DEFAULT 'amocrm'::character varying NOT NULL,
                    account_id character varying(64) NOT NULL,
                    finik_entity_type character varying(32) NOT NULL,
                    finik_entity_id bigint NOT NULL,
                    amo_entity_type character varying(32) NOT NULL,
                    amo_entity_id character varying(64) NOT NULL,
                    import_run_id integer,
                    last_synced_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_entity_mappings_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_entity_mappings_id_seq OWNED BY public.crm_entity_mappings.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_entity_mappings ALTER COLUMN id SET DEFAULT nextval('public.crm_entity_mappings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_entity_mappings
                    ADD CONSTRAINT crm_entity_mappings_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_entity_mappings
                    ADD CONSTRAINT crm_entity_mappings_fk_import_run FOREIGN KEY (import_run_id) REFERENCES public.crm_amocrm_import_runs(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_entity_mappings_unique_finik ON public.crm_entity_mappings USING btree (provider, account_id, finik_entity_type, finik_entity_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_entity_mappings_unique_amo ON public.crm_entity_mappings USING btree (provider, account_id, amo_entity_type, amo_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_entity_mappings_index_amo_entity ON public.crm_entity_mappings USING btree (amo_entity_type, amo_entity_id)
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_field_mappings (
                    id integer NOT NULL,
                    account_id character varying(64) NOT NULL,
                    entity_type character varying(32) NOT NULL,
                    finik_field_code character varying(100),
                    amo_field_id bigint NOT NULL,
                    amo_field_type character varying(50) NOT NULL,
                    settings jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_field_mappings_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_field_mappings_id_seq OWNED BY public.crm_field_mappings.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_field_mappings ALTER COLUMN id SET DEFAULT nextval('public.crm_field_mappings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_field_mappings
                    ADD CONSTRAINT crm_field_mappings_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_field_mappings_unique_amo ON public.crm_field_mappings USING btree (account_id, entity_type, amo_field_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_field_mappings_index_finik_code ON public.crm_field_mappings USING btree (entity_type, finik_field_code)
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_pipeline_mappings (
                    id integer NOT NULL,
                    account_id character varying(64) NOT NULL,
                    amo_pipeline_id bigint NOT NULL,
                    finik_pipeline_id bigint,
                    name character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_pipeline_mappings_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_pipeline_mappings_id_seq OWNED BY public.crm_pipeline_mappings.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_pipeline_mappings ALTER COLUMN id SET DEFAULT nextval('public.crm_pipeline_mappings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_pipeline_mappings
                    ADD CONSTRAINT crm_pipeline_mappings_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_pipeline_mappings
                    ADD CONSTRAINT crm_pipeline_mappings_fk_pipeline FOREIGN KEY (finik_pipeline_id) REFERENCES public.deal_pipelines(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_pipeline_mappings_unique_amo ON public.crm_pipeline_mappings USING btree (account_id, amo_pipeline_id)
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_status_mappings (
                    id integer NOT NULL,
                    account_id character varying(64) NOT NULL,
                    amo_pipeline_id bigint NOT NULL,
                    amo_status_id bigint NOT NULL,
                    finik_stage_id bigint,
                    name character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_status_mappings_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_status_mappings_id_seq OWNED BY public.crm_status_mappings.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_status_mappings ALTER COLUMN id SET DEFAULT nextval('public.crm_status_mappings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_status_mappings
                    ADD CONSTRAINT crm_status_mappings_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_status_mappings
                    ADD CONSTRAINT crm_status_mappings_fk_stage FOREIGN KEY (finik_stage_id) REFERENCES public.deal_stages(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_status_mappings_unique_amo ON public.crm_status_mappings USING btree (account_id, amo_status_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_status_mappings_index_pipeline ON public.crm_status_mappings USING btree (amo_pipeline_id)
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_user_mappings (
                    id integer NOT NULL,
                    account_id character varying(64) NOT NULL,
                    amo_user_id bigint NOT NULL,
                    finik_user_id bigint,
                    amo_name character varying(255),
                    amo_email character varying(255),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_user_mappings_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_user_mappings_id_seq OWNED BY public.crm_user_mappings.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_user_mappings ALTER COLUMN id SET DEFAULT nextval('public.crm_user_mappings_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_user_mappings
                    ADD CONSTRAINT crm_user_mappings_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_user_mappings
                    ADD CONSTRAINT crm_user_mappings_fk_user FOREIGN KEY (finik_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_user_mappings_unique_amo ON public.crm_user_mappings USING btree (account_id, amo_user_id)
            SQL,
        ];
    }
}
