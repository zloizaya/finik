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
 * Основные средства и начисленная амортизация.
 *
 * `fixed_assets` — карточки ОС (первоначальная/остаточная стоимость в копейках,
 * срок полезного использования, метод амортизации, статус). Инвентарный номер
 * уникален. `asset_depreciation_entries` — проводки начисления помесячно,
 * уникальность (asset_id, period_start) защищает от повторного начисления.
 */
class OrmDefaultCreateFixedAssets extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('fixed_assets')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('name', 'string', [
                'length' => 255,
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('inventory_number', 'string', [
                'length' => 64,
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('acquired_at', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('initial_cost', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('residual_value', 'bigInteger', [
                'nullable' => false,
                'default' => 0,
            ])
            ->addColumn('useful_life_months', 'integer', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('depreciation_method', 'string', [
                'length' => 32,
                'nullable' => false,
                'default' => 'linear',
            ])
            ->addColumn('status', 'string', [
                'length' => 16,
                'nullable' => false,
                'default' => 'active',
            ])
            ->addColumn('accumulated_depreciation', 'bigInteger', [
                'nullable' => false,
                'default' => 0,
            ])
            ->addColumn('disposed_at', 'date', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('wallet_id', 'integer', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('category_id', 'integer', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('deleted_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(['inventory_number'], [
                'name' => 'fixed_assets_index_inventory_number',
                'unique' => true,
            ])
            ->addIndex(['status', 'acquired_at'], ['name' => 'fixed_assets_index_status_acquired'])
            ->addIndex(['wallet_id'], ['name' => 'fixed_assets_index_wallet'])
            ->addForeignKey(['wallet_id'], 'wallet', ['id'], [
                'name' => 'fixed_assets_foreign_wallet_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['category_id'], 'category', ['id'], [
                'name' => 'fixed_assets_foreign_category_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->create();

        $this->table('asset_depreciation_entries')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('asset_id', 'integer', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('period_start', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('period_end', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('amount', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['asset_id', 'period_start'], [
                'name' => 'asset_depreciation_uniq_asset_period',
                'unique' => true,
            ])
            ->addForeignKey(['asset_id'], 'fixed_assets', ['id'], [
                'name' => 'asset_depreciation_foreign_asset_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('asset_depreciation_entries')->drop()->run();
        $this->table('fixed_assets')->drop()->run();
    }
}
