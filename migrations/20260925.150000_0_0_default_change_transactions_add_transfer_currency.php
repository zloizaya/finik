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
 * Мультивалютные переводы (Этап F2).
 *
 * `to_amount` — сумма в минорных единицах валюты кошелька-получателя,
 * `to_currency` — валюта получателя, `rate` — применённый курс
 * (минорные единицы валюты получателя на 1 единицу валюты отправителя).
 * Заполняются только для переводов между кошельками разных валют.
 */
class OrmDefaultChangeTransactionsAddTransferCurrency extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('transactions')
            ->addColumn('to_amount', 'bigInteger', [
                'nullable' => true,
                'default' => null,
                'after' => 'amount',
            ])
            ->addColumn('to_currency', 'string', [
                'nullable' => true,
                'size' => 3,
                'default' => null,
                'after' => 'to_amount',
            ])
            ->addColumn('rate', 'bigInteger', [
                'nullable' => true,
                'default' => null,
                'after' => 'to_currency',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('transactions')
            ->dropColumn('rate')
            ->dropColumn('to_currency')
            ->dropColumn('to_amount');
    }
}
