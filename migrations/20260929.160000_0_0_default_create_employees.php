<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

class CreateEmployees extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('employees')
            ->addColumn('id', 'primary')
            ->addColumn('full_name', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('position', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('hire_date', 'date', ['nullable' => false])
            ->addColumn('termination_date', 'date', ['nullable' => true])
            ->addColumn('salary', 'bigInteger', ['nullable' => false])
            ->addColumn('currency', 'string', ['size' => 3, 'nullable' => false])
            ->addColumn('payment_day', 'integer', ['nullable' => false, 'defaultValue' => 10])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'defaultValue' => 'active'])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('employees')->drop();
    }
}
