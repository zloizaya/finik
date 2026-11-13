<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Комментарии к контактам (лента активности).
 */
class OrmDefault20261112110100CreateContactComments extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('contact_comments')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('contact_id', 'bigInteger', ['nullable' => false])
            ->addColumn('content', 'text', ['nullable' => false])
            ->addColumn('author_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['contact_id', 'created_at', 'id'], ['name' => 'contact_comments_index_contact_created'])
            ->addForeignKey(['contact_id'], 'contacts', ['id'], [
                'name' => 'contact_comments_fk_contact',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['author_id'], 'users', ['id'], [
                'name' => 'contact_comments_fk_author',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('contact_comments')->drop();
    }
}
