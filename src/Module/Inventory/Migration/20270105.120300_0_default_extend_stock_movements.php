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
class OrmDefaultExtendStockMovements extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.stock_movements ADD COLUMN to_warehouse_id bigint',
            'ALTER TABLE public.stock_movements ADD COLUMN document_id bigint',
            'ALTER TABLE public.stock_movements ADD COLUMN document_number character varying(64)',
            'ALTER TABLE public.stock_movements ADD COLUMN comment text',
            <<<'SQL'
            ALTER TABLE ONLY public.stock_movements ADD CONSTRAINT stock_movements_to_warehouse_fk FOREIGN KEY (to_warehouse_id) REFERENCES public.warehouses(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
            ALTER TABLE ONLY public.stock_movements ADD CONSTRAINT stock_movements_document_fk FOREIGN KEY (document_id) REFERENCES public.documents(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            'CREATE INDEX stock_movements_index_to_warehouse_id ON public.stock_movements USING btree (to_warehouse_id)',
            'CREATE INDEX stock_movements_index_document_id ON public.stock_movements USING btree (document_id)',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.stock_movements_index_document_id',
            'DROP INDEX IF EXISTS public.stock_movements_index_to_warehouse_id',
            'ALTER TABLE ONLY public.stock_movements DROP CONSTRAINT IF EXISTS stock_movements_document_fk',
            'ALTER TABLE ONLY public.stock_movements DROP CONSTRAINT IF EXISTS stock_movements_to_warehouse_fk',
            'ALTER TABLE public.stock_movements DROP COLUMN IF EXISTS comment',
            'ALTER TABLE public.stock_movements DROP COLUMN IF EXISTS document_number',
            'ALTER TABLE public.stock_movements DROP COLUMN IF EXISTS document_id',
            'ALTER TABLE public.stock_movements DROP COLUMN IF EXISTS to_warehouse_id',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
