<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateInvoices extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('invoices')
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
            ->addColumn('due_at', 'date', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('amount', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('paid_amount', 'bigInteger', [
                'nullable' => false,
                'default' => 0,
            ])
            ->addColumn('currency', 'string', [
                'nullable' => false,
                'size' => 3,
                'default' => 'RUB',
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => 'draft',
            ])
            ->addColumn('kind', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => null,
            ])
            ->addColumn('counterparty_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('contract_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('description', 'text', [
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
            ->addIndex(['counterparty_id'], ['name' => 'invoices_index_counterparty_id', 'unique' => false])
            ->addIndex(['contract_id'], ['name' => 'invoices_index_contract_id', 'unique' => false])
            ->addIndex(['status'], ['name' => 'invoices_index_status', 'unique' => false])
            ->addIndex(['counterparty_id', 'number'], ['name' => 'invoices_index_counterparty_number', 'unique' => true])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'invoices_foreign_counterparty_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['contract_id'], 'contracts', ['id'], [
                'name' => 'invoices_foreign_contract_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();

        $this->table('invoice_payments')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('invoice_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('transaction_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('amount', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('paid_at', 'date', [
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
            ->addIndex(['invoice_id'], ['name' => 'invoice_payments_index_invoice_id', 'unique' => false])
            ->addIndex(['transaction_id'], ['name' => 'invoice_payments_index_transaction_id', 'unique' => false])
            ->addIndex(['invoice_id', 'transaction_id'], ['name' => 'invoice_payments_index_invoice_transaction', 'unique' => true])
            ->addForeignKey(['invoice_id'], 'invoices', ['id'], [
                'name' => 'invoice_payments_foreign_invoice_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['transaction_id'], 'transactions', ['id'], [
                'name' => 'invoice_payments_foreign_transaction_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('invoice_payments')->drop();
        $this->table('invoices')->drop();
    }
}