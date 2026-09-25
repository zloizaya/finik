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
 * НДС как расчёт (Этап G1).
 *
 * `vat_included` — признак «НДС включён в сумму операции» (по умолчанию true,
 * т.е. поведение обратной совместимости: введённая сумма — итоговая).
 * `vat_amount` — вычисленная сумма НДС в минорных единицах; заполняется сервисом
 * только для операций с заданной ставкой `vat_rate`.
 */
class OrmDefaultChangeTransactionsAddVatAmount extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('transactions')
            ->addColumn('vat_included', 'boolean', [
                'nullable' => false,
                'default' => true,
                'after' => 'vat_rate',
            ])
            ->addColumn('vat_amount', 'bigInteger', [
                'nullable' => true,
                'default' => null,
                'after' => 'vat_included',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('transactions')
            ->dropColumn('vat_amount')
            ->dropColumn('vat_included');
    }
}
