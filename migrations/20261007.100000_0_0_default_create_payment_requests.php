<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N2 — Заявки на оплату.
 *
 * Таблица payment_requests: карточка заявки на оплату с бюджетным светофором.
 * number уникален в рамках компании, status — draft|pending|approved|rejected|paid|cancelled.
 * Все ссылки (проект/бюджет/контрагент/кошелёк/категория/scheduled_payment/
 * ответственный) — FK с SET NULL; created_by — FK на users.
 */
class CreatePaymentRequests extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_requests')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('number', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'size' => 20,
                'default' => 'draft',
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
            ->addColumn('project_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('budget_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('counterparty_id', 'bigInteger', [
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
            ->addColumn('due_date', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('description', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('created_by', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('decided_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('paid_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('scheduled_payment_id', 'bigInteger', [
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
            ->addIndex(['number'], ['name' => 'u_payment_requests_number', 'unique' => true])
            ->addIndex(['status'], ['name' => 'payment_requests_index_status'])
            ->addIndex(['project_id'], ['name' => 'payment_requests_index_project_id'])
            ->addIndex(['budget_id'], ['name' => 'payment_requests_index_budget_id'])
            ->addForeignKey(['project_id'], 'projects', ['id'], [
                'name' => 'payment_requests_foreign_project_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['budget_id'], 'budget', ['id'], [
                'name' => 'payment_requests_foreign_budget_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'payment_requests_foreign_counterparty_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['wallet_id'], 'wallet', ['id'], [
                'name' => 'payment_requests_foreign_wallet_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['category_id'], 'category', ['id'], [
                'name' => 'payment_requests_foreign_category_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['scheduled_payment_id'], 'scheduled_payments', ['id'], [
                'name' => 'payment_requests_foreign_scheduled_payment_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['created_by'], 'users', ['id'], [
                'name' => 'payment_requests_foreign_created_by',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('payment_requests')->drop();
    }
}