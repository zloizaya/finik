<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Связь сделок и тегов (many-to-many).
 */
class OrmDefaultCreateDealTagLinks extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deal_tag_links')
            ->addColumn('deal_id', 'bigInteger', ['nullable' => false])
            ->addColumn('tag_id', 'bigInteger', ['nullable' => false])
            ->addIndex(['tag_id', 'deal_id'], ['name' => 'deal_tag_links_index_tag_deal'])
            ->addForeignKey(['deal_id'], 'deals', ['id'], [
                'name' => 'deal_tag_links_fk_deal',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['tag_id'], 'deal_tags', ['id'], [
                'name' => 'deal_tag_links_fk_tag',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->setPrimaryKeys(['deal_id', 'tag_id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('deal_tag_links')->drop();
    }
}
