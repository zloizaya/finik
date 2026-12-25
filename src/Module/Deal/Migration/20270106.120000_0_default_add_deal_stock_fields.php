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
 * @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null).
 */
class OrmDefaultAddDealStockFields extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.deals ADD COLUMN warehouse_id bigint',
            'ALTER TABLE public.deals ADD COLUMN stock_written_off_at timestamp(0) without time zone',
            <<<'SQL'
            ALTER TABLE ONLY public.deals ADD CONSTRAINT deals_warehouse_fk FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            'CREATE INDEX deals_index_warehouse_id ON public.deals USING btree (warehouse_id)',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.deals_index_warehouse_id',
            'ALTER TABLE ONLY public.deals DROP CONSTRAINT IF EXISTS deals_warehouse_fk',
            'ALTER TABLE public.deals DROP COLUMN IF EXISTS stock_written_off_at',
            'ALTER TABLE public.deals DROP COLUMN IF EXISTS warehouse_id',
        ];
        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
