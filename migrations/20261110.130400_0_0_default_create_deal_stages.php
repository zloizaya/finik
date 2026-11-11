<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Стадии воронок сделок.
 *
 * `stage_group` — open|won|lost; в API/TS поле называется `group`
 * (маппинг в сущности). Количество стадий в группе не ограничено.
 */
class OrmDefaultCreateDealStages extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deal_stages')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('pipeline_id', 'bigInteger', ['nullable' => false])
            ->addColumn('name', 'string', ['size' => 128, 'nullable' => false])
            ->addColumn('sort_order', 'integer', ['nullable' => false, 'default' => 0])
            ->addColumn('color', 'string', ['size' => 16, 'nullable' => false, 'default' => '#5A7DFF'])
            ->addColumn('stage_group', 'string', ['size' => 16, 'nullable' => false, 'default' => 'open'])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['pipeline_id', 'name'], ['name' => 'deal_stages_unique_pipeline_name', 'unique' => true])
            ->addIndex(['pipeline_id', 'sort_order', 'id'], ['name' => 'deal_stages_index_pipeline_sort'])
            ->addForeignKey(['pipeline_id'], 'deal_pipelines', ['id'], [
                'name' => 'deal_stages_fk_pipeline',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();

        $this->database()->execute(
            'ALTER TABLE deal_stages ADD CONSTRAINT deal_stages_stage_group_check '
            . "CHECK (stage_group IN ('open', 'won', 'lost'))",
        );
    }

    public function down(): void
    {
        $this->table('deal_stages')->drop();
    }
}
