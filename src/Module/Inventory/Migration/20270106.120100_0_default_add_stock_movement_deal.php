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
 * @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null).
 */
class OrmDefaultAddStockMovementDeal extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.stock_movements ADD COLUMN deal_id bigint',
            <<<'SQL'
            ALTER TABLE ONLY public.stock_movements ADD CONSTRAINT stock_movements_deal_fk FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            'CREATE INDEX stock_movements_index_deal_id ON public.stock_movements USING btree (deal_id)',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.stock_movements_index_deal_id',
            'ALTER TABLE ONLY public.stock_movements DROP CONSTRAINT IF EXISTS stock_movements_deal_fk',
            'ALTER TABLE public.stock_movements DROP COLUMN IF EXISTS deal_id',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
