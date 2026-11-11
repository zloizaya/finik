<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Теги сделок (справочник).
 */
class OrmDefaultCreateDealTags extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deal_tags')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('name', 'string', ['size' => 64, 'nullable' => false])
            ->addColumn('color', 'string', ['size' => 16, 'nullable' => true, 'default' => null])
            ->addColumn('sort_order', 'integer', ['nullable' => false, 'default' => 0])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['name'], ['name' => 'deal_tags_unique_name', 'unique' => true])
            ->create();
    }

    public function down(): void
    {
        $this->table('deal_tags')->drop();
    }
}
