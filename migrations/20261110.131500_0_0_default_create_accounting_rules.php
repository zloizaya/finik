<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Правила автоматических проводок по событиям.
 *
 * НДС выключен по умолчанию (`apply_vat = false`) и настраивается ставкой
 * в базисных пунктах (2000 = 20%). `deal.won`/`deal.lost` заведены
 * неактивными, чтобы не дублировать проводки по счёту.
 */
class OrmDefaultCreateAccountingRules extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('accounting_rules')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('event_type', 'string', ['size' => 32, 'nullable' => false])
            ->addColumn('debit_account_id', 'bigInteger', ['nullable' => false])
            ->addColumn('credit_account_id', 'bigInteger', ['nullable' => false])
            ->addColumn('vat_account_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('vat_rate_bp', 'integer', ['nullable' => true, 'default' => null])
            ->addColumn('apply_vat', 'boolean', ['nullable' => false, 'default' => false])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['event_type'], ['name' => 'accounting_rules_unique_event_type', 'unique' => true])
            ->addIndex(['debit_account_id'], ['name' => 'accounting_rules_index_debit_account_id'])
            ->addIndex(['credit_account_id'], ['name' => 'accounting_rules_index_credit_account_id'])
            ->addIndex(['vat_account_id'], ['name' => 'accounting_rules_index_vat_account_id'])
            ->addForeignKey(['debit_account_id'], 'chart_of_accounts', ['id'], [
                'name' => 'accounting_rules_fk_debit_account',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['credit_account_id'], 'chart_of_accounts', ['id'], [
                'name' => 'accounting_rules_fk_credit_account',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['vat_account_id'], 'chart_of_accounts', ['id'], [
                'name' => 'accounting_rules_fk_vat_account',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();

        $this->database()->execute(
            <<<'SQL'
            INSERT INTO accounting_rules (
                event_type, debit_account_id, credit_account_id, apply_vat, is_active, created_at
            )
            SELECT v.event_type, d.id, c.id, FALSE, v.is_active, now()
            FROM (VALUES
                ('invoice.created', '62.01', '90.01', TRUE),
                ('invoice.payment_registered', '51', '62.01', TRUE),
                ('deal.won', '62.01', '90.01', FALSE),
                ('deal.lost', '91', '62.01', FALSE)
            ) AS v(event_type, debit_code, credit_code, is_active)
            JOIN chart_of_accounts d ON d.code = v.debit_code
            JOIN chart_of_accounts c ON c.code = v.credit_code
            ON CONFLICT (event_type) DO NOTHING
            SQL,
        );
    }

    public function down(): void
    {
        $this->table('accounting_rules')->drop();
    }
}
