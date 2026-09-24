<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateRecurringRules extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('recurring_rules')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('name', 'string', [
                'nullable' => false,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('frequency', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => null,
            ])
            ->addColumn('interval', 'integer', [
                'nullable' => false,
                'default' => 1,
            ])
            ->addColumn('day_of_week', 'integer', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('day_of_month', 'integer', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('start_date', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('end_date', 'date', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('next_run_at', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('template', 'text', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('auto_create', 'boolean', [
                'nullable' => false,
                'default' => false,
            ])
            ->addColumn('is_active', 'boolean', [
                'nullable' => false,
                'default' => true,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(['next_run_at', 'is_active'], ['name' => 'recurring_rules_index_next_run_at_is_active', 'unique' => false])
            ->addIndex(['frequency'], ['name' => 'recurring_rules_index_frequency', 'unique' => false])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('recurring_rules')->drop();
    }
}