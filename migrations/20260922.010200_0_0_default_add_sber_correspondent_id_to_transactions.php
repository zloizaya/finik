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

class OrmDefaultAddSberCorrespondentIdToTransactions extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('transactions')
            ->addColumn('sber_correspondent_id', 'bigInteger', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addIndex(['sber_correspondent_id'], ['name' => 'transactions_index_sber_correspondent_id', 'unique' => false])
            ->addForeignKey(['sber_correspondent_id'], 'sber_correspondents', ['id'], [
                'name' => 'transactions_foreign_sber_correspondent_id',
                'delete' => 'SET NULL',
                'update' => 'SET NULL',
                'indexCreate' => true,
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('transactions')
            ->dropForeignKey(['sber_correspondent_id'])
            ->dropIndex(['sber_correspondent_id'])
            ->dropColumn('sber_correspondent_id')
            ->update();
    }
}