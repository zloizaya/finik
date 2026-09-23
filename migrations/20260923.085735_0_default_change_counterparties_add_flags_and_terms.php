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

class OrmDefaultChangeCounterpartiesAddFlagsAndTerms extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('counterparties')
            ->addColumn('is_customer', 'boolean', ['nullable' => false, 'defaultValue' => false])
            ->addColumn('is_supplier', 'boolean', ['nullable' => false, 'defaultValue' => false])
            ->addColumn('credit_limit', 'bigInteger', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('payment_term_days', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('notes', 'text', ['nullable' => true, 'defaultValue' => null])
            ->update();
    }

    public function down(): void
    {
        $this->table('counterparties')
            ->dropColumn('is_customer')
            ->dropColumn('is_supplier')
            ->dropColumn('credit_limit')
            ->dropColumn('payment_term_days')
            ->dropColumn('notes')
            ->update();
    }
}
