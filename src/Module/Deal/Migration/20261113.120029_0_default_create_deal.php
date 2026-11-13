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

namespace App\Module\Deal\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Deal: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateDeal extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.deal_comments (
                    id integer NOT NULL,
                    deal_id bigint NOT NULL,
                    content text NOT NULL,
                    author_id bigint,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.deal_pipelines (
                    id integer NOT NULL,
                    name character varying(128) NOT NULL,
                    is_default boolean DEFAULT false NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    auto_won_stage_id bigint,
                    auto_lost_stage_id bigint
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.deal_stages (
                    id integer NOT NULL,
                    pipeline_id bigint NOT NULL,
                    name character varying(128) NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    color character varying(16) DEFAULT '#5A7DFF'::character varying NOT NULL,
                    stage_group character varying(16) DEFAULT 'open'::character varying NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT deal_stages_stage_group_check CHECK (stage_group IN ('open', 'won', 'lost'))
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.deal_tag_links (
                    deal_id bigint NOT NULL,
                    tag_id bigint NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.deal_tags (
                    id integer NOT NULL,
                    name character varying(64) NOT NULL,
                    color character varying(16),
                    sort_order integer DEFAULT 0 NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.deal_types (
                    id integer NOT NULL,
                    name character varying(128) NOT NULL,
                    color character varying(16),
                    sort_order integer DEFAULT 0 NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.deals (
                    id integer NOT NULL,
                    external_id character varying(64),
                    title character varying(255) NOT NULL,
                    description text,
                    amount bigint DEFAULT 0 NOT NULL,
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    pipeline_id bigint NOT NULL,
                    stage_id bigint NOT NULL,
                    type_id bigint,
                    counterparty_id bigint,
                    responsible_id bigint,
                    project_id bigint,
                    contract_id bigint,
                    status character varying(16) DEFAULT 'open'::character varying NOT NULL,
                    closed_at timestamp(0) without time zone,
                    automation_paused boolean DEFAULT false NOT NULL,
                    due_date date,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    legal_entity_id bigint,
                    contact_id bigint
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.deal_comments_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.deal_pipelines_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.deal_stages_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.deal_tags_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.deal_types_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.deals_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.deal_comments_id_seq OWNED BY public.deal_comments.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.deal_pipelines_id_seq OWNED BY public.deal_pipelines.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.deal_stages_id_seq OWNED BY public.deal_stages.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.deal_tags_id_seq OWNED BY public.deal_tags.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.deal_types_id_seq OWNED BY public.deal_types.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.deals_id_seq OWNED BY public.deals.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_comments ALTER COLUMN id SET DEFAULT nextval('public.deal_comments_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_pipelines ALTER COLUMN id SET DEFAULT nextval('public.deal_pipelines_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_stages ALTER COLUMN id SET DEFAULT nextval('public.deal_stages_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_tags ALTER COLUMN id SET DEFAULT nextval('public.deal_tags_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_types ALTER COLUMN id SET DEFAULT nextval('public.deal_types_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals ALTER COLUMN id SET DEFAULT nextval('public.deals_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_comments
                    ADD CONSTRAINT deal_comments_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_pipelines
                    ADD CONSTRAINT deal_pipelines_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_stages
                    ADD CONSTRAINT deal_stages_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_tag_links
                    ADD CONSTRAINT deal_tag_links_pkey PRIMARY KEY (deal_id, tag_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_tags
                    ADD CONSTRAINT deal_tags_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_types
                    ADD CONSTRAINT deal_types_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_comments
                    ADD CONSTRAINT deal_comments_fk_author FOREIGN KEY (author_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_comments
                    ADD CONSTRAINT deal_comments_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_pipelines
                    ADD CONSTRAINT deal_pipelines_fk_auto_lost_stage FOREIGN KEY (auto_lost_stage_id) REFERENCES public.deal_stages(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_pipelines
                    ADD CONSTRAINT deal_pipelines_fk_auto_won_stage FOREIGN KEY (auto_won_stage_id) REFERENCES public.deal_stages(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_stages
                    ADD CONSTRAINT deal_stages_fk_pipeline FOREIGN KEY (pipeline_id) REFERENCES public.deal_pipelines(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_tag_links
                    ADD CONSTRAINT deal_tag_links_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_tag_links
                    ADD CONSTRAINT deal_tag_links_fk_tag FOREIGN KEY (tag_id) REFERENCES public.deal_tags(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_contract FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_currency FOREIGN KEY (currency) REFERENCES public.currencies(code) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_pipeline FOREIGN KEY (pipeline_id) REFERENCES public.deal_pipelines(id) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_project FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_responsible FOREIGN KEY (responsible_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_stage FOREIGN KEY (stage_id) REFERENCES public.deal_stages(id) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deals
                    ADD CONSTRAINT deals_fk_type FOREIGN KEY (type_id) REFERENCES public.deal_types(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX deal_comments_index_deal_created ON public.deal_comments USING btree (deal_id, created_at, id)
            SQL,
            <<<'SQL'
                CREATE INDEX deal_pipelines_index_auto_lost_stage_id ON public.deal_pipelines USING btree (auto_lost_stage_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deal_pipelines_index_auto_won_stage_id ON public.deal_pipelines USING btree (auto_won_stage_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deal_pipelines_index_sort ON public.deal_pipelines USING btree (sort_order, id)
            SQL,
            <<<'SQL'
                CREATE INDEX deal_stages_index_pipeline_sort ON public.deal_stages USING btree (pipeline_id, sort_order, id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX deal_stages_unique_pipeline_name ON public.deal_stages USING btree (pipeline_id, name)
            SQL,
            <<<'SQL'
                CREATE INDEX deal_tag_links_index_tag_deal ON public.deal_tag_links USING btree (tag_id, deal_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX deal_tags_unique_name ON public.deal_tags USING btree (name)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX deal_types_unique_name ON public.deal_types USING btree (name)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_contact_id ON public.deals USING btree (contact_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_contract_id ON public.deals USING btree (contract_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_counterparty_id ON public.deals USING btree (counterparty_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_currency ON public.deals USING btree (currency)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_deleted_at ON public.deals USING btree (deleted_at)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_due_date ON public.deals USING btree (due_date)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_legal_entity_id ON public.deals USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_pipeline_stage ON public.deals USING btree (pipeline_id, stage_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_project_id ON public.deals USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_responsible_id ON public.deals USING btree (responsible_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_status ON public.deals USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX deals_index_type_id ON public.deals USING btree (type_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX deals_unique_external_id ON public.deals USING btree (external_id) WHERE (external_id IS NOT NULL)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.deal_tag_links, public.deal_types, public.deal_tags, public.deal_stages, public.deals, public.deal_pipelines, public.deal_comments CASCADE;
            SQL);
    }

}
