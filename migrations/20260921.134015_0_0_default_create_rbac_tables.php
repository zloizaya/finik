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

class OrmDefaultCreateRbacTables extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('yii_rbac_item')
            ->addColumn('name', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 126, 'comment' => ''])
            ->addColumn('type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 10, 'comment' => ''])
            ->addColumn('description', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 191, 'comment' => ''])
            ->addColumn('rule_name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
            ->addColumn('created_at', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('updated_at', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addIndex(['type'], ['name' => 'idx-yii_rbac_item-type', 'unique' => false])
            ->setPrimaryKeys(['name'])
            ->create();

        $this->table('yii_rbac_item_child')
            ->addColumn('parent', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 126, 'comment' => ''])
            ->addColumn('child', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 126, 'comment' => ''])
            ->addIndex(['parent'], ['name' => 'idx-yii_rbac_item_child-parent', 'unique' => false])
            ->addIndex(['child'], ['name' => 'idx-yii_rbac_item_child-child', 'unique' => false])
            ->addForeignKey(['parent'], 'yii_rbac_item', ['name'], [
                'name' => 'fk-yii_rbac_item_child-parent',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['child'], 'yii_rbac_item', ['name'], [
                'name' => 'fk-yii_rbac_item_child-child',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['parent', 'child'])
            ->create();

        $this->table('yii_rbac_assignment')
            ->addColumn('item_name', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 126, 'comment' => ''])
            ->addColumn('user_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 126, 'comment' => ''])
            ->addColumn('created_at', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->setPrimaryKeys(['item_name', 'user_id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('yii_rbac_assignment')->drop();
        $this->table('yii_rbac_item_child')->drop();
        $this->table('yii_rbac_item')->drop();
    }
}
