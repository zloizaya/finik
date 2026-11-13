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

namespace App\Module\Transaction\Migration;

use Cycle\Migrations\Migration;

/**
 * Transaction: отложенные FK на employees и products.
 *
 * Разрывает цикл Inventory → Payroll → Transaction. Выполняется после создания employees и products; добавляет только два FK.
 */
class OrmDefaultAddTransactionEmployeeProductFks extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_fk_product FOREIGN KEY (product_id) REFERENCES public.products(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(
            'ALTER TABLE public.transactions DROP CONSTRAINT IF EXISTS transactions_fk_employee',
        );
        $this->database()->execute(
            'ALTER TABLE public.transactions DROP CONSTRAINT IF EXISTS transactions_fk_product',
        );
    }

}
