<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Привязка сделки к контакту.
 */
class OrmDefault20261112110200ChangeDealsAddContact extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deals')
            ->addColumn('contact_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addIndex(['contact_id'], ['name' => 'deals_index_contact_id'])
            ->addForeignKey(['contact_id'], 'contacts', ['id'], [
                'name' => 'deals_fk_contact',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('deals')
            ->dropForeignKey(['contact_id'])
            ->dropIndex(['contact_id'])
            ->dropColumn('contact_id')
            ->update();
    }
}
