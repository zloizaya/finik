<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N2 — решения по заявкам на оплату.
 *
 * Таблица payment_request_approvals: по одной строке на согласующего.
 * order — порядок шага маршрута, mode — режим шага (all|any), при submit
 * шаги маршрута «расплющиваются» в строки (гарантия детерминированности
 * решения даже при изменении активного маршрута после подачи).
 */
class CreatePaymentRequestApprovals extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payment_request_approvals')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('request_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('approver_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('order', 'integer', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('mode', 'string', [
                'nullable' => false,
                'size' => 8,
                'default' => 'all',
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => 'pending',
            ])
            ->addColumn('comment', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('decided_via', 'string', [
                'nullable' => false,
                'size' => 20,
                'default' => 'web',
            ])
            ->addColumn('decided_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(['request_id', 'approver_id'], ['name' => 'u_payment_request_approvals_request_approver', 'unique' => true])
            ->addIndex(['status'], ['name' => 'payment_request_approvals_index_status'])
            ->addForeignKey(['request_id'], 'payment_requests', ['id'], [
                'name' => 'payment_request_approvals_foreign_request_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['approver_id'], 'users', ['id'], [
                'name' => 'payment_request_approvals_foreign_approver_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('payment_request_approvals')->drop();
    }
}