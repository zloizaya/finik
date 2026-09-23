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

class OrmDefaultCreateContracts extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('contracts')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('number', 'string', ['nullable' => false, 'defaultValue' => '', 'length' => 64])
            ->addColumn('counterparty_id', 'bigInteger', ['nullable' => false])
            ->addColumn('signed_at', 'date', ['nullable' => false, 'defaultValue' => null])
            ->addColumn('valid_from', 'date', ['nullable' => false, 'defaultValue' => null])
            ->addColumn('valid_to', 'date', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('amount', 'bigInteger', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('currency', 'string', ['nullable' => false, 'defaultValue' => 'RUB', 'length' => 3])
            ->addColumn('subject', 'text', ['nullable' => false, 'defaultValue' => ''])
            ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => 'draft', 'length' => 16])
            ->addColumn('description', 'text', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addIndex(['counterparty_id'], ['name' => 'contracts_index_counterparty_id', 'unique' => false])
            ->addIndex(['counterparty_id', 'number'], ['name' => 'contracts_index_counterparty_number', 'unique' => true])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'contracts_foreign_counterparty_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('contracts')->drop();
    }
}