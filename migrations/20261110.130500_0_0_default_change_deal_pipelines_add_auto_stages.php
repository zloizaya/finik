<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Автоматические стадии воронки (успех/провал).
 *
 * Сервис проверяет, что стадия принадлежит этой воронке и её группа —
 * `won`/`lost` соответственно. Удаление стадии обнуляет настройку.
 */
class OrmDefaultChangeDealPipelinesAddAutoStages extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deal_pipelines')
            ->addColumn('auto_won_stage_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('auto_lost_stage_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addIndex(['auto_won_stage_id'], ['name' => 'deal_pipelines_index_auto_won_stage_id'])
            ->addIndex(['auto_lost_stage_id'], ['name' => 'deal_pipelines_index_auto_lost_stage_id'])
            ->addForeignKey(['auto_won_stage_id'], 'deal_stages', ['id'], [
                'name' => 'deal_pipelines_fk_auto_won_stage',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['auto_lost_stage_id'], 'deal_stages', ['id'], [
                'name' => 'deal_pipelines_fk_auto_lost_stage',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('deal_pipelines')
            ->dropForeignKey(['auto_won_stage_id'])
            ->dropForeignKey(['auto_lost_stage_id'])
            ->dropIndex(['auto_won_stage_id'])
            ->dropIndex(['auto_lost_stage_id'])
            ->dropColumn('auto_won_stage_id')
            ->dropColumn('auto_lost_stage_id')
            ->update();
    }
}
