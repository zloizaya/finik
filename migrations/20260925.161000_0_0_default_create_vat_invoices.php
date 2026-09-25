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
 * Счета-фактуры (Этап G2): реестр НДС по продажам (`kind = sale`) и покупкам
 * (`kind = purchase`). Суммы — в минорных единицах (копейках), валюта — рубль.
 * `counterparty_id`/`contract_id`/`invoice_id` — справочные ссылки без
 * Cycle-relation, как и в остальных модулях.
 */
class OrmDefaultCreateVatInvoices extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('vat_invoices')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('number', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('issued_at', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('kind', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => null,
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => 'draft',
            ])
            ->addColumn('counterparty_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('contract_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('invoice_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('net_amount', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('vat_amount', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('gross_amount', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('vat_rate', 'integer', [
                'nullable' => false,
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
            ->addIndex(['number'], ['name' => 'vat_invoices_index_number', 'unique' => true])
            ->addIndex(['kind', 'issued_at'], ['name' => 'vat_invoices_index_kind_issued_at', 'unique' => false])
            ->addIndex(['counterparty_id'], ['name' => 'vat_invoices_index_counterparty_id', 'unique' => false])
            ->addIndex(['contract_id'], ['name' => 'vat_invoices_index_contract_id', 'unique' => false])
            ->addIndex(['invoice_id'], ['name' => 'vat_invoices_index_invoice_id', 'unique' => false])
            ->addIndex(['status'], ['name' => 'vat_invoices_index_status', 'unique' => false])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'vat_invoices_foreign_counterparty_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['contract_id'], 'contracts', ['id'], [
                'name' => 'vat_invoices_foreign_contract_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['invoice_id'], 'invoices', ['id'], [
                'name' => 'vat_invoices_foreign_invoice_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('vat_invoices')->drop();
    }
}
