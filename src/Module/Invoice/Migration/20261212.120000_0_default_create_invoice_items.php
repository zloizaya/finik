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

namespace App\Module\Invoice\Migration;

use Cycle\Migrations\Migration;

/**
 * Строки счёта. НДС включён в сумму строки.
 *
 * @psalm-suppress UnusedClass
 */
final class OrmDefaultCreateInvoiceItemsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            CREATE TABLE public.invoice_items (
                id integer NOT NULL,
                invoice_id integer NOT NULL,
                product_id integer,
                name character varying(255) NOT NULL,
                unit character varying(16) DEFAULT 'шт'::character varying NOT NULL,
                quantity numeric(15,4) NOT NULL,
                price bigint NOT NULL,
                amount bigint NOT NULL,
                vat_rate integer,
                vat_amount bigint DEFAULT 0 NOT NULL,
                sort_order integer DEFAULT 0 NOT NULL,
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone,
                CONSTRAINT invoice_items_quantity_positive CHECK (quantity > 0),
                CONSTRAINT invoice_items_price_non_negative CHECK (price >= 0),
                CONSTRAINT invoice_items_amount_non_negative CHECK (amount >= 0),
                CONSTRAINT invoice_items_vat_rate_range CHECK (vat_rate IS NULL OR (vat_rate >= 0 AND vat_rate <= 100)),
                CONSTRAINT invoice_items_vat_amount_non_negative CHECK (vat_amount >= 0)
            )
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE SEQUENCE public.invoice_items_id_seq
                AS integer
                START WITH 1
                INCREMENT BY 1
                NO MINVALUE
                NO MAXVALUE
                CACHE 1
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER SEQUENCE public.invoice_items_id_seq OWNED BY public.invoice_items.id
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.invoice_items ALTER COLUMN id SET DEFAULT nextval('public.invoice_items_id_seq'::regclass)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.invoice_items ADD CONSTRAINT invoice_items_pkey PRIMARY KEY (id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE INDEX invoice_items_invoice_sort_idx ON public.invoice_items (invoice_id, sort_order, id)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.invoice_items
                ADD CONSTRAINT invoice_items_invoice_fk FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.invoice_items
                ADD CONSTRAINT invoice_items_product_fk FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE SET NULL
        SQL);
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.invoice_items CASCADE
        SQL);
    }
}
