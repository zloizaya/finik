<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Учётные периоды (`YYYY-MM`).
 *
 * Проводки в закрытый период запрещены на уровне сервиса; период хранится
 * как `char(7)`, чтобы значение всегда было фиксированной длины.
 */
class OrmDefaultCreateAccountingPeriods extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('accounting_periods')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('period', 'string', ['size' => 7, 'nullable' => false])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'default' => 'open'])
            ->addColumn('closed_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('closed_by', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['period'], ['name' => 'accounting_periods_unique_period', 'unique' => true])
            ->addIndex(['closed_by'], ['name' => 'accounting_periods_index_closed_by'])
            ->addForeignKey(['closed_by'], 'users', ['id'], [
                'name' => 'accounting_periods_fk_closed_by',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();

        $this->database()->execute(
            'ALTER TABLE accounting_periods ALTER COLUMN period TYPE char(7)',
        );
    }

    public function down(): void
    {
        $this->table('accounting_periods')->drop();
    }
}
