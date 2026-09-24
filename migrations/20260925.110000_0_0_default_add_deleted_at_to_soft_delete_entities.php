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
 * Soft delete (deleted_at) для 7 управленческих сущностей (Этап D2).
 */
class OrmDefaultAddDeletedAtToSoftDeleteEntities extends Migration
{
    protected const DATABASE = 'default';

    private const TABLES = [
        'wallet',
        'category',
        'transactions',
        'budget',
        'counterparties',
        'contracts',
        'invoices',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            $this->table($table)
                ->addColumn('deleted_at', 'datetime', [
                    'nullable' => true,
                    'default' => null,
                ])
                ->update();
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            $this->table($table)
                ->dropColumn('deleted_at')
                ->update();
        }
    }
}