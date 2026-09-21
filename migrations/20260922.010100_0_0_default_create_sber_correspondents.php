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

class OrmDefaultCreateSberCorrespondents extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('sber_correspondents')
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => 'CURRENT_TIMESTAMP',
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => true,
                'defaultValue' => null,
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('external_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 500, 'comment' => ''])
            ->addColumn('inn', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
            ->addColumn('kpp', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
            ->addColumn('ogrn', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
            ->addColumn('account_number', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 50, 'comment' => ''])
            ->addColumn('bank_name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('bik', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
            ->addColumn('correspondent_account', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
            ->addColumn('raw_payload', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('synced_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => 'CURRENT_TIMESTAMP',
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addIndex(['external_id'], ['name' => 'sber_correspondents_index_external_id', 'unique' => true])
            ->addIndex(['inn'], ['name' => 'sber_correspondents_index_inn', 'unique' => false])
            ->addIndex(['name'], ['name' => 'sber_correspondents_index_name', 'unique' => false])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('sber_correspondents')->drop();
    }
}