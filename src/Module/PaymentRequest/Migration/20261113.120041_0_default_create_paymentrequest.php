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

namespace App\Module\PaymentRequest\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль PaymentRequest: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreatePaymentRequest extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.approval_routes (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    condition text,
                    steps text NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.approval_tokens (
                    id integer NOT NULL,
                    token character varying(64) NOT NULL,
                    request_id bigint NOT NULL,
                    approver_id bigint NOT NULL,
                    expires_at timestamp(0) without time zone NOT NULL,
                    used_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.payment_request_approvals (
                    id integer NOT NULL,
                    request_id bigint NOT NULL,
                    approver_id bigint NOT NULL,
                    "order" integer NOT NULL,
                    mode character varying(8) DEFAULT 'all'::character varying NOT NULL,
                    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
                    comment text,
                    decided_via character varying(20) DEFAULT 'web'::character varying NOT NULL,
                    decided_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.payment_requests (
                    id integer NOT NULL,
                    number character varying(64) NOT NULL,
                    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
                    amount bigint NOT NULL,
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    project_id bigint,
                    budget_id bigint,
                    counterparty_id bigint,
                    wallet_id bigint,
                    category_id bigint,
                    due_date date NOT NULL,
                    description text,
                    created_by bigint NOT NULL,
                    decided_at timestamp(0) without time zone,
                    paid_at timestamp(0) without time zone,
                    scheduled_payment_id bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.approval_routes_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.approval_tokens_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.payment_request_approvals_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.payment_requests_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.approval_routes_id_seq OWNED BY public.approval_routes.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.approval_tokens_id_seq OWNED BY public.approval_tokens.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.payment_request_approvals_id_seq OWNED BY public.payment_request_approvals.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.payment_requests_id_seq OWNED BY public.payment_requests.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_routes ALTER COLUMN id SET DEFAULT nextval('public.approval_routes_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_tokens ALTER COLUMN id SET DEFAULT nextval('public.approval_tokens_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_request_approvals ALTER COLUMN id SET DEFAULT nextval('public.payment_request_approvals_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests ALTER COLUMN id SET DEFAULT nextval('public.payment_requests_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_routes
                    ADD CONSTRAINT approval_routes_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_tokens
                    ADD CONSTRAINT approval_tokens_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_request_approvals
                    ADD CONSTRAINT payment_request_approvals_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests
                    ADD CONSTRAINT payment_requests_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_tokens
                    ADD CONSTRAINT approval_tokens_foreign_approver_id FOREIGN KEY (approver_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.approval_tokens
                    ADD CONSTRAINT approval_tokens_foreign_request_id FOREIGN KEY (request_id) REFERENCES public.payment_requests(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_request_approvals
                    ADD CONSTRAINT payment_request_approvals_foreign_approver_id FOREIGN KEY (approver_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_request_approvals
                    ADD CONSTRAINT payment_request_approvals_foreign_request_id FOREIGN KEY (request_id) REFERENCES public.payment_requests(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests
                    ADD CONSTRAINT payment_requests_foreign_budget_id FOREIGN KEY (budget_id) REFERENCES public.budget(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests
                    ADD CONSTRAINT payment_requests_foreign_category_id FOREIGN KEY (category_id) REFERENCES public.category(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests
                    ADD CONSTRAINT payment_requests_foreign_counterparty_id FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests
                    ADD CONSTRAINT payment_requests_foreign_created_by FOREIGN KEY (created_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests
                    ADD CONSTRAINT payment_requests_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests
                    ADD CONSTRAINT payment_requests_foreign_scheduled_payment_id FOREIGN KEY (scheduled_payment_id) REFERENCES public.scheduled_payments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_requests
                    ADD CONSTRAINT payment_requests_foreign_wallet_id FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX approval_routes_index_is_active ON public.approval_routes USING btree (is_active)
            SQL,
            <<<'SQL'
                CREATE INDEX approval_tokens_index_approver_id_6aca62f3b23b5 ON public.approval_tokens USING btree (approver_id)
            SQL,
            <<<'SQL'
                CREATE INDEX approval_tokens_index_request_approver ON public.approval_tokens USING btree (request_id, approver_id)
            SQL,
            <<<'SQL'
                CREATE INDEX approval_tokens_index_request_id_6aca62f3a8d68 ON public.approval_tokens USING btree (request_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_request_approvals_index_approver_id_6aca62f2b06bb ON public.payment_request_approvals USING btree (approver_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_request_approvals_index_request_id_6aca62f2a59b8 ON public.payment_request_approvals USING btree (request_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_request_approvals_index_status ON public.payment_request_approvals USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_requests_index_budget_id ON public.payment_requests USING btree (budget_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_requests_index_created_by_6aca62f1c8ed3 ON public.payment_requests USING btree (created_by)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_requests_index_project_id ON public.payment_requests USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_requests_index_status ON public.payment_requests USING btree (status)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_approval_tokens_token ON public.approval_tokens USING btree (token)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_payment_request_approvals_request_approver ON public.payment_request_approvals USING btree (request_id, approver_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_payment_requests_number ON public.payment_requests USING btree (number)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.payment_requests, public.payment_request_approvals, public.approval_tokens, public.approval_routes CASCADE;
            SQL);
    }

}
