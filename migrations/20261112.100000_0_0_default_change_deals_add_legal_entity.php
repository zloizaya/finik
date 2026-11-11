<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Привязка сделки к юрлицу группы компаний.
 *
 * NULL — сделка доступна для всех юрлиц.
 */
class OrmDefault20261112100000ChangeDealsAddLegalEntity extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('deals')
            ->addColumn('legal_entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addIndex(['legal_entity_id'], ['name' => 'deals_index_legal_entity_id'])
            ->addForeignKey(['legal_entity_id'], 'legal_entities', ['id'], [
                'name' => 'deals_fk_legal_entity',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('deals')
            ->dropForeignKey(['legal_entity_id'])
            ->dropIndex(['legal_entity_id'])
            ->dropColumn('legal_entity_id')
            ->update();
    }
}
