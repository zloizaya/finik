<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N1 — Проекты: сквозная колонка project_id.
 *
 * Nullable FK project_id → projects.id (ON DELETE SET NULL) в 7 таблицах:
 * транзакции, бюджеты, договоры, счета, плановые платежи, ОС, складские движения.
 * Индекс по project_id — фильтры ?projectId= в списках и агрегатах.
 */
class OrmDefaultChangeProjectIdColumns extends Migration
{
    protected const DATABASE = 'default';

    private const TABLES = [
        'transactions' => 'transactions_foreign_project_id',
        'budget' => 'budget_foreign_project_id',
        'contracts' => 'contracts_foreign_project_id',
        'invoices' => 'invoices_foreign_project_id',
        'scheduled_payments' => 'scheduled_payments_foreign_project_id',
        'fixed_assets' => 'fixed_assets_foreign_project_id',
        'stock_movements' => 'stock_movements_foreign_project_id',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $fkName) {
            $this->table($table)
                ->addColumn('project_id', 'bigInteger', [
                    'nullable' => true,
                    'default' => null,
                ])
                ->addForeignKey(['project_id'], 'projects', ['id'], [
                    'name' => $fkName,
                    'delete' => 'SET NULL',
                    'update' => 'CASCADE',
                    'indexCreate' => false,
                ])
                ->addIndex(['project_id'], ['name' => $table . '_index_project_id', 'unique' => false])
                ->update();
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            $this->table($table)
                ->dropForeignKey(['project_id'])
                ->dropColumn('project_id')
                ->update();
        }
    }
}