<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Воронки сделок.
 *
 * `auto_won_stage_id`/`auto_lost_stage_id` добавляются отдельной миграцией
 * после `deal_stages` — ссылка циклическая. Ровно одна воронка по умолчанию
 * гарантируется сервисом, не БД.
 */
class OrmDefaultCreateDealPipelines extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deal_pipelines')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('name', 'string', ['size' => 128, 'nullable' => false])
            ->addColumn('is_default', 'boolean', ['nullable' => false, 'default' => false])
            ->addColumn('sort_order', 'integer', ['nullable' => false, 'default' => 0])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['sort_order', 'id'], ['name' => 'deal_pipelines_index_sort'])
            ->create();
    }

    public function down(): void
    {
        $this->table('deal_pipelines')->drop();
    }
}
