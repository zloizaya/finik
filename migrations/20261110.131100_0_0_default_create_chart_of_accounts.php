<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * План счетов управленческого учёта.
 *
 * Сид — минимальный набор для проводок по счетам/сделкам: касса, расчётный
 * счёт, расчёты с поставщиками и покупателями, НДС, выручка, себестоимость,
 * прочие доходы/расходы и прибыль. `ON CONFLICT` делает повторный запуск
 * безопасным.
 */
class OrmDefaultCreateChartOfAccounts extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('chart_of_accounts')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('code', 'string', ['size' => 16, 'nullable' => false])
            ->addColumn('name', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('account_type', 'string', ['size' => 16, 'nullable' => false])
            ->addColumn('parent_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['code'], ['name' => 'chart_of_accounts_unique_code', 'unique' => true])
            ->addIndex(['parent_id'], ['name' => 'chart_of_accounts_index_parent_id'])
            ->addForeignKey(['parent_id'], 'chart_of_accounts', ['id'], [
                'name' => 'chart_of_accounts_fk_parent',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();

        $this->database()->execute(
            'ALTER TABLE chart_of_accounts ADD CONSTRAINT chart_of_accounts_account_type_check '
            . "CHECK (account_type IN ('asset', 'liability', 'equity', 'income', 'expense'))",
        );

        $this->database()->execute(
            <<<'SQL'
            INSERT INTO chart_of_accounts (code, name, account_type, parent_id, is_active, created_at)
            VALUES
                ('50', 'Касса', 'asset', NULL, TRUE, now()),
                ('51', 'Расчётные счета', 'asset', NULL, TRUE, now()),
                ('60', 'Расчёты с поставщиками и подрядчиками', 'liability', NULL, TRUE, now()),
                ('62.01', 'Расчёты с покупателями и заказчиками', 'asset', NULL, TRUE, now()),
                ('62.02', 'Авансы полученные', 'liability', NULL, TRUE, now()),
                ('68.02', 'Расчёты по налогу на добавленную стоимость', 'liability', NULL, TRUE, now()),
                ('76', 'Расчёты с разными дебиторами и кредиторами', 'asset', NULL, TRUE, now()),
                ('90.01', 'Выручка', 'income', NULL, TRUE, now()),
                ('90.02', 'Себестоимость продаж', 'expense', NULL, TRUE, now()),
                ('90.03', 'Налог на добавленную стоимость', 'expense', NULL, TRUE, now()),
                ('91', 'Прочие доходы и расходы', 'income', NULL, TRUE, now()),
                ('99', 'Прибыли и убытки', 'equity', NULL, TRUE, now())
            ON CONFLICT (code) DO NOTHING
            SQL,
        );
    }

    public function down(): void
    {
        $this->table('chart_of_accounts')->drop();
    }
}
