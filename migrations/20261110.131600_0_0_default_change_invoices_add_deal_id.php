<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Привязка счёта к сделке.
 *
 * При удалении сделки счёт остаётся, ссылка обнуляется.
 */
class OrmDefaultChangeInvoicesAddDealId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('invoices')
            ->addColumn('deal_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addIndex(['deal_id'], ['name' => 'invoices_index_deal_id'])
            ->addForeignKey(['deal_id'], 'deals', ['id'], [
                'name' => 'invoices_fk_deal',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('invoices')
            ->dropForeignKey(['deal_id'])
            ->dropIndex(['deal_id'])
            ->dropColumn('deal_id')
            ->update();
    }
}
