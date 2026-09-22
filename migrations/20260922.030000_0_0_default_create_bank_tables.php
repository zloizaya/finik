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
 * Создаёт таблицы модуля Bank и удаляет legacy-таблицы SberStatement.
 */
class OrmDefaultCreateBankTables extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('bank_connections')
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
            ->addColumn('provider_code', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
            ->addColumn('wallet_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('external_account_number', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
            ->addColumn('display_name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('credentials_encrypted', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addIndex(['wallet_id'], ['name' => 'bank_connections_index_wallet_id', 'unique' => false])
            ->addIndex(['provider_code', 'external_account_number'], ['name' => 'bank_connections_index_provider_account', 'unique' => true])
            ->addForeignKey(['wallet_id'], 'wallet', ['id'], [
                'name' => 'bank_connections_foreign_wallet_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();

        $this->table('bank_statement_imports')
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('bank_connection_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('external_operation_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
            ->addColumn('finik_transaction_id', 'bigInteger', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('imported_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => 'CURRENT_TIMESTAMP',
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => 'CURRENT_TIMESTAMP',
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addIndex(['bank_connection_id', 'external_operation_id'], ['name' => 'bank_statement_imports_index_uniq', 'unique' => true])
            ->addIndex(['bank_connection_id'], ['name' => 'bank_statement_imports_index_connection_id', 'unique' => false])
            ->addIndex(['finik_transaction_id'], ['name' => 'bank_statement_imports_index_finik_transaction_id', 'unique' => false])
            ->addForeignKey(['bank_connection_id'], 'bank_connections', ['id'], [
                'name' => 'bank_statement_imports_foreign_connection_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['finik_transaction_id'], 'transactions', ['id'], [
                'name' => 'bank_statement_imports_foreign_finik_transaction_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();

        $this->table('bank_sync_logs')
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('bank_connection_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('sync_type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
            ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
            ->addColumn('from_date', 'date', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('to_date', 'date', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('operations_count', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('error_message', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'defaultValue' => 'CURRENT_TIMESTAMP',
                'withTimezone' => false,
                'comment' => '',
            ])
            ->addIndex(['bank_connection_id'], ['name' => 'bank_sync_logs_index_connection_id', 'unique' => false])
            ->addForeignKey(['bank_connection_id'], 'bank_connections', ['id'], [
                'name' => 'bank_sync_logs_foreign_connection_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();

        $this->table('sber_sync_logs')->drop();
        $this->table('sber_statement_imports')->drop();
        $this->table('sber_accounts')->drop();
    }

    public function down(): void
    {
        // История миграций сброшена (2026-09-21): legacy-таблицы sber_*
        // не восстанавливаются при откате — обратная совместимость не нужна.
        $this->table('bank_sync_logs')->drop();
        $this->table('bank_statement_imports')->drop();
        $this->table('bank_connections')->drop();
    }
}