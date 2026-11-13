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
 * Модуль Inventory: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateInventory extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.products (
                    id integer NOT NULL,
                    sku character varying(64) NOT NULL,
                    name character varying(255) NOT NULL,
                    unit character varying(16) DEFAULT 'шт'::character varying NOT NULL,
                    cost_price bigint DEFAULT 0 NOT NULL,
                    sale_price bigint DEFAULT 0 NOT NULL,
                    vat_rate integer,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.stock_movements (
                    id integer NOT NULL,
                    product_id bigint NOT NULL,
                    warehouse_id bigint NOT NULL,
                    type character varying(16) NOT NULL,
                    quantity bigint NOT NULL,
                    unit_cost bigint,
                    date date NOT NULL,
                    transaction_id bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    project_id bigint
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.warehouses (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    address character varying(500),
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.products_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.stock_movements_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.warehouses_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.products_id_seq OWNED BY public.products.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.stock_movements_id_seq OWNED BY public.stock_movements.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.warehouses_id_seq OWNED BY public.warehouses.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.products ALTER COLUMN id SET DEFAULT nextval('public.products_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.stock_movements ALTER COLUMN id SET DEFAULT nextval('public.stock_movements_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.warehouses ALTER COLUMN id SET DEFAULT nextval('public.warehouses_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.products
                    ADD CONSTRAINT products_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.stock_movements
                    ADD CONSTRAINT stock_movements_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.warehouses
                    ADD CONSTRAINT warehouses_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.stock_movements
                    ADD CONSTRAINT fk_stock_movement_product FOREIGN KEY (product_id) REFERENCES public.products(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.stock_movements
                    ADD CONSTRAINT fk_stock_movement_tx FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.stock_movements
                    ADD CONSTRAINT fk_stock_movement_warehouse FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.stock_movements
                    ADD CONSTRAINT stock_movements_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX products_index_name ON public.products USING btree (name)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX products_index_sku ON public.products USING btree (sku)
            SQL,
            <<<'SQL'
                CREATE INDEX stock_movements_index_date ON public.stock_movements USING btree (date)
            SQL,
            <<<'SQL'
                CREATE INDEX stock_movements_index_product_id_6aca62eb6ff3d ON public.stock_movements USING btree (product_id)
            SQL,
            <<<'SQL'
                CREATE INDEX stock_movements_index_product_warehouse ON public.stock_movements USING btree (product_id, warehouse_id)
            SQL,
            <<<'SQL'
                CREATE INDEX stock_movements_index_project_id ON public.stock_movements USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX stock_movements_index_transaction_id_6aca62eb7e46d ON public.stock_movements USING btree (transaction_id)
            SQL,
            <<<'SQL'
                CREATE INDEX stock_movements_index_type ON public.stock_movements USING btree (type)
            SQL,
            <<<'SQL'
                CREATE INDEX stock_movements_index_warehouse_id_6aca62eb6ff5f ON public.stock_movements USING btree (warehouse_id)
            SQL,
            <<<'SQL'
                CREATE INDEX warehouses_index_name ON public.warehouses USING btree (name)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.warehouses, public.stock_movements, public.products CASCADE;
            SQL);
    }

}
