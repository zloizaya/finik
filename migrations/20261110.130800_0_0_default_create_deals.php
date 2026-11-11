<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Сделки CRM.
 *
 * `amount` — минорные единицы валюты сделки (JPY/KWD учитываются через
 * `currencies.minor_units`). `external_id` — идентификатор в 1С, уникален
 * только среди заполненных значений. Воронку/стадию с существующими
 * сделками удалить нельзя.
 */
class OrmDefaultCreateDeals extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deals')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('external_id', 'string', ['size' => 64, 'nullable' => true, 'default' => null])
            ->addColumn('title', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('amount', 'bigInteger', ['nullable' => false, 'default' => 0])
            ->addColumn('currency', 'string', ['size' => 3, 'nullable' => false, 'default' => 'RUB'])
            ->addColumn('pipeline_id', 'bigInteger', ['nullable' => false])
            ->addColumn('stage_id', 'bigInteger', ['nullable' => false])
            ->addColumn('type_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('counterparty_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('responsible_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('project_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('contract_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'default' => 'open'])
            ->addColumn('closed_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('automation_paused', 'boolean', ['nullable' => false, 'default' => false])
            ->addColumn('due_date', 'date', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('deleted_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['pipeline_id', 'stage_id'], ['name' => 'deals_index_pipeline_stage'])
            ->addIndex(['status'], ['name' => 'deals_index_status'])
            ->addIndex(['responsible_id'], ['name' => 'deals_index_responsible_id'])
            ->addIndex(['counterparty_id'], ['name' => 'deals_index_counterparty_id'])
            ->addIndex(['type_id'], ['name' => 'deals_index_type_id'])
            ->addIndex(['project_id'], ['name' => 'deals_index_project_id'])
            ->addIndex(['contract_id'], ['name' => 'deals_index_contract_id'])
            ->addIndex(['currency'], ['name' => 'deals_index_currency'])
            ->addIndex(['due_date'], ['name' => 'deals_index_due_date'])
            ->addIndex(['deleted_at'], ['name' => 'deals_index_deleted_at'])
            ->addForeignKey(['currency'], 'currencies', ['code'], [
                'name' => 'deals_fk_currency',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['pipeline_id'], 'deal_pipelines', ['id'], [
                'name' => 'deals_fk_pipeline',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['stage_id'], 'deal_stages', ['id'], [
                'name' => 'deals_fk_stage',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['type_id'], 'deal_types', ['id'], [
                'name' => 'deals_fk_type',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'deals_fk_counterparty',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['responsible_id'], 'users', ['id'], [
                'name' => 'deals_fk_responsible',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['project_id'], 'projects', ['id'], [
                'name' => 'deals_fk_project',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['contract_id'], 'contracts', ['id'], [
                'name' => 'deals_fk_contract',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();

        $this->database()->execute(
            'CREATE UNIQUE INDEX deals_unique_external_id ON deals (external_id) '
            . 'WHERE external_id IS NOT NULL',
        );
    }

    public function down(): void
    {
        $this->table('deals')->drop();
    }
}
