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

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Курсы валют (Этап F1).
 *
 * Курс хранится в минорных единицах базовой валюты на 1 единицу котируемой
 * (1 USD = 92.50 RUB → 9250), уникален по паре валют и дате курса.
 */
class OrmDefaultCreateCurrencyRates extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('currency_rates')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('currency', 'string', [
                'nullable' => false,
                'size' => 3,
                'default' => null,
            ])
            ->addColumn('base_currency', 'string', [
                'nullable' => false,
                'size' => 3,
                'default' => null,
            ])
            ->addColumn('rate', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('rate_date', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('source', 'string', [
                'nullable' => false,
                'size' => 32,
                'default' => 'manual',
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(
                ['currency', 'base_currency', 'rate_date'],
                ['name' => 'currency_rates_index_pair_date', 'unique' => true],
            )
            ->addIndex(
                ['currency', 'rate_date'],
                ['name' => 'currency_rates_index_currency_date'],
            )
            ->addIndex(
                ['base_currency', 'rate_date'],
                ['name' => 'currency_rates_index_base_date'],
            )
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('currency_rates')->drop();
    }
}
