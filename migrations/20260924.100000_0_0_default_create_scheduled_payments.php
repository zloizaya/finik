<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateScheduledPayments extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('scheduled_payments')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('due_date', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('amount', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('currency', 'string', [
                'nullable' => false,
                'size' => 3,
                'default' => 'RUB',
            ])
            ->addColumn('direction', 'string', [
                'nullable' => false,
                'size' => 4,
                'default' => null,
            ])
            ->addColumn('counterparty_id', 'bigInteger', [
                'nullable' => true,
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
            ->addColumn('wallet_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('category_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('description', 'string', [
                'nullable' => true,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => 'planned',
            ])
            ->addColumn('paid_amount', 'bigInteger', [
                'nullable' => false,
                'default' => 0,
            ])
            ->addColumn('recurring_rule_id', 'bigInteger', [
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
            ->addIndex(['due_date'], ['name' => 'scheduled_payments_index_due_date', 'unique' => false])
            ->addIndex(['status'], ['name' => 'scheduled_payments_index_status', 'unique' => false])
            ->addIndex(['direction'], ['name' => 'scheduled_payments_index_direction', 'unique' => false])
            ->addIndex(['wallet_id'], ['name' => 'scheduled_payments_index_wallet_id', 'unique' => false])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'scheduled_payments_foreign_counterparty_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['contract_id'], 'contracts', ['id'], [
                'name' => 'scheduled_payments_foreign_contract_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['invoice_id'], 'invoices', ['id'], [
                'name' => 'scheduled_payments_foreign_invoice_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['wallet_id'], 'wallet', ['id'], [
                'name' => 'scheduled_payments_foreign_wallet_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['category_id'], 'category', ['id'], [
                'name' => 'scheduled_payments_foreign_category_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('scheduled_payments')->drop();
    }
}