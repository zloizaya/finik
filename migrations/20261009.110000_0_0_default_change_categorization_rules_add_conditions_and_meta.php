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

class OrmDefaultChangeCategorizationRulesAddConditionsAndMeta extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('categorization_rules')
            ->addColumn('name', 'string', ['nullable' => true, 'size' => 120, 'default' => null])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('conditions', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('wallet_id', 'integer', ['nullable' => true, 'default' => null, 'signed' => false])
            ->addColumn('legal_entity_id', 'integer', ['nullable' => true, 'default' => null, 'signed' => false])
            ->addColumn('transaction_type', 'string', ['nullable' => true, 'size' => 10, 'default' => null])
            ->addColumn('min_amount', 'bigInteger', ['nullable' => true, 'default' => null, 'signed' => false])
            ->addColumn('max_amount', 'bigInteger', ['nullable' => true, 'default' => null, 'signed' => false])
            ->addColumn('project_id', 'integer', ['nullable' => true, 'default' => null, 'signed' => false])
            ->update();

        $this->table('categorization_rules')
            ->addForeignKey(['wallet_id'], 'wallet', ['id'], ['name' => 'categorization_rules_fk_wallet', 'onDelete' => 'SET NULL', 'onUpdate' => 'CASCADE'])
            ->addForeignKey(['legal_entity_id'], 'legal_entities', ['id'], ['name' => 'categorization_rules_fk_legal_entity', 'onDelete' => 'SET NULL', 'onUpdate' => 'CASCADE'])
            ->addForeignKey(['project_id'], 'projects', ['id'], ['name' => 'categorization_rules_fk_project', 'onDelete' => 'SET NULL', 'onUpdate' => 'CASCADE'])
            ->update();
    }

    public function down(): void
    {
        $this->table('categorization_rules')
            ->dropForeignKey(['wallet_id'])
            ->dropForeignKey(['legal_entity_id'])
            ->dropForeignKey(['project_id'])
            ->dropColumn('name')
            ->dropColumn('description')
            ->dropColumn('conditions')
            ->dropColumn('wallet_id')
            ->dropColumn('legal_entity_id')
            ->dropColumn('transaction_type')
            ->dropColumn('min_amount')
            ->dropColumn('max_amount')
            ->dropColumn('project_id')
            ->update();
    }
}
