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
 */
class OrmDefaultCreateStocks extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
            CREATE TABLE public.stocks (
                id integer NOT NULL,
                product_id bigint NOT NULL,
                warehouse_id bigint NOT NULL,
                quantity bigint DEFAULT 0 NOT NULL,
                reserve bigint DEFAULT 0 NOT NULL,
                min_stock bigint,
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone
            )
            SQL,
            <<<'SQL'
            CREATE SEQUENCE public.stocks_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
            ALTER SEQUENCE public.stocks_id_seq OWNED BY public.stocks.id
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stocks ALTER COLUMN id SET DEFAULT nextval('public.stocks_id_seq'::regclass)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stocks ADD CONSTRAINT stocks_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stocks ADD CONSTRAINT stocks_product_fk FOREIGN KEY (product_id) REFERENCES public.products(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stocks ADD CONSTRAINT stocks_warehouse_fk FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stocks ADD CONSTRAINT stocks_quantity_check CHECK (quantity >= 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stocks ADD CONSTRAINT stocks_reserve_check CHECK (reserve >= 0)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stocks ADD CONSTRAINT stocks_reserve_not_greater_quantity_check CHECK (reserve <= quantity)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stocks ADD CONSTRAINT stocks_min_stock_check CHECK ((min_stock IS NULL) OR (min_stock >= 0))
            SQL,
            <<<'SQL'
            CREATE UNIQUE INDEX stocks_product_warehouse_unique ON public.stocks USING btree (product_id, warehouse_id)
            SQL,
            <<<'SQL'
            CREATE INDEX stocks_index_warehouse_id ON public.stocks USING btree (warehouse_id)
            SQL,
            <<<'SQL'
            CREATE INDEX stocks_index_product_id ON public.stocks USING btree (product_id)
            SQL,
            <<<'SQL'
            INSERT INTO public.stocks (product_id, warehouse_id, quantity, reserve, created_at, updated_at)
            SELECT product_id, warehouse_id, SUM(CASE WHEN type = 'out' THEN -quantity ELSE quantity END), 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            FROM public.stock_movements
            GROUP BY product_id, warehouse_id
            HAVING SUM(CASE WHEN type = 'out' THEN -quantity ELSE quantity END) >= 0
            SQL,
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute('DROP TABLE IF EXISTS public.stocks CASCADE');
        $this->database()->execute('DROP SEQUENCE IF EXISTS public.stocks_id_seq');
    }
}
