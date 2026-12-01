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

namespace App\Module\CrmAutomation\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль CrmAutomation: правила, справочник действий, журнал срабатываний,
 * защита run-once, черновики конструктора и журнал webhook-доставок.
 *
 * Схема создаётся сразу в финальном виде. Все межсущностные ссылки модуля —
 * скалярные id, ORM-связей нет. Обязательные ссылки удаляются каскадом,
 * необязательные (юрлицо, пользователь, job) — SET NULL. Уникальность имени
 * правила и кода действия — регистронезависимая; имя освобождается после
 * мягкого удаления.
 */
class OrmDefaultCreateCrmAutomation extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.crm_automation_rule (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    description text,
                    entity character varying(32) NOT NULL,
                    event character varying(64) NOT NULL,
                    conditions jsonb DEFAULT '[]'::jsonb NOT NULL,
                    actions jsonb DEFAULT '[]'::jsonb NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    priority integer DEFAULT 100 NOT NULL,
                    stop_on_match boolean DEFAULT false NOT NULL,
                    run_once boolean DEFAULT false NOT NULL,
                    legal_entity_id integer,
                    created_by_user_id integer NOT NULL,
                    version integer DEFAULT 1 NOT NULL,
                    target_filter jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_automation_action_type (
                    id integer NOT NULL,
                    code character varying(64) NOT NULL,
                    label character varying(255) NOT NULL,
                    params_schema jsonb DEFAULT '{}'::jsonb NOT NULL,
                    is_enabled boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_automation_log (
                    id integer NOT NULL,
                    rule_id integer NOT NULL,
                    entity character varying(32) NOT NULL,
                    entity_id integer NOT NULL,
                    event character varying(64) NOT NULL,
                    status character varying(16) NOT NULL,
                    matched_conditions boolean DEFAULT false NOT NULL,
                    actions_result jsonb DEFAULT '[]'::jsonb NOT NULL,
                    causation_chain jsonb DEFAULT '[]'::jsonb NOT NULL,
                    triggered_by_type character varying(16) NOT NULL,
                    triggered_by_user_id integer,
                    job_id integer,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_automation_run_once (
                    id integer NOT NULL,
                    rule_id integer NOT NULL,
                    entity character varying(32) NOT NULL,
                    entity_id integer NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_automation_draft (
                    id integer NOT NULL,
                    user_id integer NOT NULL,
                    legal_entity_id integer,
                    payload jsonb DEFAULT '{}'::jsonb NOT NULL,
                    updated_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.crm_automation_webhook_delivery (
                    id integer NOT NULL,
                    log_id integer NOT NULL,
                    url text NOT NULL,
                    method character varying(10) DEFAULT 'POST'::character varying NOT NULL,
                    request_headers jsonb DEFAULT '{}'::jsonb NOT NULL,
                    request_body text,
                    response_status integer,
                    response_body text,
                    attempt integer DEFAULT 1 NOT NULL,
                    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
                    error text,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_automation_rule_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_automation_action_type_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_automation_log_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_automation_run_once_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_automation_draft_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.crm_automation_webhook_delivery_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_automation_rule_id_seq OWNED BY public.crm_automation_rule.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_automation_action_type_id_seq OWNED BY public.crm_automation_action_type.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_automation_log_id_seq OWNED BY public.crm_automation_log.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_automation_run_once_id_seq OWNED BY public.crm_automation_run_once.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_automation_draft_id_seq OWNED BY public.crm_automation_draft.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.crm_automation_webhook_delivery_id_seq OWNED BY public.crm_automation_webhook_delivery.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_rule ALTER COLUMN id SET DEFAULT nextval('public.crm_automation_rule_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_action_type ALTER COLUMN id SET DEFAULT nextval('public.crm_automation_action_type_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_log ALTER COLUMN id SET DEFAULT nextval('public.crm_automation_log_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_run_once ALTER COLUMN id SET DEFAULT nextval('public.crm_automation_run_once_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_draft ALTER COLUMN id SET DEFAULT nextval('public.crm_automation_draft_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_webhook_delivery ALTER COLUMN id SET DEFAULT nextval('public.crm_automation_webhook_delivery_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_rule
                    ADD CONSTRAINT crm_automation_rule_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_action_type
                    ADD CONSTRAINT crm_automation_action_type_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_log
                    ADD CONSTRAINT crm_automation_log_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_run_once
                    ADD CONSTRAINT crm_automation_run_once_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_draft
                    ADD CONSTRAINT crm_automation_draft_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_webhook_delivery
                    ADD CONSTRAINT crm_automation_webhook_delivery_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_rule
                    ADD CONSTRAINT crm_automation_rule_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_rule
                    ADD CONSTRAINT crm_automation_rule_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_log
                    ADD CONSTRAINT crm_automation_log_fk_rule FOREIGN KEY (rule_id) REFERENCES public.crm_automation_rule(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_log
                    ADD CONSTRAINT crm_automation_log_fk_triggered_by FOREIGN KEY (triggered_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_log
                    ADD CONSTRAINT crm_automation_log_fk_job FOREIGN KEY (job_id) REFERENCES public.jobs(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_run_once
                    ADD CONSTRAINT crm_automation_run_once_fk_rule FOREIGN KEY (rule_id) REFERENCES public.crm_automation_rule(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_draft
                    ADD CONSTRAINT crm_automation_draft_fk_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_draft
                    ADD CONSTRAINT crm_automation_draft_fk_legal_entity FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_webhook_delivery
                    ADD CONSTRAINT crm_automation_webhook_delivery_fk_log FOREIGN KEY (log_id) REFERENCES public.crm_automation_log(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_rule
                    ADD CONSTRAINT crm_automation_rule_priority_check CHECK (priority >= 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_rule
                    ADD CONSTRAINT crm_automation_rule_version_check CHECK (version >= 1)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.crm_automation_webhook_delivery
                    ADD CONSTRAINT crm_automation_webhook_delivery_attempt_check CHECK (attempt >= 1)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_automation_rule_unique_name ON public.crm_automation_rule USING btree (lower((name)::text)) WHERE (deleted_at IS NULL)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_rule_index_active_priority ON public.crm_automation_rule USING btree (is_active, priority, id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_rule_index_entity_event ON public.crm_automation_rule USING btree (entity, event, is_active, priority)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_rule_index_legal_entity_id ON public.crm_automation_rule USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_rule_index_created_by_user_id ON public.crm_automation_rule USING btree (created_by_user_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_automation_action_type_unique_code ON public.crm_automation_action_type USING btree (lower((code)::text))
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_action_type_index_is_enabled ON public.crm_automation_action_type USING btree (is_enabled)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_log_index_rule_created ON public.crm_automation_log USING btree (rule_id, created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_log_index_entity_created ON public.crm_automation_log USING btree (entity, entity_id, created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_log_index_status_created ON public.crm_automation_log USING btree (status, created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_log_index_job_id ON public.crm_automation_log USING btree (job_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_log_index_triggered_by_user_id ON public.crm_automation_log USING btree (triggered_by_user_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_automation_run_once_unique_rule_entity ON public.crm_automation_run_once USING btree (rule_id, entity, entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_run_once_index_entity ON public.crm_automation_run_once USING btree (entity, entity_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX crm_automation_draft_unique_user ON public.crm_automation_draft USING btree (user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_draft_index_legal_entity_id ON public.crm_automation_draft USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_webhook_delivery_index_log_created ON public.crm_automation_webhook_delivery USING btree (log_id, created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX crm_automation_webhook_delivery_index_status_created ON public.crm_automation_webhook_delivery USING btree (status, created_at)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.crm_automation_webhook_delivery CASCADE;',
            'DROP TABLE IF EXISTS public.crm_automation_draft CASCADE;',
            'DROP TABLE IF EXISTS public.crm_automation_run_once CASCADE;',
            'DROP TABLE IF EXISTS public.crm_automation_log CASCADE;',
            'DROP TABLE IF EXISTS public.crm_automation_action_type CASCADE;',
            'DROP TABLE IF EXISTS public.crm_automation_rule CASCADE;',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
