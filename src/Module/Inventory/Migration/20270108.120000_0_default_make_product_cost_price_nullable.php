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
 * Учётная себестоимость товара: null — не задана, 0 — явный ноль.
 * Легаси-нули (раньше означали «не задано») переводим в NULL.
 */
class OrmDefaultMakeProductCostPriceNullable extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(
            'ALTER TABLE public.products ALTER COLUMN cost_price DROP NOT NULL',
        );
        $this->database()->execute(
            'UPDATE public.products SET cost_price = NULL WHERE cost_price = 0',
        );
        $this->database()->execute(
            'ALTER TABLE public.products ADD CONSTRAINT products_cost_price_nonnegative CHECK (cost_price IS NULL OR cost_price >= 0)',
        );
    }

    public function down(): void
    {
        $this->database()->execute(
            'ALTER TABLE public.products DROP CONSTRAINT IF EXISTS products_cost_price_nonnegative',
        );
        $this->database()->execute(
            'UPDATE public.products SET cost_price = 0 WHERE cost_price IS NULL',
        );
        $this->database()->execute(
            'ALTER TABLE public.products ALTER COLUMN cost_price SET NOT NULL',
        );
    }
}
