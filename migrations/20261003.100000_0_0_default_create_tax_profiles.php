<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

class CreateTaxProfiles extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('tax_profiles')
            ->addColumn('id', 'primary')
            ->addColumn('regime', 'string', ['size' => 20, 'nullable' => false])
            ->addColumn('rate', 'integer', ['nullable' => true])
            ->addColumn('region', 'string', ['size' => 20, 'nullable' => true])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'defaultValue' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->setPrimaryKeys(['id'])
            ->addIndex(['regime', 'is_active'])
            ->create();
    }

    public function down(): void
    {
        $this->table('tax_profiles')->drop();
    }
}