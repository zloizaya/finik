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
 * Реквизиты DaData, статус и слияние контрагентов (EPIC-1).
 *
 * `dadata_synced_at` отделён от `synced_at` (Sber): обогащение из DaData
 * не должно сбрасывать признак банковской синхронизации.
 *
 * CHECK-констрейнты добавлены после проверки данных (нарушений нет).
 * Уникальность ИНН/КПП/ОГРН не вводится: в справочнике допустимы дубли,
 * которые затем сливаются через `merged_into_id`.
 */
class OrmDefaultChangeCounterpartiesAddDadataFields extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('counterparties')
            ->addColumn('okved', 'string', ['nullable' => true, 'size' => 20, 'default' => null])
            ->addColumn('legal_address', 'string', ['nullable' => true, 'size' => 500, 'default' => null])
            ->addColumn('actual_address', 'string', ['nullable' => true, 'size' => 500, 'default' => null])
            ->addColumn('director_name', 'string', ['nullable' => true, 'size' => 255, 'default' => null])
            ->addColumn('status', 'string', ['nullable' => false, 'size' => 16, 'default' => 'active'])
            ->addColumn('dadata_synced_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('dadata_payload', 'jsonb', ['nullable' => true, 'default' => null])
            ->addColumn('merged_into_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addIndex(['ogrn'], ['name' => 'counterparties_index_ogrn', 'unique' => false])
            ->addIndex(['status'], ['name' => 'counterparties_index_status', 'unique' => false])
            ->addIndex(['merged_into_id'], ['name' => 'counterparties_index_merged_into_id', 'unique' => false])
            ->addForeignKey(['merged_into_id'], 'counterparties', ['id'], [
                'name' => 'counterparties_merged_into_id_foreign',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->update();

        $this->table('counterparty_merge_log')
            ->addColumn('id', 'primary')
            ->addColumn('canonical_id', 'bigInteger', ['nullable' => false])
            ->addColumn('merged_id', 'bigInteger', ['nullable' => false])
            ->addColumn('merged_payload', 'jsonb', ['nullable' => true, 'default' => null])
            ->addColumn('merged_by', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addForeignKey(['canonical_id'], 'counterparties', ['id'], [
                'name' => 'counterparty_merge_log_canonical_id_foreign',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->addForeignKey(['merged_id'], 'counterparties', ['id'], [
                'name' => 'counterparty_merge_log_merged_id_foreign',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
            ])
            ->addForeignKey(['merged_by'], 'users', ['id'], [
                'name' => 'counterparty_merge_log_merged_by_foreign',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->create();

        $this->database()->execute(<<<'SQL'
            ALTER TABLE counterparties ADD CONSTRAINT counterparties_inn_format_check
                CHECK (inn IS NULL OR inn ~ '^([0-9]{10}|[0-9]{12})$')
            SQL);

        $this->database()->execute(<<<'SQL'
            ALTER TABLE counterparties ADD CONSTRAINT counterparties_kpp_format_check
                CHECK (kpp IS NULL OR kpp ~ '^[0-9]{9}$')
            SQL);

        $this->database()->execute(<<<'SQL'
            ALTER TABLE counterparties ADD CONSTRAINT counterparties_ogrn_format_check
                CHECK (ogrn IS NULL OR ogrn ~ '^([0-9]{13}|[0-9]{15})$')
            SQL);

        $this->database()->execute(<<<'SQL'
            ALTER TABLE counterparties ADD CONSTRAINT counterparties_status_check
                CHECK (status IN ('active', 'liquidating', 'liquidated', 'bankrupt'))
            SQL);
    }

    public function down(): void
    {
        $this->database()->execute('ALTER TABLE counterparties DROP CONSTRAINT IF EXISTS counterparties_status_check');
        $this->database()->execute('ALTER TABLE counterparties DROP CONSTRAINT IF EXISTS counterparties_ogrn_format_check');
        $this->database()->execute('ALTER TABLE counterparties DROP CONSTRAINT IF EXISTS counterparties_kpp_format_check');
        $this->database()->execute('ALTER TABLE counterparties DROP CONSTRAINT IF EXISTS counterparties_inn_format_check');

        $this->table('counterparty_merge_log')->drop();

        $this->table('counterparties')
            ->dropForeignKey('counterparties_merged_into_id_foreign')
            ->dropIndex('counterparties_index_merged_into_id')
            ->dropIndex('counterparties_index_status')
            ->dropIndex('counterparties_index_ogrn')
            ->dropColumn('merged_into_id')
            ->dropColumn('dadata_payload')
            ->dropColumn('dadata_synced_at')
            ->dropColumn('status')
            ->dropColumn('director_name')
            ->dropColumn('actual_address')
            ->dropColumn('legal_address')
            ->dropColumn('okved')
            ->update();
    }
}
