<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Строки проводок: ровно одна сторона — дебет или кредит.
 *
 * Равенство сумм дебета и кредита по заголовку — инвариант `PostingService`
 * (БД проверяет только знак и взаимоисключение сторон).
 */
class OrmDefaultCreateAccountingEntryLines extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('accounting_entry_lines')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('entry_id', 'bigInteger', ['nullable' => false])
            ->addColumn('account_id', 'bigInteger', ['nullable' => false])
            ->addColumn('debit', 'bigInteger', ['nullable' => false, 'default' => 0])
            ->addColumn('credit', 'bigInteger', ['nullable' => false, 'default' => 0])
            ->addColumn('currency', 'string', ['size' => 3, 'nullable' => false])
            ->addColumn('memo', 'string', ['size' => 255, 'nullable' => true, 'default' => null])
            ->addColumn('counterparty_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('deal_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['entry_id'], ['name' => 'accounting_entry_lines_index_entry_id'])
            ->addIndex(['account_id'], ['name' => 'accounting_entry_lines_index_account_id'])
            ->addIndex(['currency'], ['name' => 'accounting_entry_lines_index_currency'])
            ->addIndex(['counterparty_id'], ['name' => 'accounting_entry_lines_index_counterparty_id'])
            ->addIndex(['deal_id'], ['name' => 'accounting_entry_lines_index_deal_id'])
            ->addForeignKey(['entry_id'], 'accounting_entries', ['id'], [
                'name' => 'accounting_entry_lines_fk_entry',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['account_id'], 'chart_of_accounts', ['id'], [
                'name' => 'accounting_entry_lines_fk_account',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['currency'], 'currencies', ['code'], [
                'name' => 'accounting_entry_lines_fk_currency',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'accounting_entry_lines_fk_counterparty',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['deal_id'], 'deals', ['id'], [
                'name' => 'accounting_entry_lines_fk_deal',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();

        $this->database()->execute(
            'ALTER TABLE accounting_entry_lines ADD CONSTRAINT accounting_entry_lines_debit_credit_check '
            . 'CHECK (debit >= 0 AND credit >= 0 AND (debit > 0 OR credit > 0) '
            . 'AND NOT (debit > 0 AND credit > 0))',
        );
    }

    public function down(): void
    {
        $this->table('accounting_entry_lines')->drop();
    }
}
