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
 * Расширение товаров полями товарного учёта МойСклад + иерархические папки.
 *
 */
class OrmDefaultAddProductInventoryFields extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
            CREATE TABLE public.product_folders (
                id integer NOT NULL,
                name character varying(255) NOT NULL,
                parent_id integer,
                external_id character varying(64),
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone
            )
            SQL,
            <<<'SQL'
            CREATE SEQUENCE public.product_folders_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1
            SQL,
            <<<'SQL'
            ALTER SEQUENCE public.product_folders_id_seq OWNED BY public.product_folders.id
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.product_folders ALTER COLUMN id SET DEFAULT nextval('public.product_folders_id_seq'::regclass)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.product_folders ADD CONSTRAINT product_folders_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.product_folders ADD CONSTRAINT product_folders_parent_fk FOREIGN KEY (parent_id) REFERENCES public.product_folders(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
            CREATE INDEX product_folders_index_parent_id ON public.product_folders USING btree (parent_id)
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN article character varying(255)
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN code character varying(64)
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN barcodes jsonb DEFAULT '[]'::jsonb NOT NULL
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN is_weighted boolean DEFAULT false NOT NULL
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN is_serial_trackable boolean DEFAULT false NOT NULL
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN tracking_type character varying(32)
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN vat_enabled boolean DEFAULT true NOT NULL
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN folder_id bigint
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN sale_prices jsonb DEFAULT '[]'::jsonb NOT NULL
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN description text
            SQL,
            <<<'SQL'
            ALTER TABLE public.products ADD COLUMN min_stock bigint
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.products ADD CONSTRAINT products_min_stock_check CHECK ((min_stock IS NULL) OR (min_stock >= 0))
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.products ADD CONSTRAINT products_tracking_type_check CHECK ((tracking_type IS NULL) OR ((tracking_type)::text = ANY (ARRAY['NOT_TRACKED'::text, 'FOOD_SUPPLEMENT'::text, 'MEDICAL_DEVICES'::text, 'PET_FOOD'::text, 'AUTO_FLUIDS'::text, 'GROCERY'::text, 'CHEMISTRY'::text])))
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.products ADD CONSTRAINT products_folder_fk FOREIGN KEY (folder_id) REFERENCES public.product_folders(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
            CREATE INDEX products_index_folder_id ON public.products USING btree (folder_id)
            SQL,
            <<<'SQL'
            CREATE INDEX products_index_code ON public.products USING btree (code)
            SQL,
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.products_index_code',
            'DROP INDEX IF EXISTS public.products_index_folder_id',
            'ALTER TABLE ONLY public.products DROP CONSTRAINT IF EXISTS products_folder_fk',
            'ALTER TABLE ONLY public.products DROP CONSTRAINT IF EXISTS products_tracking_type_check',
            'ALTER TABLE ONLY public.products DROP CONSTRAINT IF EXISTS products_min_stock_check',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS min_stock',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS description',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS sale_prices',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS folder_id',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS vat_enabled',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS tracking_type',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS is_serial_trackable',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS is_weighted',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS barcodes',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS code',
            'ALTER TABLE public.products DROP COLUMN IF EXISTS article',
            'DROP TABLE IF EXISTS public.product_folders CASCADE',
            'DROP SEQUENCE IF EXISTS public.product_folders_id_seq',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
