<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateTaxCalendar extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('tax_obligations')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('tax_profile_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('kind', 'string', ['size' => 20, 'nullable' => false])
            ->addColumn('period_start', 'date', ['nullable' => false])
            ->addColumn('period_end', 'date', ['nullable' => false])
            ->addColumn('due_date', 'date', ['nullable' => false])
            ->addColumn('amount', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'default' => 'planned'])
            ->addColumn('paid_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('transaction_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('note', 'string', ['size' => 255, 'nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['due_date', 'status'], ['name' => 'tax_obligations_index_due_status'])
            ->addIndex(['status'], ['name' => 'tax_obligations_index_status'])
            ->addForeignKey(['tax_profile_id'], 'tax_profiles', ['id'], [
                'name' => 'tax_obligations_fk_profile', 'delete' => 'SET NULL', 'update' => 'CASCADE',
            ])
            ->addForeignKey(['transaction_id'], 'transactions', ['id'], [
                'name' => 'tax_obligations_fk_transaction', 'delete' => 'SET NULL', 'update' => 'CASCADE',
            ])
            ->create();

        $this->database()->execute(
            'CREATE UNIQUE INDEX tax_obligations_unique_period '
            . 'ON tax_obligations (COALESCE(tax_profile_id, 0), kind, period_start, period_end, due_date)',
        );

        $this->table('tax_calendar_rules')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('regime', 'string', ['size' => 20, 'nullable' => false])
            ->addColumn('kind', 'string', ['size' => 20, 'nullable' => false])
            ->addColumn('periodicity', 'string', ['size' => 16, 'nullable' => false])
            ->addColumn('due_month_offset', 'integer', ['nullable' => false, 'default' => 1])
            ->addColumn('due_day', 'integer', ['nullable' => false, 'default' => 28])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('note', 'string', ['size' => 255, 'nullable' => true, 'default' => null])
            ->addIndex(['regime', 'is_active'], ['name' => 'tax_calendar_rules_index_regime_active'])
            ->create();
    }

    public function down(): void
    {
        $this->table('tax_calendar_rules')->drop()->delete();
        $this->table('tax_obligations')->drop()->delete();
    }
}
