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
 * Индексы производительности для отчётов и выборок (Этап E2).
 *
 * Составные индексы под фильтры и сортировку основных запросов:
 * транзакции (дата+тип, кошелёк+дата, категория+дата, контрагент+дата,
 * группа переводов), счета (статус+срок оплаты, контрагент+статус),
 * плановые платежи (дата+статус).
 *
 * Индексы `audit_logs (entity_type, entity_id, created_at)`,
 * `audit_logs (user_id, created_at)` и `recurring_rules (next_run_at, is_active)`
 * уже созданы в миграциях соответствующих таблиц — повторно не добавляются.
 */
class OrmDefaultAddPerformanceIndexes extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('transactions')
            ->addIndex(['date', 'type'], ['name' => 'transactions_index_date_type'])
            ->addIndex(['wallet_id', 'date'], ['name' => 'transactions_index_wallet_date'])
            ->addIndex(['category_id', 'date'], ['name' => 'transactions_index_category_date'])
            ->addIndex(['counterparty_id', 'date'], ['name' => 'transactions_index_counterparty_date'])
            ->addIndex(['transfer_group_id'], ['name' => 'transactions_index_transfer_group'])
            ->update();

        $this->table('invoices')
            ->addIndex(['status', 'due_at'], ['name' => 'invoices_index_status_due_at'])
            ->addIndex(['counterparty_id', 'status'], ['name' => 'invoices_index_counterparty_status'])
            ->update();

        $this->table('scheduled_payments')
            ->addIndex(['due_date', 'status'], ['name' => 'scheduled_payments_index_due_date_status'])
            ->update();
    }

    public function down(): void
    {
        $this->table('transactions')
            ->dropIndex('transactions_index_date_type')
            ->dropIndex('transactions_index_wallet_date')
            ->dropIndex('transactions_index_category_date')
            ->dropIndex('transactions_index_counterparty_date')
            ->dropIndex('transactions_index_transfer_group')
            ->update();

        $this->table('invoices')
            ->dropIndex('invoices_index_status_due_at')
            ->dropIndex('invoices_index_counterparty_status')
            ->update();

        $this->table('scheduled_payments')
            ->dropIndex('scheduled_payments_index_due_date_status')
            ->update();
    }
}
