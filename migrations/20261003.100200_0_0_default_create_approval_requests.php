<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

class CreateApprovalRequests extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('approval_requests')
            ->addColumn('id', 'primary')
            ->addColumn('entity_type', 'string', ['size' => 50, 'nullable' => false])
            ->addColumn('entity_id', 'integer', ['nullable' => false])
            ->addColumn('requested_by', 'integer', ['nullable' => true])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'defaultValue' => 'pending'])
            ->addColumn('approver_id', 'integer', ['nullable' => true])
            ->addColumn('comment', 'text', ['nullable' => true])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('decided_at', 'datetime', ['nullable' => true])
            ->setPrimaryKeys(['id'])
            ->addIndex(['status', 'entity_type'])
            ->create();
    }

    public function down(): void
    {
        $this->table('approval_requests')->drop();
    }
}