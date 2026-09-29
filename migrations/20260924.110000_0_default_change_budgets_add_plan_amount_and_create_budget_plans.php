<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultChangeBudgetsAddPlanAmountAndCreateBudgetPlans extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('budget')
            ->addColumn('plan_amount', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->update();

        $this->table('budget_plans')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('budget_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('period_start', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('period_end', 'date', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('amount', 'bigInteger', [
                'nullable' => false,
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
            ->addIndex(['budget_id', 'period_start'], ['name' => 'budget_plans_index_budget_id_period_start', 'unique' => true])
            ->addForeignKey(['budget_id'], 'budget', ['id'], [
                'name' => 'budget_plans_foreign_budget_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('budget_plans')->drop();
        $this->table('budget')
            ->dropColumn('plan_amount')
            ->update();
    }
}