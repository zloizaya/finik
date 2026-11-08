<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateFundsAndAllocations extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('funds')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('name', 'string', ['size' => 150, 'nullable' => false])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('target_amount', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('wallet_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('legal_entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('sort_order', 'integer', ['nullable' => false, 'default' => 0])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['legal_entity_id'], ['name' => 'funds_index_legal_entity_id'])
            ->addIndex(['wallet_id'], ['name' => 'funds_index_wallet_id'])
            ->addForeignKey(
                ['wallet_id'],
                'wallet',
                ['id'],
                [
                    'name' => 'funds_fk_wallet',
                    'delete' => 'SET NULL',
                    'update' => 'CASCADE',
                ],
            )
            ->addForeignKey(
                ['legal_entity_id'],
                'legal_entities',
                ['id'],
                [
                    'name' => 'funds_fk_legal_entity',
                    'delete' => 'SET NULL',
                    'update' => 'CASCADE',
                ],
            )
            ->create();

        $this->database()->execute(
            'CREATE UNIQUE INDEX funds_unique_name_scope '
            . 'ON funds (lower(name), COALESCE(legal_entity_id, 0))',
        );
        $this->database()->execute(
            'ALTER TABLE funds ADD CONSTRAINT funds_check_target_amount '
            . 'CHECK (target_amount IS NULL OR target_amount >= 0)',
        );

        $this->table('fund_allocations')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('fund_id', 'bigInteger', ['nullable' => false])
            ->addColumn('date', 'datetime', ['nullable' => false])
            ->addColumn('amount', 'bigInteger', ['nullable' => false])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('created_by', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['fund_id', 'date'], ['name' => 'fund_allocations_index_fund_date'])
            ->addForeignKey(
                ['fund_id'],
                'funds',
                ['id'],
                [
                    'name' => 'fund_allocations_fk_fund',
                    'delete' => 'CASCADE',
                    'update' => 'CASCADE',
                ],
            )
            ->addForeignKey(
                ['created_by'],
                'users',
                ['id'],
                [
                    'name' => 'fund_allocations_fk_created_by',
                    'delete' => 'SET NULL',
                    'update' => 'CASCADE',
                ],
            )
            ->create();

        $this->database()->execute(
            'ALTER TABLE fund_allocations ADD CONSTRAINT fund_allocations_check_amount '
            . 'CHECK (amount <> 0)',
        );
    }

    public function down(): void
    {
        $this->table('fund_allocations')->drop();
        $this->table('funds')->drop();
    }
}
