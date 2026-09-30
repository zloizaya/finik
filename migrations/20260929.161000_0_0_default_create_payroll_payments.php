<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

class CreatePayrollPayments extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('payroll_payments')
            ->addColumn('id', 'primary')
            ->addColumn('employee_id', 'bigInteger', ['nullable' => false])
            ->addColumn('period_start', 'date', ['nullable' => false])
            ->addColumn('period_end', 'date', ['nullable' => false])
            ->addColumn('gross_amount', 'bigInteger', ['nullable' => false])
            ->addColumn('ndfl', 'bigInteger', ['nullable' => false])
            ->addColumn('contributions', 'bigInteger', ['nullable' => false])
            ->addColumn('net_amount', 'bigInteger', ['nullable' => false])
            ->addColumn('currency', 'string', ['size' => 3, 'nullable' => false])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'defaultValue' => 'calculated'])
            ->addColumn('paid_at', 'date', ['nullable' => true])
            ->addColumn('wallet_id', 'bigInteger', ['nullable' => true])
            ->addColumn('transaction_id', 'bigInteger', ['nullable' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true])
            ->addIndex(['employee_id'])
            ->addIndex(['period_start', 'period_end'])
            ->addIndex(['employee_id', 'period_start', 'period_end'], ['unique' => true, 'name' => 'payroll_unique_employee_period'])
            ->addForeignKey(['employee_id'], 'employees', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE', 'name' => 'fk_payroll_employee'])
            ->addForeignKey(['wallet_id'], 'wallet', ['id'], ['delete' => 'SET NULL', 'update' => 'CASCADE', 'name' => 'fk_payroll_wallet'])
            ->addForeignKey(['transaction_id'], 'transactions', ['id'], ['delete' => 'SET NULL', 'update' => 'CASCADE', 'name' => 'fk_payroll_tx'])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('payroll_payments')->drop();
    }
}
