<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

class CreateInventory extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('warehouses')
            ->addColumn('id', 'primary')
            ->addColumn('name', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('address', 'string', ['size' => 500, 'nullable' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true])
            ->addIndex(['name'], ['name' => 'warehouses_index_name'])
            ->setPrimaryKeys(['id'])
            ->create();

        $this->table('products')
            ->addColumn('id', 'primary')
            ->addColumn('sku', 'string', ['size' => 64, 'nullable' => false])
            ->addColumn('name', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('unit', 'string', ['size' => 16, 'nullable' => false, 'defaultValue' => 'шт'])
            ->addColumn('cost_price', 'bigInteger', ['nullable' => false, 'defaultValue' => 0])
            ->addColumn('sale_price', 'bigInteger', ['nullable' => false, 'defaultValue' => 0])
            ->addColumn('vat_rate', 'integer', ['nullable' => true])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'defaultValue' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true])
            ->addIndex(['sku'], ['unique' => true, 'name' => 'products_index_sku'])
            ->addIndex(['name'], ['name' => 'products_index_name'])
            ->setPrimaryKeys(['id'])
            ->create();

        $this->table('stock_movements')
            ->addColumn('id', 'primary')
            ->addColumn('product_id', 'bigInteger', ['nullable' => false])
            ->addColumn('warehouse_id', 'bigInteger', ['nullable' => false])
            ->addColumn('type', 'string', ['size' => 16, 'nullable' => false])
            ->addColumn('quantity', 'bigInteger', ['nullable' => false])
            ->addColumn('unit_cost', 'bigInteger', ['nullable' => true])
            ->addColumn('date', 'date', ['nullable' => false])
            ->addColumn('transaction_id', 'bigInteger', ['nullable' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['product_id', 'warehouse_id'], ['name' => 'stock_movements_index_product_warehouse'])
            ->addIndex(['date'], ['name' => 'stock_movements_index_date'])
            ->addIndex(['type'], ['name' => 'stock_movements_index_type'])
            ->addForeignKey(['product_id'], 'products', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE', 'name' => 'fk_stock_movement_product'])
            ->addForeignKey(['warehouse_id'], 'warehouses', ['id'], ['delete' => 'CASCADE', 'update' => 'CASCADE', 'name' => 'fk_stock_movement_warehouse'])
            ->addForeignKey(['transaction_id'], 'transactions', ['id'], ['delete' => 'SET NULL', 'update' => 'CASCADE', 'name' => 'fk_stock_movement_tx'])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('stock_movements')->drop();
        $this->table('products')->drop();
        $this->table('warehouses')->drop();
    }
}