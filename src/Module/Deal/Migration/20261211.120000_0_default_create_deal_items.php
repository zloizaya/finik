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
 * Строки сделки. Сумма и НДС хранятся в копейках, количество — numeric(15,4).
 *
 * @psalm-suppress UnusedClass
 */
final class OrmDefaultCreateDealItemsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            CREATE TABLE public.deal_items (
                id integer NOT NULL,
                deal_id integer NOT NULL,
                product_id integer,
                name character varying(255) NOT NULL,
                unit character varying(16) DEFAULT 'шт'::character varying NOT NULL,
                quantity numeric(15,4) NOT NULL,
                price bigint NOT NULL,
                amount bigint NOT NULL,
                vat_rate integer,
                vat_amount bigint DEFAULT 0 NOT NULL,
                sort_order integer DEFAULT 0 NOT NULL,
                source character varying(16) DEFAULT 'manual'::character varying NOT NULL,
                external_id character varying(64),
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone,
                CONSTRAINT deal_items_quantity_positive CHECK (quantity > 0),
                CONSTRAINT deal_items_price_non_negative CHECK (price >= 0),
                CONSTRAINT deal_items_amount_non_negative CHECK (amount >= 0),
                CONSTRAINT deal_items_vat_rate_range CHECK (vat_rate IS NULL OR (vat_rate >= 0 AND vat_rate <= 100)),
                CONSTRAINT deal_items_vat_amount_non_negative CHECK (vat_amount >= 0)
            )
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE SEQUENCE public.deal_items_id_seq
                AS integer
                START WITH 1
                INCREMENT BY 1
                NO MINVALUE
                NO MAXVALUE
                CACHE 1
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER SEQUENCE public.deal_items_id_seq OWNED BY public.deal_items.id
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.deal_items ALTER COLUMN id SET DEFAULT nextval('public.deal_items_id_seq'::regclass)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.deal_items ADD CONSTRAINT deal_items_pkey PRIMARY KEY (id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE INDEX deal_items_deal_sort_idx ON public.deal_items (deal_id, sort_order, id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE UNIQUE INDEX deal_items_external_unique ON public.deal_items (deal_id, external_id) WHERE external_id IS NOT NULL
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.deal_items
                ADD CONSTRAINT deal_items_deal_fk FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON DELETE CASCADE
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.deal_items
                ADD CONSTRAINT deal_items_product_fk FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE SET NULL
        SQL);
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.deal_items CASCADE
        SQL);
    }
}
