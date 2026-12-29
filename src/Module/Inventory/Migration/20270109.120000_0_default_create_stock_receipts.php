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
 * Приёмки товаров на склад: документ, позиции и ссылка движения склада.
 */
class OrmDefaultCreateStockReceipts extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
            CREATE TABLE public.stock_receipts (
                id integer NOT NULL,
                number character varying(64) NOT NULL,
                date date NOT NULL,
                warehouse_id bigint NOT NULL,
                counterparty_id bigint,
                comment text,
                status character varying(16) DEFAULT 'draft'::character varying NOT NULL,
                total_quantity bigint DEFAULT 0 NOT NULL,
                total_amount bigint DEFAULT 0 NOT NULL,
                total_vat bigint DEFAULT 0 NOT NULL,
                created_by_id bigint,
                posted_by_id bigint,
                posted_at timestamp with time zone,
                created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
                idempotency_key character varying(128)
            )
            SQL,
            <<<'SQL'
            CREATE TABLE public.stock_receipt_items (
                id integer NOT NULL,
                receipt_id bigint NOT NULL,
                product_id bigint,
                sku character varying(64),
                name character varying(255),
                unit character varying(16) NOT NULL,
                quantity bigint NOT NULL,
                unit_cost bigint NOT NULL,
                vat_rate integer,
                amount bigint NOT NULL,
                vat_amount bigint NOT NULL,
                series character varying(128),
                expires_at date,
                position integer NOT NULL,
                created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
            )
            SQL,
            <<<'SQL'
            CREATE SEQUENCE public.stock_receipts_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
            CREATE SEQUENCE public.stock_receipt_items_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
            ALTER SEQUENCE public.stock_receipts_id_seq OWNED BY public.stock_receipts.id
            SQL,
            <<<'SQL'
            ALTER SEQUENCE public.stock_receipt_items_id_seq OWNED BY public.stock_receipt_items.id
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ALTER COLUMN id SET DEFAULT nextval('public.stock_receipts_id_seq'::regclass)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ALTER COLUMN id SET DEFAULT nextval('public.stock_receipt_items_id_seq'::regclass)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ADD CONSTRAINT stock_receipt_items_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_check_status CHECK (status IN ('draft', 'posted'))
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_check_total_quantity CHECK (total_quantity >= 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_check_total_amount CHECK (total_amount >= 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_check_total_vat CHECK (total_vat >= 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ADD CONSTRAINT stock_receipt_items_check_quantity CHECK (quantity > 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ADD CONSTRAINT stock_receipt_items_check_unit_cost CHECK (unit_cost >= 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ADD CONSTRAINT stock_receipt_items_check_vat_rate CHECK (vat_rate IS NULL OR (vat_rate >= 0 AND vat_rate <= 100))
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ADD CONSTRAINT stock_receipt_items_check_amount CHECK (amount >= 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ADD CONSTRAINT stock_receipt_items_check_vat_amount CHECK (vat_amount >= 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_warehouse_fk FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_counterparty_fk FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_created_by_fk FOREIGN KEY (created_by_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipts ADD CONSTRAINT stock_receipts_posted_by_fk FOREIGN KEY (posted_by_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ADD CONSTRAINT stock_receipt_items_receipt_fk FOREIGN KEY (receipt_id) REFERENCES public.stock_receipts(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_receipt_items ADD CONSTRAINT stock_receipt_items_product_fk FOREIGN KEY (product_id) REFERENCES public.products(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
            CREATE UNIQUE INDEX u_stock_receipts_number ON public.stock_receipts USING btree (number)
            SQL,
            <<<'SQL'
            CREATE INDEX stock_receipts_index_status ON public.stock_receipts USING btree (status)
            SQL,
            <<<'SQL'
            CREATE INDEX stock_receipts_index_warehouse_id ON public.stock_receipts USING btree (warehouse_id)
            SQL,
            <<<'SQL'
            CREATE INDEX stock_receipts_index_date ON public.stock_receipts USING btree (date)
            SQL,
            <<<'SQL'
            CREATE INDEX stock_receipts_index_counterparty_id ON public.stock_receipts USING btree (counterparty_id)
            SQL,
            <<<'SQL'
            CREATE INDEX stock_receipt_items_index_receipt_id ON public.stock_receipt_items USING btree (receipt_id)
            SQL,
            <<<'SQL'
            CREATE INDEX stock_receipt_items_index_product_id ON public.stock_receipt_items USING btree (product_id)
            SQL,
            <<<'SQL'
            ALTER TABLE public.stock_movements ADD COLUMN stock_receipt_id bigint
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_movements ADD CONSTRAINT stock_movements_stock_receipt_fk FOREIGN KEY (stock_receipt_id) REFERENCES public.stock_receipts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
            CREATE INDEX stock_movements_index_stock_receipt_id ON public.stock_movements USING btree (stock_receipt_id)
            SQL,
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.stock_movements_index_stock_receipt_id',
            'ALTER TABLE ONLY public.stock_movements DROP CONSTRAINT IF EXISTS stock_movements_stock_receipt_fk',
            'ALTER TABLE public.stock_movements DROP COLUMN IF EXISTS stock_receipt_id',
            'DROP TABLE IF EXISTS public.stock_receipt_items CASCADE',
            'DROP TABLE IF EXISTS public.stock_receipts CASCADE',
            'DROP SEQUENCE IF EXISTS public.stock_receipt_items_id_seq',
            'DROP SEQUENCE IF EXISTS public.stock_receipts_id_seq',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
