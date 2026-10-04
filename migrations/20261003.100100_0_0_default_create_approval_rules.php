<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

class CreateApprovalRules extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('approval_rules')
            ->addColumn('id', 'primary')
            ->addColumn('entity_type', 'string', ['size' => 50, 'nullable' => false])
            ->addColumn('threshold_amount', 'integer', ['nullable' => false])
            ->addColumn('role', 'string', ['size' => 50, 'nullable' => false])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'defaultValue' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->setPrimaryKeys(['id'])
            ->addIndex(['entity_type', 'is_active'])
            ->create();
    }

    public function down(): void
    {
        $this->table('approval_rules')->drop();
    }
}