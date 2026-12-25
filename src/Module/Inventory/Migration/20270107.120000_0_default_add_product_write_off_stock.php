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
 * Признак списания товара со склада при реализации сделок.
 *
 * @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null).
 */
class OrmDefaultAddProductWriteOffStock extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(
            'ALTER TABLE public.products ADD COLUMN write_off_stock boolean DEFAULT true NOT NULL',
        );
    }

    public function down(): void
    {
        $this->database()->execute(
            'ALTER TABLE public.products DROP COLUMN IF EXISTS write_off_stock',
        );
    }
}
