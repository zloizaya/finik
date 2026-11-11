<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Комментарии к сделкам (лента).
 */
class OrmDefaultCreateDealComments extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deal_comments')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('deal_id', 'bigInteger', ['nullable' => false])
            ->addColumn('content', 'text', ['nullable' => false])
            ->addColumn('author_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['deal_id', 'created_at', 'id'], ['name' => 'deal_comments_index_deal_created'])
            ->addForeignKey(['deal_id'], 'deals', ['id'], [
                'name' => 'deal_comments_fk_deal',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['author_id'], 'users', ['id'], [
                'name' => 'deal_comments_fk_author',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('deal_comments')->drop();
    }
}
