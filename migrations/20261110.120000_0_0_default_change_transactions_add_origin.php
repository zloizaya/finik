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
 * Автор операции: пользователь, банковская выгрузка или система.
 *
 * `source_type` — user|bank|system, `created_by_user_id` — автор-пользователь,
 * `bank_connection_id` — подключение, из которого пришла банковская операция.
 */
class OrmDefaultChangeTransactionsAddOrigin extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('transactions')
            ->addColumn('source_type', 'string', [
                'nullable' => true,
                'size' => 16,
                'default' => null,
            ])
            ->addColumn('created_by_user_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('bank_connection_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(['created_by_user_id'], [
                'name' => 'transactions_index_created_by_user_id',
                'unique' => false,
            ])
            ->addIndex(['bank_connection_id'], [
                'name' => 'transactions_index_bank_connection_id',
                'unique' => false,
            ])
            ->update();

        // Банковские операции важнее случайной атрибуции пользователю,
        // который запустил синхронизацию.
        $this->database()->execute(
            'UPDATE transactions t
             SET source_type = \'bank\',
                 bank_connection_id = bsi.bank_connection_id,
                 created_by_user_id = NULL
             FROM bank_statement_imports bsi
             WHERE bsi.finik_transaction_id = t.id',
        );

        // Для остальных операций автор восстанавливается по журналу аудита.
        $this->database()->execute(
            'UPDATE transactions t
             SET created_by_user_id = a.user_id::bigint
             FROM (
                 SELECT DISTINCT ON (entity_id)
                     entity_id::bigint AS transaction_id,
                     user_id
                 FROM audit_logs
                 WHERE entity_type = \'transaction\'
                   AND action = \'create\'
                   AND user_id ~ \'^[0-9]+$\'
                 ORDER BY entity_id, created_at ASC
             ) a
             WHERE t.id = a.transaction_id
               AND t.source_type IS NULL',
        );

        $this->database()->execute(
            'UPDATE transactions
             SET source_type = \'user\'
             WHERE source_type IS NULL AND created_by_user_id IS NOT NULL',
        );

        $this->database()->execute(
            'UPDATE transactions
             SET source_type = \'system\'
             WHERE source_type IS NULL',
        );
    }

    public function down(): void
    {
        $this->table('transactions')
            ->dropIndex(['bank_connection_id'])
            ->dropIndex(['created_by_user_id'])
            ->dropColumn('bank_connection_id')
            ->dropColumn('created_by_user_id')
            ->dropColumn('source_type')
            ->update();
    }
}
