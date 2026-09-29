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
 * Правила автоматической категоризации: `condition` (JSON) описывает условие
 * совпадения по описанию/назначению платежа или ИНН контрагента, `category_id`
 * — категория, которая проставляется операции. `counterparty_id` — необязательное
 * ограничение правила одним контрагентом.
 */
class OrmDefaultCreateCategorizationRules extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('categorization_rules')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('priority', 'integer', [
                'nullable' => false,
                'default' => 100,
                'signed' => false,
            ])
            ->addColumn('condition', 'text', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('category_id', 'integer', [
                'nullable' => false,
                'default' => null,
                'signed' => false,
            ])
            ->addColumn('counterparty_id', 'integer', [
                'nullable' => true,
                'default' => null,
                'signed' => false,
            ])
            ->addColumn('is_active', 'boolean', [
                'nullable' => false,
                'default' => true,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addForeignKey(['category_id'], 'category', ['id'], [
                'name' => 'categorization_rules_fk_category',
                'onDelete' => 'CASCADE',
                'onUpdate' => 'CASCADE',
            ])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'categorization_rules_fk_counterparty',
                'onDelete' => 'CASCADE',
                'onUpdate' => 'CASCADE',
            ])
            // category_id уже покрыт индексом, который создаётся для FK.
            ->addIndex(['is_active', 'priority'], ['name' => 'categorization_rules_index_active_priority'])
            ->create();
    }

    public function down(): void
    {
        $this->table('categorization_rules')->drop()->run();
    }
}
