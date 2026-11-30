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

namespace App\Module\Inventory\Migration;

use Cycle\Migrations\Migration;

/**
 * Заявки на закупку, строки согласования и партии закупок.
 *
 * Схема создаётся сразу в финальном виде. Суммы — копейки; количество
 * закупленного ограничено CHECK-констрейнтом `procured_quantity <= quantity`.
 */
class OrmDefaultCreatePurchaseRequests extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.purchase_requests (
                    id integer NOT NULL,
                    number character varying(64) NOT NULL,
                    status character varying(20) DEFAULT 'new'::character varying NOT NULL,
                    requested_by_user_id bigint NOT NULL,
                    department_id bigint,
                    project_id bigint,
                    priority character varying(16) DEFAULT 'normal'::character varying NOT NULL,
                    justification text,
                    total_amount bigint NOT NULL,
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    decided_by_user_id bigint,
                    decided_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.purchase_request_items (
                    id integer NOT NULL,
                    purchase_request_id bigint NOT NULL,
                    product_id bigint,
                    quantity integer NOT NULL,
                    unit character varying(16) NOT NULL,
                    estimated_unit_price bigint NOT NULL,
                    vat_rate integer,
                    total_amount bigint NOT NULL,
                    note text,
                    procured_quantity integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.purchase_request_approvals (
                    id integer NOT NULL,
                    purchase_request_id bigint NOT NULL,
                    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
                    decided_by_user_id bigint,
                    comment text,
                    decided_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.purchase_batches (
                    id integer NOT NULL,
                    number character varying(64) NOT NULL,
                    kind character varying(16) DEFAULT 'purchase'::character varying NOT NULL,
                    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
                    warehouse_id bigint,
                    desired_date date,
                    supplier_id bigint,
                    buyer_id bigint NOT NULL,
                    total_amount bigint NOT NULL,
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    notes text,
                    pdf_generated_at timestamp(0) without time zone,
                    sent_at timestamp(0) without time zone,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.purchase_batch_items (
                    id integer NOT NULL,
                    purchase_batch_id bigint NOT NULL,
                    purchase_request_item_id bigint NOT NULL,
                    product_id bigint,
                    quantity integer NOT NULL,
                    unit character varying(16) NOT NULL,
                    estimated_unit_price bigint NOT NULL,
                    vat_rate integer,
                    total_amount bigint NOT NULL,
                    note text
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.purchase_batch_requests (
                    id integer NOT NULL,
                    purchase_batch_id bigint NOT NULL,
                    purchase_request_id bigint NOT NULL,
                    included_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.purchase_requests_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.purchase_request_items_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.purchase_request_approvals_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.purchase_batches_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.purchase_batch_items_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.purchase_batch_requests_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.purchase_requests_id_seq OWNED BY public.purchase_requests.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.purchase_request_items_id_seq OWNED BY public.purchase_request_items.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.purchase_request_approvals_id_seq OWNED BY public.purchase_request_approvals.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.purchase_batches_id_seq OWNED BY public.purchase_batches.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.purchase_batch_items_id_seq OWNED BY public.purchase_batch_items.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.purchase_batch_requests_id_seq OWNED BY public.purchase_batch_requests.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests ALTER COLUMN id SET DEFAULT nextval('public.purchase_requests_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items ALTER COLUMN id SET DEFAULT nextval('public.purchase_request_items_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_approvals ALTER COLUMN id SET DEFAULT nextval('public.purchase_request_approvals_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batches ALTER COLUMN id SET DEFAULT nextval('public.purchase_batches_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items ALTER COLUMN id SET DEFAULT nextval('public.purchase_batch_items_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_requests ALTER COLUMN id SET DEFAULT nextval('public.purchase_batch_requests_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests
                    ADD CONSTRAINT purchase_requests_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items
                    ADD CONSTRAINT purchase_request_items_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_approvals
                    ADD CONSTRAINT purchase_request_approvals_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batches
                    ADD CONSTRAINT purchase_batches_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items
                    ADD CONSTRAINT purchase_batch_items_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_requests
                    ADD CONSTRAINT purchase_batch_requests_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests
                    ADD CONSTRAINT purchase_requests_check_status CHECK (status IN ('new', 'approved', 'rejected', 'in_procurement', 'closed', 'cancelled'))
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests
                    ADD CONSTRAINT purchase_requests_check_priority CHECK (priority IN ('low', 'normal', 'high', 'urgent'))
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests
                    ADD CONSTRAINT purchase_requests_check_total_amount CHECK (total_amount >= 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items
                    ADD CONSTRAINT purchase_request_items_check_quantity CHECK (quantity > 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items
                    ADD CONSTRAINT purchase_request_items_check_estimated_unit_price CHECK (estimated_unit_price >= 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items
                    ADD CONSTRAINT purchase_request_items_check_total_amount CHECK (total_amount >= 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items
                    ADD CONSTRAINT purchase_request_items_check_procured_quantity CHECK (procured_quantity >= 0 AND procured_quantity <= quantity)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items
                    ADD CONSTRAINT purchase_request_items_check_vat_rate CHECK (vat_rate IS NULL OR (vat_rate >= 0 AND vat_rate <= 100))
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_approvals
                    ADD CONSTRAINT purchase_request_approvals_check_status CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batches
                    ADD CONSTRAINT purchase_batches_check_kind CHECK (kind IN ('purchase', 'rfq'))
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batches
                    ADD CONSTRAINT purchase_batches_check_status CHECK (status IN ('draft', 'pdf_generated', 'sent', 'closed', 'cancelled'))
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batches
                    ADD CONSTRAINT purchase_batches_check_total_amount CHECK (total_amount >= 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items
                    ADD CONSTRAINT purchase_batch_items_check_quantity CHECK (quantity > 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items
                    ADD CONSTRAINT purchase_batch_items_check_estimated_unit_price CHECK (estimated_unit_price >= 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items
                    ADD CONSTRAINT purchase_batch_items_check_total_amount CHECK (total_amount >= 0)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items
                    ADD CONSTRAINT purchase_batch_items_check_vat_rate CHECK (vat_rate IS NULL OR (vat_rate >= 0 AND vat_rate <= 100))
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests
                    ADD CONSTRAINT purchase_requests_foreign_requested_by_user_id FOREIGN KEY (requested_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests
                    ADD CONSTRAINT purchase_requests_foreign_decided_by_user_id FOREIGN KEY (decided_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests
                    ADD CONSTRAINT purchase_requests_foreign_department_id FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_requests
                    ADD CONSTRAINT purchase_requests_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items
                    ADD CONSTRAINT purchase_request_items_foreign_purchase_request_id FOREIGN KEY (purchase_request_id) REFERENCES public.purchase_requests(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_items
                    ADD CONSTRAINT purchase_request_items_foreign_product_id FOREIGN KEY (product_id) REFERENCES public.products(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_approvals
                    ADD CONSTRAINT purchase_request_approvals_foreign_purchase_request_id FOREIGN KEY (purchase_request_id) REFERENCES public.purchase_requests(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_request_approvals
                    ADD CONSTRAINT purchase_request_approvals_foreign_decided_by_user_id FOREIGN KEY (decided_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batches
                    ADD CONSTRAINT purchase_batches_foreign_warehouse_id FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batches
                    ADD CONSTRAINT purchase_batches_foreign_supplier_id FOREIGN KEY (supplier_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batches
                    ADD CONSTRAINT purchase_batches_foreign_buyer_id FOREIGN KEY (buyer_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items
                    ADD CONSTRAINT purchase_batch_items_foreign_purchase_batch_id FOREIGN KEY (purchase_batch_id) REFERENCES public.purchase_batches(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items
                    ADD CONSTRAINT purchase_batch_items_foreign_purchase_request_item_id FOREIGN KEY (purchase_request_item_id) REFERENCES public.purchase_request_items(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_items
                    ADD CONSTRAINT purchase_batch_items_foreign_product_id FOREIGN KEY (product_id) REFERENCES public.products(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_requests
                    ADD CONSTRAINT purchase_batch_requests_foreign_purchase_batch_id FOREIGN KEY (purchase_batch_id) REFERENCES public.purchase_batches(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.purchase_batch_requests
                    ADD CONSTRAINT purchase_batch_requests_foreign_purchase_request_id FOREIGN KEY (purchase_request_id) REFERENCES public.purchase_requests(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_purchase_requests_number ON public.purchase_requests USING btree (number)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_requests_index_status ON public.purchase_requests USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_requests_index_requested_by_user_id ON public.purchase_requests USING btree (requested_by_user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_requests_index_department_id ON public.purchase_requests USING btree (department_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_requests_index_project_id ON public.purchase_requests USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_requests_index_decided_by_user_id ON public.purchase_requests USING btree (decided_by_user_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_request_items_index_request_id ON public.purchase_request_items USING btree (purchase_request_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_request_items_index_product_id ON public.purchase_request_items USING btree (product_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_purchase_request_approvals_request ON public.purchase_request_approvals USING btree (purchase_request_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_request_approvals_index_status ON public.purchase_request_approvals USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_request_approvals_index_decided_by_user_id ON public.purchase_request_approvals USING btree (decided_by_user_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_purchase_batches_number ON public.purchase_batches USING btree (number)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batches_index_status ON public.purchase_batches USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batches_index_warehouse_id ON public.purchase_batches USING btree (warehouse_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batches_index_supplier_id ON public.purchase_batches USING btree (supplier_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batches_index_buyer_id ON public.purchase_batches USING btree (buyer_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batches_index_desired_date ON public.purchase_batches USING btree (desired_date)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batch_items_index_batch_id ON public.purchase_batch_items USING btree (purchase_batch_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batch_items_index_request_item_id ON public.purchase_batch_items USING btree (purchase_request_item_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batch_items_index_product_id ON public.purchase_batch_items USING btree (product_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_purchase_batch_items_batch_request_item ON public.purchase_batch_items USING btree (purchase_batch_id, purchase_request_item_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batch_requests_index_batch_id ON public.purchase_batch_requests USING btree (purchase_batch_id)
            SQL,
            <<<'SQL'
                CREATE INDEX purchase_batch_requests_index_request_id ON public.purchase_batch_requests USING btree (purchase_request_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_purchase_batch_requests_batch_request ON public.purchase_batch_requests USING btree (purchase_batch_id, purchase_request_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.purchase_batch_requests, public.purchase_batch_items, public.purchase_batches, public.purchase_request_approvals, public.purchase_request_items, public.purchase_requests CASCADE;
            SQL);
    }
}
